<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Project;
use App\Models\Purchase;
use App\Models\StockChange;
use App\Models\Supply;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class UseSupply extends Change
{
    protected string $description = 'Takes out of stock what a project used, prints included. With a use_id, it corrects what was saved before, and the difference goes back into stock.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'use_id' => $schema->integer()->description('From show-project, to correct that one. Leave out to add a new one.'),
            'project_id' => $schema->integer(),
            'supply_id' => $schema->integer(),
            'spool_id' => $schema->integer()->description('Which spool, roll or bottle, for what is on those.'),
            'location_id' => $schema->integer()->nullable()->description('For pieces. The only location that has some when it is left out, and null for what has no location.'),
            'quantity' => $schema->number()->description('In the unit of the supply, such as grams for a print.'),
            'note' => $schema->string()->nullable()->description('Such as what was printed.'),
            'cost_purchase_id' => $schema->integer()->nullable()->description('Only when the user wants the cost of a certain purchase. Otherwise the highest cost counts.'),
            'use_anyway' => $schema->boolean()->description('Uses what is set aside for another project. Only when the user agreed to that.'),
        ];
    }

    protected function rules(array $input): array
    {
        $isNew = ! isset($input['use_id']);
        $onlyNew = $isNew ? [] : ['prohibited'];

        return [
            'use_id' => ['integer', 'exists:stock_changes,id'],
            'project_id' => [...$onlyNew ?: ['required'], 'integer', 'exists:projects,id'],
            'supply_id' => [...$onlyNew ?: ['required_without:spool_id'], 'integer', 'exists:supplies,id'],
            'spool_id' => [...$onlyNew, 'integer', 'exists:spools,id'],
            'location_id' => [...$onlyNew, 'nullable', 'integer', 'exists:locations,id'],
            'quantity' => [$isNew ? 'required' : 'filled', ...self::QUANTITY],
            'note' => ['nullable', 'string', 'max:255'],
            'cost_purchase_id' => ['nullable', 'integer', 'exists:purchases,id'],
            'use_anyway' => ['boolean'],
        ];
    }

    protected function run(array $data): array
    {
        if (isset($data['use_id'])) {
            return $this->correct($data);
        }

        $project = Project::query()->findOrFail($data['project_id']);
        $this->refuseComplete($project);
        [$supply, $spool] = $this->supplyAndSpool($data);
        $this->check($supply, $project, $data['quantity'], $data);
        $purchase = $this->costPurchase($supply, $data['cost_purchase_id'] ?? null);

        $spool === null
            ? $supply->useStock($data['quantity'], $this->location($supply, $data), $project, $purchase, $data['note'] ?? null)
            : $supply->useFromSpool($spool, $data['quantity'], $data['note'] ?? null, $project, $purchase);

        return $this->present($project->uses()->latest('id')->first(), $supply);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function correct(array $data): array
    {
        $use = StockChange::query()->whereNotNull('project_id')->find($data['use_id']) ?? throw new Refused('That isn\'t something a project used.');
        $this->refuseComplete($use->project);
        $quantity = $data['quantity'] ?? $use->batchQuantity();
        $this->check($use->supply, $use->project, $quantity, $data, $use->batchQuantity());

        $use->supply->changeUse(
            $use,
            $quantity,
            $this->costPurchase($use->supply, array_key_exists('cost_purchase_id', $data) ? $data['cost_purchase_id'] : $use->cost_purchase_id),
            array_key_exists('note', $data) ? $data['note'] : $use->reason,
        );

        // With another quantity it is saved again, so it has a new id.
        return $this->present($use->fresh() ?? $use->project->uses()->latest('id')->first(), $use->supply);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  float  $before  How much this use took already.
     */
    private function check(Supply $supply, Project $project, float $quantity, array $data, float $before = 0): void
    {
        $this->refuseFractions($supply, $quantity);

        // More than there is gets its own message.
        if (($data['use_anyway'] ?? false) || $quantity > round($supply->totalStock() + $before, 3)) {
            return;
        }

        $missing = $supply->missingForOthers($quantity, $project, $before);

        if ($missing !== []) {
            throw new Refused(collect($missing)->map(fn (float $amount, string $name) => "{$supply->unit->format($amount)} set aside for {$name}.")->implode(' ')
                .' Ask the user whether to use it anyway, and give use_anyway.');
        }
    }

    private function costPurchase(Supply $supply, ?int $id): ?Purchase
    {
        return $id === null ? null : $supply->purchases()->find($id) ?? throw new Refused("That purchase isn't of {$supply->name}.");
    }

    /** @return array<string, mixed> */
    private function present(StockChange $use, Supply $supply): array
    {
        return [
            'saved' => Present::projectUse($use),
            'project_cost' => round($use->project->fresh(Project::COST_RELATIONS)->cost(), 2),
            'back_on_order_lists' => $supply->describeBackOnOrderLists(),
            'supply' => Present::supply($supply->fresh()),
        ];
    }
}
