<?php

namespace App\Mcp\Tools;

use App\Mcp\Refused;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Supply;
use App\Models\Tool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;

/** For the tools that put items on an order. They also use BuysThings. */
trait AddsOrderItems
{
    private function projectField(JsonSchema $schema): Type
    {
        return $schema->array()->items($schema->integer())->description('Which projects it is for. All that have it on their order list when it is left out.');
    }

    /** @return array<string, mixed> */
    private function projectRules(): array
    {
        return [
            'project_ids' => ['array', 'list'],
            'project_ids.*' => ['integer', 'exists:projects,id'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function addItem(Order $order, array $data): OrderItem
    {
        $item = $this->boughtItem($data);
        $orderItem = $order->items()->create([
            'supply_id' => $item instanceof Supply ? $item->id : null,
            'tool_id' => $item instanceof Tool ? $item->id : null,
            ...$this->boughtColumns($item, $data),
        ]);
        $orderItem->orderFor($this->neededIds($item, $data['project_ids'] ?? null));

        return $orderItem;
    }

    /**
     * @param  ?list<int>  $projectIds
     * @return list<int> The ids of the NeededSupply records of these projects.
     */
    private function neededIds(Tool|Supply $item, ?array $projectIds): array
    {
        if (! $item instanceof Supply) {
            return [];
        }

        $needed = $item->neededSupplies()->ofOpenProjects()
            ->when($projectIds === null, fn ($query) => $query->where('to_order', '>', 0), fn ($query) => $query->whereIn('project_id', $projectIds))
            ->pluck('id', 'project_id');

        if ($projectIds !== null && $needed->count() < count(array_unique($projectIds))) {
            throw new Refused("Not all of these projects need {$item->name}. Save that first with set-needed-supply.");
        }

        return $needed->values()->all();
    }
}
