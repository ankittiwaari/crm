<?php

use App\Enums\SocialAccountKind;
use App\Enums\SocialAccountStatus;
use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-10-23 10:00:00');
    config([
        'services.social.meta.client_id' => 'meta-app',
        'services.social.meta.client_secret' => 'meta-secret',
        'services.social.linkedin.client_id' => 'li-app',
        'services.social.linkedin.client_secret' => 'li-secret',
        'services.social.threads.client_id' => 'threads-app',
        'services.social.threads.client_secret' => 'threads-secret',
    ]);
    $this->user = User::factory()->create();
});

function fakeMetaLogin(): void
{
    Http::fake([
        'graph.facebook.com/v26.0/oauth/access_token?*fb_exchange_token*' => Http::response(['access_token' => 'long-user-token']),
        'graph.facebook.com/v26.0/oauth/access_token*' => Http::response(['access_token' => 'short-user-token']),
        'graph.facebook.com/v26.0/me/accounts*' => Http::response(['data' => [
            [
                'id' => '111', 'name' => 'Acme Software', 'access_token' => 'page-token',
                'picture' => ['data' => ['url' => 'https://cdn.example/acme.jpg']],
                'instagram_business_account' => ['id' => '999', 'username' => 'acmesoft', 'name' => 'Acme'],
            ],
            ['id' => '222', 'name' => 'Acme Careers', 'access_token' => 'careers-token'],
        ]]),
    ]);
}

test('connecting starts the network login with a remembered state', function () {
    $response = $this->actingAs($this->user)->get(route('social-accounts.redirect', 'meta'));

    $state = session('social_oauth_state');

    expect($state)->toHaveLength(40);
    $response->assertRedirectContains('https://www.facebook.com/v26.0/dialog/oauth?')
        ->assertRedirectContains('state='.$state)
        ->assertRedirectContains('instagram_content_publish');
});

test('a network without app credentials cannot be connected', function () {
    config(['services.social.linkedin.client_id' => null]);

    $this->actingAs($this->user)->get(route('social-accounts.redirect', 'linkedin'))->assertNotFound();
});

test('a Meta login saves each Page and its linked Instagram account with the Page token', function () {
    fakeMetaLogin();

    $this->actingAs($this->user)
        ->withSession(['social_oauth_state' => 'expected-state'])
        ->get(route('social-accounts.callback', ['network' => 'meta', 'code' => 'auth-code', 'state' => 'expected-state']))
        ->assertRedirect(route('social-accounts.index'))
        ->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'fb_exchange_token=short-user-token'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'me/accounts') && $request->hasHeader('Authorization', 'Bearer long-user-token'));

    $instagram = SocialAccount::query()->where('provider', SocialProvider::Instagram)->sole();

    expect(SocialAccount::query()->where('provider', SocialProvider::Facebook)->pluck('name')->all())->toBe(['Acme Software', 'Acme Careers'])
        ->and($instagram->external_id)->toBe('999')
        ->and($instagram->handle)->toBe('acmesoft')
        ->and($instagram->access_token)->toBe('page-token')
        ->and($instagram->meta)->toBe(['page_id' => '111'])
        ->and(DB::table('social_accounts')->pluck('access_token')->implode(' '))->not->toContain('page-token');
});

test('connecting again refreshes the token of an account that needed reconnecting', function () {
    fakeMetaLogin();
    $account = SocialAccount::factory()->create(['external_id' => '111', 'access_token' => 'old', 'status' => SocialAccountStatus::NeedsReconnect, 'last_error' => 'Session expired']);

    $this->actingAs($this->user)
        ->withSession(['social_oauth_state' => 'expected-state'])
        ->get(route('social-accounts.callback', ['network' => 'meta', 'code' => 'auth-code', 'state' => 'expected-state']));

    $account->refresh();

    expect($account->status)->toBe(SocialAccountStatus::Connected)
        ->and($account->access_token)->toBe('page-token')
        ->and($account->last_error)->toBeNull()
        ->and(SocialAccount::count())->toBe(3);
});

test('a callback with the wrong state is rejected without calling the network', function () {
    Http::fake();

    $this->actingAs($this->user)
        ->withSession(['social_oauth_state' => 'expected-state'])
        ->get(route('social-accounts.callback', ['network' => 'meta', 'code' => 'auth-code', 'state' => 'forged']))
        ->assertSessionHasErrors('connect');

    Http::assertNothingSent();
    expect(SocialAccount::count())->toBe(0);
});

