<?php

namespace App\Http\Resources;

use App\Models\SocialAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SocialAccount
 */
class SocialAccountResource extends JsonResource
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
            'provider' => $this->provider->value,
            'provider_label' => $this->provider->label(),
            'network' => $this->provider->network()->value,
            'kind_label' => $this->kind->label(),
            'name' => $this->name,
            'handle' => $this->handle,
            'avatar_url' => $this->avatar_url,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'last_error' => $this->last_error,
            'token_expires_at' => $this->token_expires_at?->toIso8601String(),
            'connected_at' => $this->connected_at?->toIso8601String(),
            'max_length' => $this->provider->maxLength(),
        ];
    }
}
