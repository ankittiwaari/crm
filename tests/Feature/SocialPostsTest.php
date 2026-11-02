<?php

use App\Enums\SocialAccountStatus;
use App\Enums\SocialPostStatus;
use App\Enums\SocialTargetStatus;
use App\Jobs\PublishSocialPostTarget;
use App\Models\SocialAccount;
use App\Models\SocialMedia;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-10-23 10:00:00');
    Storage::fake('local');
    $this->user = User::factory()->create();
    $this->page = SocialAccount::factory()->create(['external_id' => '111', 'name' => 'Acme Software', 'access_token' => 'page-token']);
    $this->instagram = SocialAccount::factory()->instagram()->create(['external_id' => '999', 'access_token' => 'page-token']);
    $this->linkedIn = SocialAccount::factory()->linkedIn()->create(['external_id' => 'abc123', 'access_token' => 'li-token']);
    $this->threads = SocialAccount::factory()->threads()->create(['external_id' => '777', 'access_token' => 'threads-token']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function socialPostPayload(array $overrides = []): array
{
    return [
        'intent' => 'draft',
        'body' => 'Fee reminders on WhatsApp, now in SchoolDesk.',
        'link_url' => 'https://acme.example/schooldesk',
        'campaign' => 'Diwali offer',
        'account_ids' => [test()->page->id],
        ...$overrides,
    ];
}

/**
 * Publish a post to the given accounts straight away, with the queue running inline.
 *
 * @param  list<SocialAccount>  $accounts
 */
function publishNow(array $accounts, array $overrides = []): SocialPost
{
    test()->actingAs(test()->user)
        ->post(route('social.posts.store'), socialPostPayload([
            'intent' => 'publish',
            'account_ids' => array_map(fn (SocialAccount $account) => $account->id, $accounts),
            ...$overrides,
        ]))
        ->assertSessionHasNoErrors();

    return SocialPost::query()->latest('id')->firstOrFail();
}

test('a scheduled post is saved for each account with its own wording and private media', function () {
    $this->actingAs($this->user)
        ->post(route('social.posts.store'), socialPostPayload([
            'intent' => 'schedule',
            'scheduled_at' => '2026-10-25 09:30',
            'account_ids' => [$this->page->id, $this->instagram->id],
            'overrides' => [$this->instagram->id => 'Link in bio! #schools'],
            'media' => [UploadedFile::fake()->image('banner.jpg', 1080, 1080)],
        ]))
        ->assertRedirect(route('social.posts.index', ['view' => 'queue']));

    $post = SocialPost::query()->with(['targets', 'media'])->sole();
    $instagram = $post->targets->firstWhere('social_account_id', $this->instagram->id);

    expect($post->status)->toBe(SocialPostStatus::Scheduled)
        ->and($post->scheduled_at->toDateTimeString())->toBe('2026-10-25 09:30:00')
        ->and($post->campaign)->toBe('Diwali offer')
        ->and($post->targets->pluck('status')->unique()->all())->toBe([SocialTargetStatus::Pending])
        ->and($instagram->text())->toBe('Link in bio! #schools')
        ->and($post->targets->firstWhere('social_account_id', $this->page->id)->text())->toBe('Fee reminders on WhatsApp, now in SchoolDesk.')
        ->and($post->media->sole()->original_name)->toBe('banner.jpg');

    Storage::disk('local')->assertExists($post->media->sole()->path);
});

test('editing a post changes its accounts and removes media', function () {
    $post = SocialPost::factory()->create();
    SocialPostTarget::factory()->for($post, 'post')->for($this->page, 'account')->create();
    $media = SocialMedia::query()->create(['social_post_id' => $post->id, 'path' => 'social/old.jpg', 'original_name' => 'old.jpg', 'mime_type' => 'image/jpeg', 'size' => 1000]);
    Storage::disk('local')->put('social/old.jpg', 'x');

    $this->actingAs($this->user)
        ->put(route('social.posts.update', $post), socialPostPayload([
            'account_ids' => [$this->linkedIn->id],
            'remove_media' => [$media->id],
        ]))
        ->assertSessionHasNoErrors();

    expect($post->targets()->pluck('social_account_id')->all())->toBe([$this->linkedIn->id])
        ->and($post->media()->count())->toBe(0);
    Storage::disk('local')->assertMissing('social/old.jpg');
});

test('each network\'s limits are checked before saving', function (string $account, array $payload, string $field, string $message) {
    $this->actingAs($this->user)
        ->post(route('social.posts.store'), socialPostPayload(['account_ids' => [$this->{$account}->id], ...$payload]))
        ->assertSessionHasErrors([$field => sprintf($message, $this->{$account}->name)]);

    expect(SocialPost::count())->toBe(0);
})->with([
    'instagram without media' => ['instagram', [], 'media', 'Instagram posts need an image or video.'],
    'instagram png' => ['instagram', ['media' => [UploadedFile::fake()->image('a.png')]], 'media', 'Instagram only accepts JPEG images.'],
    'linkedin too long' => ['linkedIn', ['body' => str_repeat('a', 3001)], 'body', 'LinkedIn allows up to 3,000 characters (%s).'],
    'threads too long' => ['threads', ['body' => str_repeat('a', 501)], 'body', 'Threads allows up to 500 characters (%s).'],
    'threads link added to a media post' => ['threads', ['body' => str_repeat('a', 480), 'media' => [UploadedFile::fake()->image('a.jpg')]], 'body', 'Threads allows up to 500 characters (%s), including the link.'],
    'linkedin video' => ['linkedIn', ['media' => [UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4')]], 'media', 'Videos cannot be posted to LinkedIn yet.'],
    'video with an image' => ['page', ['media' => [UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4'), UploadedFile::fake()->image('a.jpg')]], 'media', 'A video has to be the only attachment.'],
    'empty post' => ['page', ['body' => ''], 'body', 'Write something to post on %s.'],
    'past schedule' => ['page', ['intent' => 'schedule', 'scheduled_at' => '2026-10-22 09:00'], 'scheduled_at', 'Pick a time in the future.'],
]);

test('a disconnected account cannot be posted to', function () {
    $this->page->update(['status' => SocialAccountStatus::NeedsReconnect]);

    $this->actingAs($this->user)
        ->post(route('social.posts.store'), socialPostPayload())
        ->assertSessionHasErrors(['account_ids.0' => 'One of the accounts is no longer connected.']);
});

test('publishing to a Facebook Page sends a link post and records the permalink', function () {
    Http::fake([
        'graph.facebook.com/v26.0/111/feed' => Http::response(['id' => '111_555']),
        'graph.facebook.com/v26.0/111_555*' => Http::response(['permalink_url' => 'https://www.facebook.com/acme/posts/555']),
    ]);

    $post = publishNow([$this->page]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v26.0/111/feed'
        && $request->hasHeader('Authorization', 'Bearer page-token')
        && $request['message'] === 'Fee reminders on WhatsApp, now in SchoolDesk.'
        && $request['link'] === 'https://acme.example/schooldesk');

    $target = $post->targets()->sole();

    expect($post->refresh()->status)->toBe(SocialPostStatus::Published)
        ->and($post->published_at)->not->toBeNull()
        ->and($target->status)->toBe(SocialTargetStatus::Published)
        ->and($target->provider_post_id)->toBe('111_555')
        ->and($target->permalink)->toBe('https://www.facebook.com/acme/posts/555');
});

test('Instagram publishes a media container once Instagram has processed it', function () {
    Http::fake([
        'graph.facebook.com/v26.0/999/media_publish' => Http::response(['id' => 'ig-post-1']),
        'graph.facebook.com/v26.0/999/media' => Http::response(['id' => 'container-1']),
        'graph.facebook.com/v26.0/container-1*' => Http::response(['status_code' => 'FINISHED']),
        'graph.facebook.com/v26.0/ig-post-1*' => Http::response(['permalink' => 'https://www.instagram.com/p/xyz/']),
    ]);

    $post = publishNow([$this->instagram], ['media' => [UploadedFile::fake()->image('banner.jpg')]]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v26.0/999/media'
        && $request['caption'] === 'Fee reminders on WhatsApp, now in SchoolDesk.'
        && URL::hasValidSignature(Illuminate\Http\Request::create($request['image_url'])));
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '999/media_publish') && $request['creation_id'] === 'container-1');

    expect($post->targets()->sole()->permalink)->toBe('https://www.instagram.com/p/xyz/')
        ->and($post->refresh()->status)->toBe(SocialPostStatus::Published);
});

test('an Instagram video still processing is retried with the same container', function () {
    Http::fakeSequence('graph.facebook.com/v26.0/container-1*')
        ->push(['status_code' => 'IN_PROGRESS'])
        ->push(['status_code' => 'FINISHED']);
    Http::fake([
        'graph.facebook.com/v26.0/999/media_publish' => Http::response(['id' => 'ig-post-1']),
        'graph.facebook.com/v26.0/999/media' => Http::response(['id' => 'container-1']),
        'graph.facebook.com/v26.0/ig-post-1*' => Http::response(['permalink' => 'https://www.instagram.com/reel/xyz/']),
    ]);

    $post = publishNow([$this->instagram], ['media' => [UploadedFile::fake()->create('reel.mp4', 2000, 'video/mp4')]]);
    $target = $post->targets()->sole();

    expect($target->status)->toBe(SocialTargetStatus::Queued)
        ->and($target->provider_state)->toBe(['container_id' => 'container-1'])
        ->and($post->refresh()->status)->toBe(SocialPostStatus::Publishing);

    PublishSocialPostTarget::dispatchSync($target);

    Http::assertSentCount(5);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '999/media') && $request['media_type'] === 'REELS');
    expect($target->refresh()->status)->toBe(SocialTargetStatus::Published)
        ->and($target->provider_state)->toBeNull();
});

test('LinkedIn uploads images first and escapes its markup characters', function () {
    Http::fake([
        'api.linkedin.com/rest/images?action=initializeUpload' => Http::response(['value' => ['uploadUrl' => 'https://www.linkedin.com/dms-uploads/abc', 'image' => 'urn:li:image:C4E']]),
        'www.linkedin.com/dms-uploads/abc' => Http::response(status: 201),
        'api.linkedin.com/rest/posts' => Http::response(status: 201, headers: ['x-restli-id' => 'urn:li:share:7001']),
    ]);

    $post = publishNow([$this->linkedIn], [
        'body' => 'New: fee reminders (beta) #SchoolDesk',
        'link_url' => null,
        'media' => [UploadedFile::fake()->image('banner.jpg')],
    ]);

    Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && $request->url() === 'https://www.linkedin.com/dms-uploads/abc');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/posts'
        && $request->hasHeader('LinkedIn-Version')
        && $request['author'] === 'urn:li:person:abc123'
        && $request['commentary'] === 'New: fee reminders \(beta\) \#SchoolDesk'
        && $request['content'] === ['media' => ['id' => 'urn:li:image:C4E']]);

    expect($post->targets()->sole()->permalink)->toBe('https://www.linkedin.com/feed/update/urn:li:share:7001/');
});

test('a Threads text post carries its link as a preview card', function () {
    Http::fake([
        'graph.threads.net/v1.0/777/threads_publish' => Http::response(['id' => 'th-post-1']),
        'graph.threads.net/v1.0/777/threads' => Http::response(['id' => 'th-container-1']),
        'graph.threads.net/v1.0/th-container-1*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/th-post-1*' => Http::response(['permalink' => 'https://www.threads.net/@acmesoft/post/xyz']),
    ]);

    $post = publishNow([$this->threads]);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.threads.net/v1.0/777/threads'
        && $request['access_token'] === 'threads-token'
        && $request['media_type'] === 'TEXT'
        && $request['text'] === 'Fee reminders on WhatsApp, now in SchoolDesk.'
        && $request['link_attachment'] === 'https://acme.example/schooldesk');
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '777/threads_publish') && $request['creation_id'] === 'th-container-1');

    expect($post->refresh()->status)->toBe(SocialPostStatus::Published)
        ->and($post->targets()->sole()->provider_post_id)->toBe('th-post-1')
        ->and($post->targets()->sole()->permalink)->toBe('https://www.threads.net/@acmesoft/post/xyz');
});

