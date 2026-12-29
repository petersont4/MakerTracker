<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class MoveStock extends Change
{
    protected string $description = 'Moves some of a supply to another location, or a whole spool, roll or bottle.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'supply_id' => $schema->integer()->description('For what is counted in pieces.'),
            'from_location_id' => $schema->integer()->nullable()->description('The only location that has some when it is left out, and null for what has no location.'),
            'quantity' => $schema->number()->description('Everything there when it is left out.'),
            'spool_id' => $schema->integer()->description('For a spool, roll or bottle, which moves as a whole.'),
            'to_location_id' => $schema->integer()->nullable()->required()->description('Null for no location.'),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'supply_id' => ['required_without:spool_id', 'integer', 'exists:supplies,id'],
            'from_location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'quantity' => ['prohibits:spool_id', ...self::QUANTITY],
            'spool_id' => ['integer', 'exists:spools,id'],
            'to_location_id' => ['present', 'nullable', 'integer', 'exists:locations,id'],
        ];
    }

    protected function run(array $data): array
    {
        [$supply, $spool] = $this->supplyAndSpool($data);

        if ($spool !== null) {
            $supply->moveSpool($spool, $data['to_location_id']);

            return Present::spool($spool->fresh(), $supply);
        }

        $from = $this->location($supply, $data, 'from_location_id');
        $quantity = $data['quantity'] ?? $supply->stockAt($from);
        $this->refuseFractions($supply, $quantity);

        if ($from == $data['to_location_id']) {
            throw new Refused('It is there already.');
        }

        if ($quantity <= 0) {
            throw new Refused('There is nothing to move.');
        }

        $supply->moveStock($quantity, $from, $data['to_location_id']);

        return Present::supplyDetails($supply);
    }
}
