<?php

namespace Database\Factories;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A link. Say which tool or supply it is of.
 *
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Datasheet',
            'url' => 'https://example.com/datasheet',
        ];
    }

    /** A file with this in it. */
    public function file(string $contents = 'Sample', string $extension = 'txt'): static
    {
        return $this->state(function () use ($contents, $extension) {
            $path = Attachment::FOLDER.'/'.Str::random(40).'.'.$extension;
            Storage::disk(Attachment::DISK)->put($path, $contents);

            return ['file' => $path, 'url' => null];
        });
    }
}
