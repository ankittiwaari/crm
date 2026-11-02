<?php

namespace App\Http\Requests\Social;

use App\Enums\SocialAccountStatus;
use App\Enums\SocialPostStatus;
use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Models\SocialMedia;
use App\Models\SocialPost;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SocialPostRequest extends FormRequest
{
    /**
     * Largest image the networks accept (Instagram's limit), in kilobytes.
     */
    private const int MAX_IMAGE_KB = 8192;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'intent' => ['required', Rule::in(['draft', 'schedule', 'publish'])],
            'body' => ['nullable', 'string', 'max:63206'],
            'link_url' => ['nullable', 'url:http,https', 'max:2048'],
            'campaign' => ['nullable', 'string', 'max:100'],
            'scheduled_at' => ['nullable', 'required_if:intent,schedule', 'date', 'after:now'],
            'account_ids' => ['required', 'array', 'min:1'],
            'account_ids.*' => ['integer', Rule::exists(SocialAccount::class, 'id')->where('status', SocialAccountStatus::Connected->value)],
            'overrides' => ['array'],
            'overrides.*' => ['nullable', 'string', 'max:63206'],
            'media' => ['array', 'max:10'],
            'media.*' => ['file', 'mimetypes:image/jpeg,image/png,video/mp4,video/quicktime', 'max:102400'],
            'remove_media' => ['array'],
            'remove_media.*' => ['integer'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['account_ids', 'account_ids.*', 'media', 'media.*'])) {
                    return;
                }

                $this->validateForNetworks($validator);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'account_ids.required' => 'Pick at least one account to post to.',
            'account_ids.*.exists' => 'One of the accounts is no longer connected.',
            'scheduled_at.required_if' => 'Pick when to publish.',
            'scheduled_at.after' => 'Pick a time in the future.',
            'media.*.mimetypes' => 'Attach JPEG or PNG images, or MP4 or MOV videos.',
            'media.*.max' => 'Videos can be up to 100 MB.',
        ];
    }

    /**
     * @return array{body: ?string, link_url: ?string, campaign: ?string, status: SocialPostStatus, scheduled_at: ?string}
     */
    public function postAttributes(): array
    {
        return [
            'body' => $this->validated('body'),
            'link_url' => $this->validated('link_url'),
            'campaign' => $this->validated('campaign'),
            'status' => $this->input('intent') === 'schedule' ? SocialPostStatus::Scheduled : SocialPostStatus::Draft,
            'scheduled_at' => $this->input('intent') === 'schedule' ? $this->validated('scheduled_at') : null,
        ];
    }

    /**
     * @return array<int, ?string> Account id => its own wording.
     */
    public function targets(): array
    {
        $overrides = (array) $this->validated('overrides', []);

        return collect((array) $this->validated('account_ids'))
            ->mapWithKeys(fn (int|string $id): array => [(int) $id => $overrides[$id] ?? null])
            ->all();
    }

    /**
     * @return list<UploadedFile>
     */
    public function uploads(): array
    {
        return array_values(array_filter((array) $this->file('media', []), fn (mixed $file): bool => $file instanceof UploadedFile));
    }

    /**
     * @return list<int>
     */
    public function removedMedia(): array
    {
        return array_values(array_map(intval(...), (array) $this->validated('remove_media', [])));
    }

    /**
     * Check the post against each chosen network's limits: caption length, how many and which
     * kinds of media it takes.
     */
    private function validateForNetworks(Validator $validator): void
    {
        $post = $this->route('post');
        $existing = $post instanceof SocialPost
            ? $post->media->reject(fn (SocialMedia $media): bool => in_array($media->id, $this->removedMedia(), true))
            : collect();

        /** @var Collection<int, array{video: bool, jpeg: bool, kb: float}> $media */
        $media = $existing->map(fn (SocialMedia $item): array => [
            'video' => $item->isVideo(),
            'jpeg' => $item->mime_type === 'image/jpeg',
            'kb' => $item->size / 1024,
        ])->concat(array_map(fn (UploadedFile $file): array => [
            'video' => str_starts_with((string) $file->getMimeType(), 'video/'),
            'jpeg' => $file->getMimeType() === 'image/jpeg',
            'kb' => $file->getSize() / 1024,
        ], $this->uploads()));

        $hasVideo = $media->contains('video', true);

        if ($media->contains(fn (array $item): bool => ! $item['video'] && $item['kb'] > self::MAX_IMAGE_KB)) {
            $validator->errors()->add('media', 'Images can be up to 8 MB.');
        }

        if ($hasVideo && $media->count() > 1) {
            $validator->errors()->add('media', 'A video has to be the only attachment.');
        }

        $overrides = $this->targets();
        $accounts = SocialAccount::query()->whereKey(array_keys($overrides))->get();

        foreach ($accounts as $account) {
            $provider = $account->provider;
            $text = trim((string) ($overrides[$account->id] ?? $this->input('body')));
            $field = filled($overrides[$account->id] ?? null) ? "overrides.{$account->id}" : 'body';

            $length = mb_strlen($text);

            if ($provider === SocialProvider::Threads && $media->isNotEmpty() && filled($this->input('link_url'))) {
                $length += mb_strlen("\n\n".$this->input('link_url'));
            }

            if ($length > $provider->maxLength()) {
                $validator->errors()->add($field, "{$provider->label()} allows up to ".number_format($provider->maxLength())." characters ({$account->name})".($length > mb_strlen($text) ? ', including the link' : '').'.');
            }

            if ($text === '' && $media->isEmpty()) {
                $validator->errors()->add($field, "Write something to post on {$account->name}.");
            }

            if ($provider->requiresMedia() && $media->isEmpty()) {
                $validator->errors()->add('media', "{$provider->label()} posts need an image or video.");
            }

            if ($media->count() > $provider->maxMedia()) {
                $validator->errors()->add('media', "{$provider->label()} takes up to {$provider->maxMedia()} images.");
            }

            if ($hasVideo && ! $provider->supportsVideo()) {
                $validator->errors()->add('media', "Videos cannot be posted to {$provider->label()} yet.");
            }

            if ($provider === SocialProvider::Instagram && $media->contains(fn (array $item): bool => ! $item['video'] && ! $item['jpeg'])) {
                $validator->errors()->add('media', 'Instagram only accepts JPEG images.');
            }
        }
    }
}
