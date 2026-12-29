<?php

namespace App\Mcp\Tools;

use App\Exceptions\MoreThanOrdered;
use App\Exceptions\NotEnoughStock;
use App\Exceptions\ProjectIsComplete;
use App\Mcp\Action;
use App\Mcp\Refused;
use App\Models\Project;
use App\Models\Spool;
use App\Models\Supply;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Laravel\Mcp\Response;

/** Something that Claude can add or change. All of it is saved, or nothing when a part of it isn't possible. */
abstract class Change extends Action
{
    protected const COST = ['nullable', 'numeric', 'decimal:0,4', 'min:0', 'max:9999999'];

    protected const MONEY = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999'];

    protected const QUANTITY = ['numeric', 'decimal:0,3', 'gt:0', 'max:9999999'];

    /** @return array<string, mixed> */
    public function annotations(): array
    {
        return ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];
    }

    /** @param  array<string, mixed>  $data */
    protected function respond(array $data): Response
    {
        try {
            return DB::transaction(fn () => Response::json($this->run($data)));
        } catch (Refused|NotEnoughStock|MoreThanOrdered|ProjectIsComplete|InvalidArgumentException $exception) {
            return Response::error("Not saved. {$exception->getMessage()}");
        }
    }

    /** Only for a supply that is counted in pieces. */
    protected function refuseFractions(Supply $supply, float $quantity): void
    {
        if ($supply->unit->isWhole() && $quantity != (int) $quantity) {
            throw new Refused("{$supply->name} is counted in whole pieces.");
        }
    }

    protected function refuseComplete(Project $project): void
    {
        if ($project->isComplete()) {
            throw new ProjectIsComplete($project);
        }
    }

    /**
     * The location that was given, or the only one there is. Null means no location.
     *
     * @param  array<string, mixed>  $data
     * @param  bool  $canBeEmpty  Whether a location without stock can be meant too.
     */
    protected function location(Supply $supply, array $data, string $field = 'location_id', bool $canBeEmpty = false): ?int
    {
        if (array_key_exists($field, $data)) {
            return $data[$field];
        }

        $stock = $supply->stockList();
        $filled = array_values(array_filter($stock, fn (array $place) => $place['quantity'] > 0));

        return match (true) {
            count($filled) === 1 && ! $canBeEmpty => $filled[0]['location']?->id,
            count($stock) === 1 => $stock[0]['location']?->id,
            default => throw new Refused("Say which {$field}: ".collect($stock)->map(fn (array $place) => ($place['location']?->id ?? 'null')
                .' ('.($place['location']?->fullNameWithPosition() ?? 'No location').', '.$supply->unit->format($place['quantity']).')')->implode(', ').'.'),
        };
    }

    /**
     * The supply, with the spool, roll or bottle when it has those. Without a spool_id it is the only one that isn't empty.
     *
     * @param  array<string, mixed>  $data
     * @return array{Supply, ?Spool}
     */
    protected function supplyAndSpool(array $data): array
    {
        if (isset($data['spool_id'])) {
            $spool = Spool::query()->findOrFail($data['spool_id']);

            if (isset($data['supply_id']) && $spool->supply_id != $data['supply_id']) {
                throw new Refused("{$spool->fullName()} is of another supply.");
            }

            return [$spool->supply, $spool];
        }

        $supply = Supply::query()->findOrFail($data['supply_id']);

        if (! $supply->hasSpools()) {
            return [$supply, null];
        }

        $spools = $supply->spools()->withLeft()->notEmpty()->orderBy('id')->get();

        return match ($spools->count()) {
            0 => throw new Refused("Nothing is left of {$supply->name}."),
            1 => [$supply, $spools->first()->setRelation('supply', $supply)],
            default => throw new Refused('Say which spool_id: '.$spools->map(fn (Spool $spool) => "{$spool->id} (".$supply->unit->format($spool->left()).' left)')->implode(', ').'.'),
        };
    }
}
