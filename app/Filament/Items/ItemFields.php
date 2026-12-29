<?php

namespace App\Filament\Items;

use App\Exceptions\CannotDownloadImage;
use App\Filament\PhotoField;
use App\Filament\Purchases\PurchaseFields;
use App\Support\ItemImage;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\TextInput;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Component;

/** What the forms of a tool and a supply share: the image and the purchase links. */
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

    /** One row for each store. The first one is listed first everywhere. */
    public static function purchaseLinks(): Repeater
    {
        return Repeater::make('purchaseLinks')
            ->label('Purchase links')
            ->relationship()
            ->orderColumn('position')
            ->table([
                TableColumn::make('Store')->width('35%'),
                TableColumn::make('URL')->markAsRequired(),
            ])
            ->schema([
                PurchaseFields::store()->placeholder('None'),
                self::url('url')
                    ->required()
                    ->live(onBlur: true)
                    ->suffixAction(self::openUrl()),
            ])
            ->defaultItems(0)
            ->addActionLabel('Add purchase link')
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

    /**
     * Opens the purchase link in a new tab. When there are several, it asks which one.
     *
     * @param  Closure  $links  Gives a collection of PurchaseLinks.
     */
    public static function openPurchaseLinks(Closure $links): Action
    {
        return Action::make('openPurchaseLinks')
            ->label(fn (Action $action) => $action->evaluate($links)->count() === 1 ? 'Open purchase link' : 'Purchase links')
            ->tooltip(fn (Action $action) => $action->getLabel())
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->color('gray')
            ->iconButton()
            ->visible(fn (Action $action) => $action->evaluate($links)->isNotEmpty())
            ->url(function (Action $action) use ($links) {
                $all = $action->evaluate($links);

                return $all->count() === 1 ? $all->first()->url : null;
            }, shouldOpenInNewTab: true)
            ->modalContent(fn (Action $action) => view('filament.purchase-links', ['links' => $action->evaluate($links)]))
            ->modalWidth(Width::Medium)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    private static function openUrl(): Action
    {
        return Action::make('openUrl')
            ->label('Open')
            ->tooltip('Open')
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->color('gray')
            ->url(fn (?string $state) => $state, shouldOpenInNewTab: true)
            ->visible(fn (?string $state) => Str::isUrl((string) $state, ['http', 'https']));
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
