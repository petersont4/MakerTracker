<?php

namespace App\Mcp\Tools;

use App\Mcp\Refused;
use App\Models\Tool;

/** For the tools that save an amount of time, of labor or of a printer. */
trait TakesTime
{
    /** @return array<string, mixed> */
    private function timeRules(bool $isNew): array
    {
        return [
            'hours' => [$isNew ? 'required_without:minutes' : 'filled', 'integer', 'min:0', 'max:9999'],
            'minutes' => ['integer', 'min:0', 'max:59'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function minutes(array $data): int
    {
        $minutes = ($data['hours'] ?? 0) * 60 + ($data['minutes'] ?? 0);

        return $minutes > 0 ? $minutes : throw new Refused('Give the time.');
    }

    private function printer(?int $id): ?Tool
    {
        $printer = $id === null ? null : Tool::query()->findOrFail($id);

        if ($printer !== null && ! $printer->is_printer) {
            throw new Refused("{$printer->name} isn't a printer. Turn on is_printer first with save-tool, when it is one.");
        }

        return $printer;
    }
}
