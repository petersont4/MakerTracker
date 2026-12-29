<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use App\Models\PurchaseLink;
use App\Support\ItemImage;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** Shared by tools and supplies: an image that is used as the icon, purchase links, and files and links such as datasheets. */
trait HasImageAndFiles
{
    protected static function bootHasImageAndFiles(): void
    {
        static::updated(function (self $item) {
            if ($item->wasChanged('image')) {
                $item->deleteImage($item->getOriginal('image'));
            }
        });

        // The database deletes the attachments along with it, so their files are looked up before that.
        static::deleting(fn (self $item) => $item->load('attachments'));

        static::deleted(function (self $item) {
            $item->deleteImage($item->image);
            $item->attachments->each->deleteFile();
        });
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * Its pages in stores, in the order that was chosen.
     *
     * @return HasMany<PurchaseLink, $this>
     */
    public function purchaseLinks(): HasMany
    {
        return $this->hasMany(PurchaseLink::class)->orderBy('position')->orderBy('id');
    }

    public function imageUrl(): ?string
    {
        return $this->image === null ? null : route('filament.admin.item-image', basename($this->image));
    }

    private function deleteImage(?string $image): void
    {
        if ($image !== null) {
            Storage::disk(ItemImage::DISK)->delete($image);
        }
    }
}
