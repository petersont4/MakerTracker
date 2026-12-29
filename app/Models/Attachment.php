<?php

namespace App\Models;

use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A file or a link of a tool or a supply, such as a datasheet. */
#[Fillable(['name', 'file', 'url'])]
class Attachment extends Model
{
    /** @use HasFactory<AttachmentFactory> */
    use HasFactory;

    /** Only people who are logged in can open what is on this disk. */
    public const DISK = 'local';

    public const FOLDER = 'attachments';

    protected static function booted(): void
    {
        static::deleted(fn (self $attachment) => $attachment->deleteFile());
    }

    /** @return BelongsTo<Tool, $this> */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(Tool::class);
    }

    /** @return BelongsTo<Supply, $this> */
    public function supply(): BelongsTo
    {
        return $this->belongsTo(Supply::class);
    }

    public function deleteFile(): void
    {
        if ($this->file !== null) {
            Storage::disk(self::DISK)->delete($this->file);
        }
    }

    public function isFile(): bool
    {
        return $this->file !== null;
    }

    /** Where to open it. */
    public function link(): string
    {
        return $this->isFile() ? route('filament.admin.attachment', $this) : $this->url;
    }

    /** Its name with the extension of the file, which can be gone after renaming it. */
    public function downloadName(): string
    {
        $extension = pathinfo($this->file, PATHINFO_EXTENSION);
        $name = str_replace(['/', '\\', '%'], '-', $this->name);

        return $extension === '' || Str::endsWith(Str::lower($name), Str::lower(".{$extension}")) ? $name : "{$name}.{$extension}";
    }
}
