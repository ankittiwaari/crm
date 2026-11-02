<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Models\SocialMedia;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a post's image or video on a signed, expiring link, so Meta can download it while publishing.
 */
class SocialMediaController extends Controller
{
    public function __invoke(SocialMedia $media): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($media->path), 404);

        return Storage::disk('local')->response($media->path, $media->original_name, ['Content-Type' => $media->mime_type]);
    }
}