test('several images go to Threads as a carousel with the link in the text', function () {
    Http::fake([
        'graph.threads.net/v1.0/777/threads_publish' => Http::response(['id' => 'th-post-1']),
        'graph.threads.net/v1.0/777/threads' => Http::sequence()
            ->push(['id' => 'child-1'])
            ->push(['id' => 'child-2'])
            ->push(['id' => 'th-container-1']),
        'graph.threads.net/v1.0/th-container-1*' => Http::response(['status' => 'FINISHED']),
        'graph.threads.net/v1.0/th-post-1*' => Http::response(['permalink' => 'https://www.threads.net/@acmesoft/post/xyz']),
    ]);

    publishNow([$this->threads], ['media' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')]]);

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '777/threads')
        && $request['media_type'] === 'IMAGE'
        && ($request->data()['is_carousel_item'] ?? null) === 'true'
        && URL::hasValidSignature(Illuminate\Http\Request::create($request['image_url'])));
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '777/threads')
        && $request['media_type'] === 'CAROUSEL'
        && $request['children'] === 'child-1,child-2'
        && $request['text'] === "Fee reminders on WhatsApp, now in SchoolDesk.\n\nhttps://acme.example/schooldesk");
});

test('a Threads container that fails processing fails the post with Threads\' reason', function () {
    Http::fake([
        'graph.threads.net/v1.0/777/threads' => Http::response(['id' => 'th-container-1']),
        'graph.threads.net/v1.0/th-container-1*' => Http::response(['status' => 'ERROR', 'error_message' => 'FAILED_DOWNLOADING_VIDEO']),
    ]);

    $post = publishNow([$this->threads], ['media' => [UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4')]]);
    $target = $post->targets()->sole();

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'threads_publish'));
    expect($target->status)->toBe(SocialTargetStatus::Failed)
        ->and($target->error)->toBe('Threads could not process the media (FAILED_DOWNLOADING_VIDEO). Check the format and size, then retry.')
        ->and($target->provider_state)->toBeNull();
});

test('an expired Threads login fails without calling Threads and asks for a reconnect', function () {
    Http::fake();
    $this->threads->update(['token_expires_at' => now()->subDay()]);

    $post = publishNow([$this->threads]);

    Http::assertNothingSent();
    expect($post->targets()->sole()->status)->toBe(SocialTargetStatus::Failed)
        ->and($this->threads->refresh()->status)->toBe(SocialAccountStatus::NeedsReconnect);
});

test('an expired token fails the post and flags the account for reconnecting', function () {
    Http::fake([
        'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Error validating access token: Session has expired', 'code' => 190]], 400),
    ]);

    $post = publishNow([$this->page]);

    expect($post->refresh()->status)->toBe(SocialPostStatus::Failed)
        ->and($post->targets()->sole()->error)->toBe('Error validating access token: Session has expired')
        ->and($this->page->refresh()->status)->toBe(SocialAccountStatus::NeedsReconnect);
});

