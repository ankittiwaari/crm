<?php

namespace App\Http\Resources;

use App\Models\SocialMedia;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SocialPost
 */
class SocialPostResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'link_url' => $this->link_url,
            'campaign' => $this->campaign,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_editable' => $this->status->isEditable(),
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'targets' => $this->whenLoaded('targets', fn () => $this->targets->map(fn (SocialPostTarget $target): array => [
                'id' => $target->id,
                'account_id' => $target->social_account_id,
                'account_name' => $target->account->name,
                'provider' => $target->account->provider->value,
                'provider_label' => $target->account->provider->label(),
                'body_override' => $target->body_override,
                'status' => $target->status->value,
                'status_label' => $target->status->label(),
                'permalink' => $target->permalink,
                'error' => $target->error,
                'published_at' => $target->published_at?->toIso8601String(),
            ])->values()),
            'media' => $this->whenLoaded('media', fn () => $this->media->map(fn (SocialMedia $media): array => [
                'id' => $media->id,
                'url' => $media->publicUrl(),
                'name' => $media->original_name,
                'mime_type' => $media->mime_type,
                'is_video' => $media->isVideo(),
                'size' => $media->size,
            ])->values()),
        ];
    }
}
