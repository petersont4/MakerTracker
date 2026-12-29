<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Project;
use App\Models\Supply;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class SetNeededSupply extends Change
{
    protected string $description = 'Saves how much of a supply a project still needs, without what it used already. What is in stock is set aside for it, and the rest goes on its order list.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'project_id' => $schema->integer()->required(),
            'supply_id' => $schema->integer()->required(),
            'quantity' => $schema->number()->required()->description('The total it still needs. This replaces the amount that was saved before.'),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'supply_id' => ['required', 'integer', 'exists:supplies,id'],
            'quantity' => ['required', ...self::QUANTITY],
        ];
    }

    protected function run(array $data): array
    {
        $project = Project::query()->findOrFail($data['project_id']);
        $supply = Supply::query()->findOrFail($data['supply_id']);
        $this->refuseFractions($supply, $data['quantity']);

        $onOrder = $supply->neededSupplies()->whereBelongsTo($project)->first()?->onOrder() ?? 0;

        if ($data['quantity'] < $onOrder) {
            throw new Refused("{$supply->unit->format($onOrder)} on order already.");
        }

        $supply->setNeeded($project, $data['quantity']);

        return ['supplies_needed' => Present::projectDetails($project)['supplies_needed']];
    }
}