test('when one account fails the post is partly published and a retry only resends the failure', function () {
    Http::fake([
        'graph.facebook.com/v26.0/111/feed' => Http::response(['id' => '111_555']),
        'graph.facebook.com/v26.0/111_555*' => Http::response(['permalink_url' => '/acme/posts/555']),
        'api.linkedin.com/rest/posts' => Http::sequence()
            ->push(['message' => 'Duplicate content'], 422)
            ->push(status: 201, headers: ['x-restli-id' => 'urn:li:share:7001']),
    ]);

    $post = publishNow([$this->page, $this->linkedIn]);

    expect($post->refresh()->status)->toBe(SocialPostStatus::PartiallyFailed)
        ->and($post->targets()->where('social_account_id', $this->linkedIn->id)->value('error'))->toBe('Duplicate content')
        ->and($this->linkedIn->refresh()->status)->toBe(SocialAccountStatus::Connected);

    $this->actingAs($this->user)->post(route('social.posts.publish', $post))->assertRedirect(route('social.posts.show', $post));

    Http::assertSentCount(4);
    expect($post->refresh()->status)->toBe(SocialPostStatus::Published);
});

test('only scheduled posts whose time has come are published', function () {
    Http::fake([
        'graph.facebook.com/v26.0/111/feed' => Http::response(['id' => '111_555']),
        'graph.facebook.com/*' => Http::response([]),
    ]);
    $due = SocialPost::factory()->scheduled('2026-10-23 09:59:00')->create();
    $later = SocialPost::factory()->scheduled('2026-10-23 10:30:00')->create();
    $draft = SocialPost::factory()->create();
    foreach ([$due, $later, $draft] as $post) {
        SocialPostTarget::factory()->for($post, 'post')->for($this->page, 'account')->create();
    }

    $this->artisan('crm:social-publish-due')->assertSuccessful();

    expect($due->refresh()->status)->toBe(SocialPostStatus::Published)
        ->and($later->refresh()->status)->toBe(SocialPostStatus::Scheduled)
        ->and($draft->refresh()->status)->toBe(SocialPostStatus::Draft);
});

