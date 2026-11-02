<?php

namespace App\Http\Controllers\Social;

use App\Actions\Social\PublishSocialPost;
use App\Actions\Social\SaveSocialPost;
use App\Enums\SocialPostStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Social\SocialPostRequest;
use App\Http\Resources\SocialAccountResource;
use App\Http\Resources\SocialPostResource;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Write promotions once and publish them to your social accounts now or later.
 */
class SocialPostController extends Controller
{
    /**
     * @var array<string, list<SocialPostStatus>>
     */
    private const array VIEWS = [
        'queue' => [SocialPostStatus::Scheduled, SocialPostStatus::Publishing],
        'drafts' => [SocialPostStatus::Draft],
        'published' => [SocialPostStatus::Published],
        'attention' => [SocialPostStatus::PartiallyFailed, SocialPostStatus::Failed],
    ];

    public function index(Request $request): Response
    {
        $view = $request->string('view')->value();
        $view = $view === 'calendar' || array_key_exists($view, self::VIEWS) ? $view : 'queue';
        $month = $this->month($request->string('month')->value());
        $statuses = self::VIEWS[$view] ?? null;

        $posts = SocialPost::query()
            ->with(['targets.account', 'media'])
            ->when($view === 'calendar', fn (Builder $query) => $query
                ->whereNot('status', SocialPostStatus::Draft)
                ->where(fn (Builder $query) => $query
                    ->whereBetween('scheduled_at', [$month, $month->endOfMonth()])
                    ->orWhereBetween('published_at', [$month, $month->endOfMonth()])))
            ->when($statuses !== null, fn (Builder $query) => $query->whereIn('status', $statuses))
            ->when($view === 'queue', fn (Builder $query) => $query->orderBy('scheduled_at'))
            ->when($view !== 'queue', fn (Builder $query) => $query->latest('updated_at'))
            ->limit(200)
            ->get();

        return Inertia::render('social/posts/index', [
            'posts' => SocialPostResource::collection($posts)->resolve(),
            'view' => $view,
            'month' => $month->format('Y-m'),
            'counts' => collect(self::VIEWS)->map(fn (array $statuses): int => SocialPost::query()->whereIn('status', $statuses)->count()),
            'hasAccounts' => SocialAccount::query()->connected()->exists(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('social/posts/form', [
            'post' => null,
            'accounts' => $this->accounts(),
        ]);
    }

    public function store(SocialPostRequest $request, SaveSocialPost $save, PublishSocialPost $publish): RedirectResponse
    {
        $post = $save->handle($request->postAttributes(), $request->targets(), $request->uploads(), user: $request->user());

        return $this->saved($request, $post, $publish);
    }

    public function show(SocialPost $post): Response|RedirectResponse
    {
        if ($post->status->isEditable()) {
            return to_route('social.posts.edit', $post);
        }

        return Inertia::render('social/posts/show', [
            'post' => SocialPostResource::make($post->load(['targets.account', 'media']))->resolve(),
        ]);
    }

    public function edit(SocialPost $post): Response|RedirectResponse
    {
        if (! $post->status->isEditable()) {
            return to_route('social.posts.show', $post);
        }

        return Inertia::render('social/posts/form', [
            'post' => SocialPostResource::make($post->load(['targets.account', 'media']))->resolve(),
            'accounts' => $this->accounts(),
        ]);
    }

    public function update(SocialPostRequest $request, SocialPost $post, SaveSocialPost $save, PublishSocialPost $publish): RedirectResponse
    {
        abort_unless($post->status->isEditable(), 409, 'This post has already been sent.');

        $save->handle($request->postAttributes(), $request->targets(), $request->uploads(), $request->removedMedia(), $post);

        return $this->saved($request, $post, $publish);
    }

    public function destroy(SocialPost $post, SaveSocialPost $save): RedirectResponse
    {
        $save->delete($post);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Post deleted.')]);

        return to_route('social.posts.index');
    }

    /**
     * Send the post to the accounts it has not reached yet: publish a draft now, or retry failures.
     */
    public function publish(SocialPost $post, PublishSocialPost $publish): RedirectResponse
    {
        $count = $publish->handle($post);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{0} Nothing left to send.|{1} Sending to 1 account…|[2,*] Sending to :count accounts…', $count)]);

        return to_route('social.posts.show', $post);
    }

    private function saved(SocialPostRequest $request, SocialPost $post, PublishSocialPost $publish): RedirectResponse
    {
        if ($request->input('intent') === 'publish') {
            return $this->publish($post, $publish);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $post->status === SocialPostStatus::Scheduled
            ? __('Scheduled for :time.', ['time' => $post->scheduled_at?->format('j M, g:i a')])
            : __('Draft saved.')]);

        return to_route('social.posts.index', ['view' => $post->status === SocialPostStatus::Scheduled ? 'queue' : 'drafts']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function accounts(): array
    {
        return SocialAccountResource::collection(
            SocialAccount::query()->connected()->orderBy('provider')->orderBy('name')->get(),
        )->resolve();
    }

    private function month(string $value): CarbonImmutable
    {
        return preg_match('/^\d{4}-\d{2}$/', $value) === 1
            ? CarbonImmutable::createFromFormat('!Y-m', $value)->startOfMonth()
            : CarbonImmutable::today()->startOfMonth();
    }
}
