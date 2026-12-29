<?php

namespace App\Imports;

use Illuminate\Support\Str;

/** Reads the URLs in a cell. Each one can have a name in front, such as "DigiKey: https://example.com/led". */
class Urls
{
    private const MAX_LENGTH = 2048;

    /** One starts at the beginning or after a space or sign, so that a URL inside another one isn't split off. */
    private const PATTERN = '~(?<![^\s,;:|])https?://\S+?(?=[,;|]*(?:\s|$)|[,;|]+https?://)~i';

    /**
     * @param  list<array{name: ?string, url: string}>  $found
     * @param  list<string>  $unusable  The parts that aren't a URL.
     */
    private function __construct(
        public readonly array $found,
        public readonly array $unusable,
    ) {}

    public static function read(int|float|string|null $value): self
    {
        $text = (string) $value;
        $found = $unusable = [];
        $position = 0;
        preg_match_all(self::PATTERN, $text, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [$url, $start]) {
            $name = self::clean(substr($text, $position, $start - $position));
            $position = $start + strlen($url);

            if (strlen($url) <= self::MAX_LENGTH && Str::isUrl($url, ['http', 'https'])) {
                $found[] = ['name' => $name === '' ? null : mb_substr($name, 0, 255), 'url' => $url];
            } else {
                $unusable[] = $url;
            }
        }

        $rest = self::clean(substr($text, $position));

        return new self($found, $rest === '' ? $unusable : [...$unusable, $rest]);
    }

    private static function clean(string $text): string
    {
        return preg_replace('/^[\s,;:|–-]+|[\s,;:|–-]+$/u', '', $text);
    }
}