test('a post that has been sent cannot be edited', function () {
    $post = SocialPost::factory()->create(['status' => SocialPostStatus::Published]);
    SocialPostTarget::factory()->for($post, 'post')->for($this->page, 'account')->create(['status' => SocialTargetStatus::Published]);

    $this->actingAs($this->user)->put(route('social.posts.update', $post), socialPostPayload())->assertConflict();
    $this->actingAs($this->user)->get(route('social.posts.edit', $post))->assertRedirect(route('social.posts.show', $post));
});

test('post media is only served on a signed link', function () {
    $post = SocialPost::factory()->create();
    Storage::disk('local')->put('social/banner.jpg', 'jpeg-bytes');
    $media = SocialMedia::query()->create(['social_post_id' => $post->id, 'path' => 'social/banner.jpg', 'original_name' => 'banner.jpg', 'mime_type' => 'image/jpeg', 'size' => 10]);

    $this->get(route('social.media.show', $media))->assertForbidden();
    $this->get($media->publicUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

test('the posts page lists each view and the calendar month', function () {
    $scheduled = SocialPost::factory()->scheduled('2026-10-25 09:30:00')->create();
    $failed = SocialPost::factory()->create(['status' => SocialPostStatus::Failed]);
    SocialPost::factory()->scheduled('2026-11-02 09:30:00')->create();
    SocialPost::factory()->create();

    $this->actingAs($this->user)
        ->get(route('social.posts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('social/posts/index')
            ->has('posts', 2)
            ->where('posts.0.id', $scheduled->id)
            ->where('counts', ['queue' => 2, 'drafts' => 1, 'published' => 0, 'attention' => 1]));

    $this->actingAs($this->user)
        ->get(route('social.posts.index', ['view' => 'attention']))
        ->assertInertia(fn (Assert $page) => $page->has('posts', 1)->where('posts.0.id', $failed->id));

    $this->actingAs($this->user)
        ->get(route('social.posts.index', ['view' => 'calendar', 'month' => '2026-10']))
        ->assertInertia(fn (Assert $page) => $page->has('posts', 1)->where('posts.0.id', $scheduled->id));
});
