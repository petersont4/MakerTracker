<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/** The file that adds MakerTracker to the Claude app. It is a zip of what is in resources/claude-extension. */
class ClaudeExtension
{
    public const FILE_NAME = 'makertracker.mcpb';

    /** @param  string  $address  Where MakerTracker is. It is filled in already when Claude asks for it. */
    public static function contents(string $address): string
    {
        $folder = resource_path('claude-extension');
        $manifest = json_decode((string) file_get_contents("{$folder}/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
        $manifest['user_config']['url']['default'] = $address;

        $path = (string) tempnam(sys_get_temp_dir(), 'claude');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The extension could not be made.');
        }

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $zip->addFile("{$folder}/server.js", 'server.js');
        $zip->close();

        $contents = (string) file_get_contents($path);
        unlink($path);

        return $contents;
    }
}
