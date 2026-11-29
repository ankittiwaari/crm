<?php

use App\Enums\MessageChannel;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function loggedMessage(Client $client, array $attributes = []): Message
{
    return Message::query()->create([
        'client_id' => $client->id,
        'channel' => MessageChannel::WhatsAppApi,
        'direction' => 'outbound',
        'status' => 'delivered',
        'template' => 'invoice_issued',
        'recipient' => '+919845012345',
        'body' => 'Hi R. Sharma',
        'sent_at' => now(),
        ...$attributes,
    ]);
}

test('guests are redirected to the login page', function () {
    $this->get(route('messages.index'))->assertRedirect(route('login'));
});

test('sent messages are listed with the number they went to, without client replies', function () {
    $client = Client::factory()->create(['name' => 'Sunrise Public School']);
    $contact = Contact::factory()->for($client)->create(['name' => 'R. Sharma']);
    $invoice = Invoice::factory()->for($client)->create(['number' => 'INV/2026-27/0001']);
    $message = loggedMessage($client, ['contact_id' => $contact->id]);
    $message->messageable()->associate($invoice)->save();
    loggedMessage($client, ['direction' => 'inbound', 'status' => 'received', 'template' => 'reply']);

    $this->actingAs(User::factory()->create())
        ->get(route('messages.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('messages/index')
            ->has('messages.data', 1)
            ->where('messages.data.0.recipient', '+919845012345')
            ->where('messages.data.0.client_name', 'Sunrise Public School')
            ->where('messages.data.0.contact_name', 'R. Sharma')
            ->where('messages.data.0.template_label', 'Invoice issued')
            ->where('messages.data.0.invoice_id', $invoice->id)
            ->where('messages.data.0.subject_label', 'INV/2026-27/0001'));
});

test('messages can be narrowed to failed ones or searched by number', function () {
    $client = Client::factory()->create();
    loggedMessage($client, ['recipient' => '+919900011122', 'status' => 'failed', 'error' => 'Number not on WhatsApp']);
    loggedMessage($client, ['recipient' => '+919845012345']);
    loggedMessage($client, ['channel' => MessageChannel::Email, 'status' => null, 'recipient' => 'accounts@school.test']);
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('messages.index', ['filter' => 'failed']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages.data', 1)
            ->where('messages.data.0.error', 'Number not on WhatsApp')
            ->where('counts.failed', 1));

    $this->actingAs($user)->get(route('messages.index', ['search' => '+91984501']))
        ->assertInertia(fn (Assert $page) => $page->has('messages.data', 1)->where('messages.data.0.recipient', '+919845012345'));

    $this->actingAs($user)->get(route('messages.index', ['filter' => 'whatsapp']))
        ->assertInertia(fn (Assert $page) => $page->has('messages.data', 2));
});
