<?php

namespace App\Filament\Spools;

use App\Enums\Unit;
use App\Exceptions\NotEnoughStock;
use App\Filament\Locations\LocationField;
use App\Filament\NumberField;
use App\Filament\Projects\ProjectSelect;
use App\Filament\Resources\FilamentBrands\FilamentBrandResource;
use App\Filament\Stock\StockActions;
use App\Models\EmptySpool;
use App\Models\Project;
use App\Models\Spool;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;
use Livewire\Component;

/** The buttons that change a spool. They work in the lists of spools, and on the page of one. */
class SpoolActions
{
    /** The event of the Weigh button in the message that there isn't enough. WeighsInstead listens to it. */
    public const WEIGH_INSTEAD = 'weigh-spool-instead';

    /** How a dropdown says "no location", because an empty choice means that nothing was chosen. */
    private const NO_LOCATION = 'none';

    public static function logPrint(): Action
    {
        return self::takeOut('logPrint', 'Log print', Heroicon::OutlinedPrinter, 'Filament used', 'Print logged', [
            ProjectSelect::make()->required(),
            TextInput::make('reason')
                ->label('Print')
                ->placeholder('What you printed (optional)')
                ->trim()
                ->maxLength(255),
        ], self::useForProject(...));
    }

    /** What isn't for a project, such as a test print. */
    public static function shrink(): Action
    {
        return self::takeOut('shrink', 'Shrink', Heroicon::OutlinedMinusCircle, 'Quantity', 'Shrink saved', [
            StockActions::reason()->required(),
        ], fn (Spool $spool, array $data) => $spool->supply->shrinkSpool($spool, (float) $data['quantity'], $data['reason']))
            ->modalDescription('Takes some off without a project, such as a test or failed print.');
    }

