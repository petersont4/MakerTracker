<?php

namespace App\Mcp\Tools;

use App\Mcp\Present;
use App\Mcp\Refused;
use App\Models\Spool;
use App\Models\Supply;
use Illuminate\Contracts\JsonSchema\JsonSchema;

class CountStock extends Change
{
    protected string $description = 'Saves how much there really is: of a supply in one location, or on one spool, roll or bottle. Less than recorded is saved as Shrink and needs a reason. More is added as found, at no cost, so use save-purchase for what was bought.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'supply_id' => $schema->integer()->description('For what is counted in pieces.'),
            'location_id' => $schema->integer()->nullable()->description('The only location of the supply when it is left out, and null for what has no location.'),
            'spool_id' => $schema->integer()->description('For a spool, roll or bottle.'),
            'quantity' => $schema->number()->description('How much there is in total. 0 marks a spool, roll or bottle as empty.'),
            'scale_weight' => $schema->number()->description('Instead of a quantity, for filament: what the scale shows in grams, with the spool itself.'),
            'empty_spool_id' => $schema->integer()->description('With scale_weight: which empty spool of the brand it is, from list-choices.'),
            'reason' => $schema->string()->description('Why there is less.'),
        ];
    }

    protected function rules(array $input): array
    {
        return [
            'supply_id' => ['required_without:spool_id', 'integer', 'exists:supplies,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'spool_id' => ['integer', 'exists:spools,id'],
            'quantity' => ['required_without:scale_weight', 'prohibits:scale_weight', 'numeric', 'decimal:0,3', 'min:0', 'max:9999999'],
            'scale_weight' => ['numeric', 'decimal:0,2', 'min:0', 'max:9999999'],
            'empty_spool_id' => ['required_with:scale_weight', 'integer', 'exists:empty_spools,id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function run(array $data): array
    {
        [$supply, $spool] = $this->supplyAndSpool($data);

        return $spool === null ? $this->countPieces($supply, $data) : $this->countSpool($supply, $spool, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function countPieces(Supply $supply, array $data): array
    {
        if (! isset($data['quantity'])) {
            throw new Refused('Only filament can be weighed.');
        }

        $this->refuseFractions($supply, $data['quantity']);
        $locationId = $this->location($supply, $data, canBeEmpty: true);
        $this->askReason($supply, $supply->stockAt($locationId), $data['quantity'], $data);
        $changes = $supply->countStock($data['quantity'], $locationId, $data['reason'] ?? null);

        return ['changes' => $changes === [] ? 'It matches the recorded stock.' : $changes, 'back_on_order_lists' => $supply->describeBackOnOrderLists(), 'supply' => Present::supply($supply->fresh())];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function countSpool(Supply $supply, Spool $spool, array $data): array
    {
        if (isset($data['scale_weight'])) {
            $emptySpool = $supply->filamentBrand?->emptySpools()->find($data['empty_spool_id'])
                ?? throw new Refused('That empty spool isn\'t one of this brand. See list-choices. The user can add one in MakerTracker under Settings > Filament brands.');

            if ($data['scale_weight'] < $emptySpool->weight) {
                throw new Refused("The empty spool alone weighs {$emptySpool->formattedWeight()}.");
            }

            $this->askReason($supply, $spool->left(), round($data['scale_weight'] - $emptySpool->weight, 3), $data);
            $difference = $supply->weighSpool($spool, $data['scale_weight'], $emptySpool, $data['reason'] ?? null);
        } else {
            if ($supply->isFilament() && $data['quantity'] > 0) {
                throw new Refused('Filament is weighed. Give the scale_weight and empty_spool_id instead.');
            }

            $this->askReason($supply, $spool->left(), $data['quantity'], $data);
            $difference = $supply->countSpool($spool, $data['quantity'], $data['reason'] ?? null);
        }

        return ['difference' => $difference, 'back_on_order_lists' => $supply->describeBackOnOrderLists(), ...Present::spool($spool->fresh(), $supply)];
    }

    /** @param  array<string, mixed>  $data */
    private function askReason(Supply $supply, float $recorded, float $counted, array $data): void
    {
        if (round($counted, 3) < $recorded && ! isset($data['reason'])) {
            throw new Refused("That is {$supply->unit->format(round($recorded - $counted, 3))} less than recorded, which is Shrink. Ask the user for the reason.");
        }
    }
}
