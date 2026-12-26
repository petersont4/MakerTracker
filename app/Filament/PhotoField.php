<?php

namespace App\Filament;

use Filament\Forms\Components\FileUpload;

/** A field for photos that only people who are logged in can see. */
class PhotoField
{
    public static function make(string $name, string $disk, string $folder): FileUpload
    {
        return FileUpload::make($name)
            ->disk($disk)
            ->directory($folder)
            ->visibility('private')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->preventFilePathTampering()
            // The browser makes large photos smaller before it sends them.
            ->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth('1920')
            ->automaticallyResizeImagesToHeight('1920')
            ->automaticallyUpscaleImagesWhenResizing(false);
    }
}