    public static function weigh(): Action
    {
        return self::make('weigh', 'Weigh', Heroicon::OutlinedScale)
            ->modalDescription('Put the spool on a scale. Less than recorded is saved as Shrink, and more as Found.')
            ->schema(fn (Spool $record) => [
                Select::make('empty_spool_id')
                    ->label('Empty spool')
                    ->options(fn () => $record->supply->filamentBrand->emptySpools()->orderBy('name')->get()
                        ->mapWithKeys(fn (EmptySpool $emptySpool) => [$emptySpool->id => $emptySpool->label()]))
                    ->default(self::usualEmptySpool($record))
                    ->noOptionsMessage('Use the + button to add what an empty spool of this brand weighs.')
                    ->createOptionForm(FilamentBrandResource::emptySpoolFields())
                    ->createOptionUsing(fn (array $data) => $record->supply->filamentBrand->emptySpools()->create($data)->id)
                    ->createOptionModalHeading("New empty spool of {$record->supply->filamentBrand->name}")
                    ->createOptionAction(fn (Action $action) => $action->label('New empty spool'))
                    ->live()
                    ->required(),
                NumberField::make('weight', decimals: fn () => 2)
                    ->label('Weight on the scale')
                    ->suffix(Unit::Grams->symbol())
                    ->live(debounce: 400)
                    ->helperText(fn (Get $get) => self::explainWeight($record, $get('weight'), $get('empty_spool_id')))
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                        $emptySpool = EmptySpool::query()->find($get('empty_spool_id'));

                        if ($emptySpool !== null && (float) $value < $emptySpool->weight) {
                            $fail("The empty spool alone weighs {$emptySpool->formattedWeight()}.");
                        }
                    })
                    ->autofocus()
                    ->required(),
                // Asked in the browser while typing, so it is there before Save is clicked.
                StockActions::reason()
                    ->label('Reason for the Shrink')
                    ->required(function (Get $get) use ($record) {
                        $emptySpool = EmptySpool::query()->find($get('empty_spool_id'));

                        return $emptySpool !== null && is_numeric($get('weight'))
                            && round($get('weight') - $emptySpool->weight, 3) < $record->left();
                    })
                    ->markAsRequired()
                    ->visibleJs(self::isLessThanRecordedJs($record)),
            ])
            ->action(function (Component $livewire, Spool $record, array $data) {
                $emptySpool = $record->supply->filamentBrand->emptySpools()->findOrFail($data['empty_spool_id']);
                $difference = $record->supply->weighSpool($record, (float) $data['weight'], $emptySpool, $data['reason'] ?? null);

                self::done($livewire, $record, 'Weight saved', match (true) {
                    $difference < 0 => Unit::Grams->format(-$difference).' saved as Shrink.',
                    $difference > 0 => Unit::Grams->format($difference).' added as found.',
                    default => 'It matches what was recorded.',
                });
            });
    }

    public static function move(): Action
    {
        return self::make('move', 'Move', Heroicon::OutlinedArrowsRightLeft)
            ->schema(fn (Spool $record) => [
                Select::make('location')
                    ->options(fn () => [self::NO_LOCATION => 'No location'] + LocationField::options()->all())
                    ->default($record->location_id ?? self::NO_LOCATION)
                    ->searchable()
                    ->selectablePlaceholder(false)
                    ->required(),
            ])
            ->action(function (Component $livewire, Spool $record, array $data) {
                $record->supply->moveSpool($record, $data['location'] === self::NO_LOCATION ? null : (int) $data['location']);
                self::done($livewire, $record, 'Spool moved');
            });
    }

    public static function finish(): Action
    {
        return self::make('finish', 'Mark as empty', Heroicon::OutlinedCheckCircle)
            ->visible(fn (Spool $record) => $record->left() > 0)
            ->requiresConfirmation()
            ->modalDescription(fn (Spool $record) => "The {$record->formattedLeft()} that is still recorded is saved as Shrink.")
            ->schema([
                StockActions::reason()->required(),
            ])
            ->action(function (Component $livewire, Spool $record, array $data) {
                $record->supply->finishSpool($record, $data['reason'] ?? null);
                self::done($livewire, $record, 'Spool marked as empty');
            });
    }

    /**
     * @param  array<Field>  $fields  What to ask besides the quantity.
     * @param  Closure(Spool, array<string, mixed>): void  $take
     */
    private static function takeOut(string $name, string $label, Heroicon $icon, string $quantityLabel, string $doneTitle, array $fields, Closure $take): Action
    {
        return self::make($name, $label, $icon)
            ->schema(fn (Spool $record) => [
                NumberField::make('quantity', decimals: fn () => 3)
                    ->label($quantityLabel)
                    ->suffix($record->supply->unit->symbol())
                    ->helperText("{$record->formattedLeft()} left.")
                    ->rule('gt:0')
                    ->autofocus()
                    ->required(),
                ...$fields,
            ])
            ->action(function (Action $action, Component $livewire, Spool $record, array $data) use ($doneTitle, $take) {
                try {
                    $take($record, $data);
                } catch (NotEnoughStock $exception) {
                    self::offerToWeigh($record, $exception->getMessage());
                    $action->halt();
                }

                self::done($livewire, $record, $doneTitle);
            });
    }

    /** @param  array<string, mixed>  $data */
    private static function useForProject(Spool $spool, array $data): void
    {
        $spool->supply->useFromSpool($spool, (float) $data['quantity'], $data['reason'] ?? null, Project::query()->findOrFail($data['project_id']));
    }

    private static function make(string $name, string $label, Heroicon $icon): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color('gray')
            ->modalHeading(fn (Spool $record) => "{$label}: {$record->fullName()}")
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large);
    }

    /** The one it was weighed with before, or else the one of the last weighed spool of this filament, or the only one of the brand. */
    private static function usualEmptySpool(Spool $spool): ?int
    {
        $ofBrand = $spool->supply->filamentBrand->emptySpools()->pluck('id');

        return collect([
            $spool->empty_spool_id,
            $spool->supply->spools()->whereNotNull('empty_spool_id')->latest('updated_at')->value('empty_spool_id'),
            $ofBrand->count() === 1 ? $ofBrand->first() : null,
        ])->first(fn (?int $id) => $ofBrand->contains($id));
    }

    /** Such as "820 g with the spool is 590 g of filament. Recorded: 610 g." */
    private static function explainWeight(Spool $spool, mixed $weight, mixed $emptySpoolId): string
    {
        $recorded = "Recorded: {$spool->formattedLeft()} of filament.";
        $emptySpool = EmptySpool::query()->find($emptySpoolId);

        if (! is_numeric($weight) || $emptySpool === null || $weight < $emptySpool->weight) {
            return $recorded;
        }

        return 'That is '.Unit::Grams->format(round($weight - $emptySpool->weight, 3))." without the spool. {$recorded}";
    }

    private static function isLessThanRecordedJs(Spool $spool): string
    {
        $emptySpools = Js::from($spool->supply->filamentBrand->emptySpools()->pluck('weight', 'id'));

        return "((weight, empty) => empty !== undefined && ! [null, undefined, ''].includes(weight) && Number(weight) >= empty && Number(weight) - empty < {$spool->left()})(\$get('weight'), {$emptySpools}[\$get('empty_spool_id')])";
    }

    private static function offerToWeigh(Spool $spool, string $message): void
    {
        Notification::make()
            ->danger()
            ->title('Not saved')
            ->body("{$message} If there is more, weigh it first.")
            ->actions([
                Action::make('weigh')
                    ->button()
                    ->dispatch(self::WEIGH_INSTEAD, ['spool' => $spool->id])
                    ->close(),
            ])
            ->send();
    }

    private static function done(Component $livewire, Spool $spool, string $title, ?string $body = null): void
    {
        Notification::make()
            ->success()
            ->title($title)
            ->body(trim("{$body} {$spool->fresh()->formattedLeft()} left."))
            ->send();

        $livewire->dispatch(StockActions::CHANGED);
    }
}
