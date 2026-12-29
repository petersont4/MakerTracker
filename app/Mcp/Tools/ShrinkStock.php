<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class ShrinkStock extends Change
{
    protected string $description = 'Takes some out of stock without a project, such as lost or broken pieces, or a test or failed print. Use use-supply for what a project used.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'supply_id' => $schema->integer()->description('For what is counted in pieces.'),
            'location_id' => $schema->integer()->nullable()->description('The only location that has some when it is left out, and null for what has no location.'),
            'spool_id' => $schema->integer()->description('For a spool, roll or bottle.'),
            'quantity' => $schema->number()->required()->description('How much is gone.'),
            'reason' => $schema->string()->required()->description('From the user. Use one from list-choices when it fits.'),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'supply_id' => ['required_without:spool_id', 'integer', 'exists:supplies,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'spool_id' => ['integer', 'exists:spools,id'],
            'quantity' => ['required', ...self::QUANTITY],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    protected function run(array $data): array
    {
        [$supply, $spool] = $this->supplyAndSpool($data);
        $this->refuseFractions($supply, $data['quantity']);

        $spool === null
            ? $supply->shrink($data['quantity'], $this->location($supply, $data), $data['reason'])
            : $supply->shrinkSpool($spool, $data['quantity'], $data['reason']);

        return [
            'back_on_order_lists' => $supply->describeBackOnOrderLists(),
            ...$spool === null ? [] : ['spool' => Present::spool($spool->fresh(), $supply)],
            'supply' => Present::supply($supply->fresh()),
        ];
    }
}
