<?php

namespace App\Mcp\Lookups;

use App\Filament\Orders\OrderList;

class ShowOrderLists extends Lookup
{
    protected string $description = 'Shows what has to be ordered: what is below its minimum stock, and what each project needs and isn\'t in stock.';

    protected function run(array $data): array
    {
        return OrderList::lines()
            ->groupBy(fn (array $line) => $line['needed']?->project->name ?? OrderList::GENERAL)
            ->map(fn ($lines, string $list) => [
                'list' => $list,
                'project_id' => $lines->first()['needed']?->project_id,
                'items' => $lines->map(fn (array $line) => [
                    'supply_id' => $line['supply']->id,
                    'supply' => $line['supply']->name,
                    'to_order' => $line['quantity'],
                    'unit' => $line['supply']->unit->value,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
