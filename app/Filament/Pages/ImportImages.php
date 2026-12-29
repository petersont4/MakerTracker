<?php

namespace App\Filament\Pages;

use App\Enums\ImportType;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Supplies\SupplyResource;
use App\Filament\Resources\Tools\ToolResource;
use App\Models\Import;
use App\Models\ImportImage;
use App\Models\Tool;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

/**
 * Downloads the images of an import, a few at a time while the page is open. Someone who leaves comes back here
 * from the Import page. The ones that can't be downloaded stay listed until Done is clicked.
 */
class ImportImages extends Page
{
    protected static ?string $title = 'Images';

    protected static ?string $slug = 'import/images';

    protected static bool $shouldRegisterNavigation = false;

    /** After this many seconds, the page shows how far it is. */
    private const SECONDS_AT_A_TIME = 3;

    public function mount(): void
    {
        if (! self::hasImages()) {
            $this->redirect(ImportFile::getUrl());
        }
    }

    /** Whether there is something to download or to look at. */
    public static function hasImages(): bool
    {
        return self::images()->exists();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.import-images')->viewData([
                'total' => self::images()->count(),
                'waiting' => self::images()->waiting()->count(),
                'failed' => self::images()->whereNotNull('error')->with(['tool', 'supply'])->orderBy('id')->get()
                    ->map(fn (ImportImage $image) => [
                        'name' => $image->item()->name,
                        'item' => $image->item() instanceof Tool
                            ? ToolResource::getUrl('edit', ['record' => $image->item()])
                            : SupplyResource::getUrl('edit', ['record' => $image->item()]),
                        'url' => $image->url,
                        'error' => $image->error,
                    ]),
            ]),
        ]);
    }

    /** The page calls this again and again until there are none left. */
    public function downloadImages(): void
    {
        $start = microtime(true);

        while (microtime(true) - $start < self::SECONDS_AT_A_TIME && ($image = self::images()->waiting()->orderBy('id')->first()) !== null) {
            set_time_limit(90);
            $image->download();
        }

        if (self::images()->waiting()->doesntExist() && self::images()->whereNotNull('error')->doesntExist()) {
            $this->finish();
        }
    }

    protected function getHeaderActions(): array
    {
        $isDownloading = fn () => self::images()->waiting()->exists();

        return [
            Action::make('done')
                ->hidden($isDownloading)
                ->action($this->finish(...)),
            Action::make('tryAgain')
                ->label('Try again')
                ->color('gray')
                ->hidden($isDownloading)
                ->action(function () {
                    self::images()->whereNotNull('error')->update(['error' => null]);
                    $this->refreshImages();
                }),
            Action::make('stop')
                ->color('gray')
                ->visible($isDownloading)
                ->requiresConfirmation()
                ->modalHeading('Stop downloading?')
                ->modalDescription('The other images won\'t be added.')
                ->modalSubmitActionLabel('Stop')
                ->action(function () {
                    self::images()->waiting()->delete();

                    if (self::images()->whereNotNull('error')->doesntExist()) {
                        $this->finish();
                    }

                    $this->refreshImages();
                }),
        ];
    }

    /** The page was made before the button was clicked, so it is made again. */
    private function refreshImages(): void
    {
        $this->cacheSchema('content', null);
    }

    private function finish(): void
    {
        $count = self::images()->whereNotNull('downloaded_at')->count();
        $type = Import::query()->where('user_id', auth()->id())->whereNotNull('imported_at')->latest('imported_at')->latest('id')->first()?->type;
        self::images()->delete();

        if ($count > 0) {
            Notification::make()->success()->title($count === 1 ? 'Added 1 image' : 'Added '.Number::format($count).' images')->send();
        }

        $this->redirect($type === ImportType::Receipts ? OrderResource::getUrl() : SupplyResource::getUrl());
    }

    /** @return Builder<ImportImage> */
    private static function images(): Builder
    {
        return ImportImage::query()->importedBy(auth()->user());
    }
}