test('a cancelled login shows the network\'s reason', function () {
    $this->actingAs($this->user)
        ->withSession(['social_oauth_state' => 'expected-state'])
        ->get(route('social-accounts.callback', ['network' => 'linkedin', 'state' => 'expected-state', 'error' => 'user_cancelled_login', 'error_description' => 'The user cancelled LinkedIn login']))
        ->assertSessionHasErrors(['connect' => 'The user cancelled LinkedIn login']);
});

test('a LinkedIn login saves the profile with its token expiry', function () {
    Http::fake([
        'www.linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'li-token', 'expires_in' => 5184000]),
        'api.linkedin.com/v2/userinfo' => Http::response(['sub' => 'abc123', 'name' => 'Ankit Tiwari', 'picture' => 'https://cdn.example/me.jpg']),
    ]);

    $this->actingAs($this->user)
        ->withSession(['social_oauth_state' => 'expected-state'])
        ->get(route('social-accounts.callback', ['network' => 'linkedin', 'code' => 'auth-code', 'state' => 'expected-state']))
        ->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://www.linkedin.com/oauth/v2/accessToken'
        && $request['code'] === 'auth-code'
        && $request['redirect_uri'] === route('social-accounts.callback', 'linkedin'));

    $account = SocialAccount::query()->sole();

    expect($account->provider)->toBe(SocialProvider::LinkedIn)
        ->and($account->kind)->toBe(SocialAccountKind::Profile)
        ->and($account->external_id)->toBe('abc123')
        ->and($account->access_token)->toBe('li-token')
        ->and($account->token_expires_at->toDateString())->toBe('2026-12-22');
});

test('a Threads login swaps the code for a 60-day token and saves the profile', function () {
    Http::fake([
        'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'short-token', 'user_id' => '777']),
        'graph.threads.net/access_token*' => Http::response(['access_token' => 'long-token', 'token_type' => 'bearer', 'expires_in' => 5184000]),
        'graph.threads.net/v1.0/me*' => Http::response(['id' => '777', 'username' => 'acmesoft', 'name' => 'Acme Software', 'threads_profile_picture_url' => 'https://cdn.example/t.jpg']),
    ]);

    $this->actingAs($this->user)
        ->withSession(['social_oauth_state' => 'expected-state'])
        ->get(route('social-accounts.callback', ['network' => 'threads', 'code' => 'auth-code', 'state' => 'expected-state']))
        ->assertSessionHasNoErrors();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.threads.net/oauth/access_token'
        && $request['code'] === 'auth-code'
        && $request['grant_type'] === 'authorization_code'
        && $request['redirect_uri'] === route('social-accounts.callback', 'threads'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'grant_type=th_exchange_token') && str_contains($request->url(), 'access_token=short-token'));
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'v1.0/me') && str_contains($request->url(), 'access_token=long-token'));

    $account = SocialAccount::query()->sole();

    expect($account->provider)->toBe(SocialProvider::Threads)
        ->and($account->kind)->toBe(SocialAccountKind::Profile)
        ->and($account->external_id)->toBe('777')
        ->and($account->handle)->toBe('acmesoft')
        ->and($account->access_token)->toBe('long-token')
        ->and($account->token_expires_at->toDateString())->toBe('2026-12-22');
});

test('the accounts page lists accounts without their tokens', function () {
    SocialAccount::factory()->create(['name' => 'Acme Software', 'access_token' => 'secret-page-token']);
    SocialAccount::factory()->create(['status' => SocialAccountStatus::Disconnected]);

    $this->actingAs($this->user)
        ->get(route('social-accounts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/social')
            ->has('accounts', 1)
            ->where('accounts.0.name', 'Acme Software')
            ->missing('accounts.0.access_token')
            ->where('networks.0.configured', true)
            ->where('networks.0.callback_url', route('social-accounts.callback', 'meta')))
        ->assertDontSee('secret-page-token');
});

test('disconnecting forgets the tokens but keeps the account for post history', function () {
    $account = SocialAccount::factory()->create();

    $this->actingAs($this->user)->delete(route('social-accounts.destroy', $account))->assertRedirect(route('social-accounts.index'));

    $account->refresh();

    expect($account->status)->toBe(SocialAccountStatus::Disconnected)
        ->and($account->access_token)->toBeNull();
});
