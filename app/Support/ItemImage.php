<?php

namespace App\Support;

use App\Exceptions\CannotDownloadImage;
use App\Models\Supply;
use App\Models\Tool;
use GdImage;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** The images of tools and supplies. */
class ItemImage
{
    public const DISK = 'local';

    public const FOLDER = 'item-images';

    /** The longest side in pixels. Bigger ones are made smaller, because these are mostly shown as icons. */
    public const SIZE = 800;

    private const MAX_BYTES = 20 * 1024 * 1024;

    private const MAX_PIXELS = 40_000_000;

    /**
     * Saves a copy of an image on the internet.
     *
     * @return string Where it is on the disk.
     *
     * @throws CannotDownloadImage
     */
    public static function download(string $url): string
    {
        self::deleteUnused();

        $contents = self::fetch($url);
        $size = @getimagesizefromstring($contents);

        if ($size === false) {
            throw new CannotDownloadImage('This is not an image. Right-click the image in your browser and copy its address.');
        }

        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new CannotDownloadImage('This image is too large.');
        }

        // An image takes 4 bytes per pixel while it is open.
        ini_set('memory_limit', '256M');
        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw new CannotDownloadImage('This type of image can\'t be used. Try a JPEG, PNG or WebP image.');
        }

        return self::store($image);
    }

    /** @return string Where it is on the disk. */
    public static function store(GdImage $image): string
    {
        $scale = min(1, self::SIZE / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $scale));
        $height = max(1, (int) round(imagesy($image) * $scale));

        // Copied to a new image even when the size stays the same, because WebP can't have a limited palette.
        $copy = imagecreatetruecolor($width, $height);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagewebp($copy, null, 85);

        $path = self::FOLDER.'/'.Str::random(40).'.webp';
        Storage::disk(self::DISK)->put($path, ob_get_clean());

        return $path;
    }

    /** Whether this is an image that was downloaded for an item, but isn't saved with one yet. */
    public static function isUnused(string $path): bool
    {
        return preg_match('#^'.self::FOLDER.'/\w+\.\w+$#', $path) === 1
            && Tool::query()->where('image', $path)->doesntExist()
            && Supply::query()->where('image', $path)->doesntExist();
    }

    /** Deletes what was downloaded more than a day ago for a form that was never saved. */
    private static function deleteUnused(): void
    {
        $disk = Storage::disk(self::DISK);
        $used = Tool::query()->whereNotNull('image')->pluck('image')->concat(Supply::query()->whereNotNull('image')->pluck('image'));

        $disk->delete(collect($disk->files(self::FOLDER))->diff($used)
            ->filter(fn (string $path) => $disk->lastModified($path) < now()->subDay()->timestamp)
            ->all());
    }

    private static function fetch(string $url): string
    {
        try {
            $response = Http::withOptions(['stream' => true, 'allow_redirects' => ['max' => 5]])
                ->withUserAgent('Mozilla/5.0 (compatible; MakerTracker)')
                ->accept('image/webp,image/png,image/jpeg,image/*;q=0.8')
                ->connectTimeout(10)
                ->timeout(20)
                ->get($url);

            if ($response->failed()) {
                throw new CannotDownloadImage("The website didn't give the image (error {$response->status()}). Save it on your computer and upload it instead.");
            }

            $body = $response->toPsrResponse()->getBody();
            $contents = '';

            while (! $body->eof()) {
                $contents .= $body->read(65536);

                if (strlen($contents) > self::MAX_BYTES) {
                    throw new CannotDownloadImage('This image is too large. The limit is 20 MB.');
                }
            }

            return $contents;
        } catch (CannotDownloadImage $exception) {
            throw $exception;
        } catch (HttpClientException|GuzzleException|RuntimeException) {
            throw new CannotDownloadImage('The website can\'t be reached. Check the URL.');
        }
    }
}
