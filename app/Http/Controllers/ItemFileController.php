<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Support\ItemImage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shows the images and files of tools and supplies. The panel only lets people in who are logged in. */
class ItemFileController
{
    /** What is safe to open on this site. A web page or SVG could run a script here, so those are downloaded. */
    private const OPENS_IN_BROWSER = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'text/plain'];

    public function image(string $file): StreamedResponse
    {
        $disk = Storage::disk(ItemImage::DISK);
        $path = ItemImage::FOLDER.'/'.$file;
        abort_unless($disk->exists($path), 404);

        // A new image gets a new name, so the browser can keep this one.
        return $disk->response($path, headers: [
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function attachment(Attachment $attachment): StreamedResponse
    {
        $disk = Storage::disk(Attachment::DISK);
        abort_unless($attachment->isFile() && $disk->exists($attachment->file), 404);

        $opens = in_array($disk->mimeType($attachment->file), self::OPENS_IN_BROWSER, true);

        return $disk->response(
            $attachment->file,
            $attachment->downloadName(),
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-cache'],
            $opens ? 'inline' : 'attachment',
        );
    }
}
