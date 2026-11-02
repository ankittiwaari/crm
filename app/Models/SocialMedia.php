<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * An image or video attached to a social post, stored privately on the local disk.
 *
 * @property int $id
 * @property int $social_post_id
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size Bytes.
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['social_post_id', 'path', 'original_name', 'mime_type', 'size', 'sort'])]
class SocialMedia extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'sort' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SocialPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class, 'social_post_id');
    }

    public function isVideo(): bool
    {
        return str_starts_with($this->mime_type, 'video/');
    }

    /**
     * A signed link Meta's servers can download the file from while publishing.
     */
    public function publicUrl(): string
    {
        return URL::temporarySignedRoute('social.media.show', now()->addDay(), ['media' => $this]);
    }
}
