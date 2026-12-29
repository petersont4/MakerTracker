<?php

namespace App\Filament\Items;

use App\Exceptions\CannotDownloadImage;
use App\Filament\PhotoField;
use App\Support\ItemImage;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Component;

/** What the forms of a tool and a supply share: the image and the purchase URL. */
class ItemFields
{
    public static function image(): FileUpload
    {
        return PhotoField::make('image', ItemImage::DISK, ItemImage::FOLDER)
            ->automaticallyResizeImagesToWidth((string) ItemImage::SIZE)
            ->automaticallyResizeImagesToHeight((string) ItemImage::SIZE)
            ->imagePreviewHeight('160')
            // One that was just downloaded is on the disk already, but not saved with the item.
            ->preventFilePathTampering(allowFilePathUsing: fn (string $file) => ItemImage::isUnused($file))
            ->hintAction(self::imageFromUrl())
            ->columnSpanFull();
    }

    public static function purchaseUrl(): TextInput
    {
        return self::url('purchase_url')
            ->label('Purchase URL')
            ->live(onBlur: true)
            ->suffixAction(self::openPurchaseUrl(fn (?string $state) => $state))
            ->columnSpanFull();
    }

    public static function url(string $name): TextInput
    {
        return TextInput::make($name)
            ->label('URL')
            ->trim()
            ->inputMode('url')
            ->maxLength(2048)
            ->rule('url:http,https')
            ->validationMessages(['url' => 'Enter a full URL that starts with https:// or http://.']);
    }

    /** @param  callable  $url  Gives the URL, or null when there is none. */
    public static function openPurchaseUrl(callable $url): Action
    {
        return Action::make('openPurchaseUrl')
            ->label('Open purchase URL')
            ->tooltip('Open purchase URL')
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->color('gray')
            ->iconButton()
            ->url($url, shouldOpenInNewTab: true)
            ->visible(fn (Action $action) => Str::isUrl((string) $action->evaluate($url), ['http', 'https']));
    }

    private static function imageFromUrl(): Action
    {
        return Action::make('imageFromUrl')
            ->label('Use a URL')
            ->icon(Heroicon::OutlinedLink)
            ->modalHeading('Image from a URL')
            ->modalSubmitActionLabel('Download')
            ->modalWidth(Width::Large)
            ->schema([self::url('url')->required()])
            ->action(function (Action $action, array $data, FileUpload $component, Component $livewire) {
                try {
                    $image = ItemImage::download($data['url']);
                } catch (CannotDownloadImage $exception) {
                    $livewire->addError('mountedActions.'.array_key_last($livewire->mountedActions).'.data.url', $exception->getMessage());
                    $action->halt();
                }

                $component->rawState([(string) Str::uuid() => $image]);
            });
    }
}
