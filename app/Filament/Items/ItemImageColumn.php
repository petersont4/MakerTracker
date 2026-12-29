<?php

namespace App\Filament\Items;

use Filament\Tables\Columns\ImageColumn;

/** The image of a tool or supply, as its icon in a list. */
class ItemImageColumn
{
    /** @param  callable  $url  Gives the URL of the image of a row, or null when it has none. */
    public static function make(callable $url): ImageColumn
    {
        return ImageColumn::make('item_image')
            ->label('')
            ->state($url)
            ->imageSize(40)
            ->alt('')
            ->extraImgAttributes(['class' => 'app-item-image', 'loading' => 'lazy'])
            ->width('1%');
    }
}
