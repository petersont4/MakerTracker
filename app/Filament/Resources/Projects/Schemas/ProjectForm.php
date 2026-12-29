<?php

namespace App\Filament\Resources\Projects\Schemas;

use App\Filament\MarkupField;
use App\Filament\PhotoField;
use App\Filament\RateField;
use App\Filament\Resources\Customers\Schemas\CustomerForm;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\SiteSetting;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        self::name(),
                        self::customer()
                            // The invoice is for this customer.
                            ->disabled(fn (?Project $record) => $record?->invoice !== null),
                        Select::make('project_status_id')
                            ->label('Status')
                            ->relationship('status', 'name', fn (Builder $query) => $query->orderBy('position'))
                            ->default(fn () => ProjectStatus::forNewProjects()?->id)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->rule(fn (?Project $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                                if ($record?->invoice !== null && ! ProjectStatus::query()->find($value)?->is_complete) {
                                    $fail("Delete invoice {$record->invoice->number} first.");
                                }
                            }),
                        RateField::make('labor_rate')
                            ->label('Labor rate')
                            ->default(fn () => SiteSetting::current()->labor_rate)
                            ->placeholder(fn () => SiteSetting::current()->labor_rate)
                            // It would change what the project cost.
                            ->disabled(fn (?Project $record) => $record?->isComplete() === true),
                        MarkupField::make()
                            ->default(fn () => SiteSetting::current()->markup)
                            ->placeholder(fn () => SiteSetting::current()->markup)
                            // It would change what the project costs the customer.
                            ->disabled(fn (?Project $record) => $record?->isComplete() === true),
                        Textarea::make('notes')
                            ->autosize()
                            ->maxLength(5000)
                            ->columnSpanFull(),
                        PhotoField::make('photos', Project::PHOTO_DISK, Project::PHOTO_FOLDER)
                            ->multiple()
                            ->reorderable()
                            ->appendFiles()
                            ->openable()
                            ->panelLayout('grid')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function name(): TextInput
    {
        return TextInput::make('name')
            ->required()
            ->trim()
            ->maxLength(255)
            ->columnSpanFull();
    }

    public static function customer(): Select
    {
        return Select::make('customer_id')
            ->label('Customer')
            ->placeholder(Project::NO_CUSTOMER)
            ->relationship('customer', 'name')
            // Filled in already when the project is added from the page of a customer.
            ->default(fn () => Customer::query()->whereKey(request()->integer('customer'))->value('id'))
            ->searchable()
            ->preload()
            ->createOptionForm(CustomerForm::fields())
            ->createOptionModalHeading('New customer')
            ->createOptionAction(fn (Action $action) => $action->label('New customer'));
    }
}
