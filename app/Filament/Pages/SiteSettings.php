<?php

namespace App\Filament\Pages;

use App\Filament\ColorSchemeField;
use App\Filament\MarkupField;
use App\Filament\PhotoField;
use App\Filament\RateField;
use App\Models\SiteSetting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Choices that apply to the whole site. To add one: a column on site_settings, a
 * starting value in the SiteSetting model, and a section in form().
 *
 * @property-read Schema $form
 */
class SiteSettings extends Page
{
    protected static ?string $title = 'Site settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 1;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(SiteSetting::current()->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Color')
                    ->description('Click one to see how it looks, then save it.')
                    ->aside()
                    ->schema([
                        ColorSchemeField::make('color_scheme')->label('Color')->hiddenLabel(),
                    ]),
                Section::make('Labor')
                    ->description('New projects start with this rate.')
                    ->aside()
                    ->schema([
                        RateField::make('labor_rate'),
                    ]),
                Section::make('Materials')
                    ->description('New projects start with this markup.')
                    ->aside()
                    ->schema([
                        MarkupField::make()->label('Markup'),
                    ]),
                Section::make('Estimates and invoices')
                    ->description('Shown at the top of the PDF.')
                    ->aside()
                    ->columns(2)
                    ->schema([
                        TextInput::make('business_name')
                            ->label('Name')
                            ->trim()
                            ->maxLength(255)
                            ->columnSpanFull(),
                        Textarea::make('business_address')
                            ->label('Address')
                            ->autosize()
                            ->maxLength(1000)
                            ->columnSpanFull(),
                        TextInput::make('business_email')
                            ->label('Email')
                            ->email()
                            ->trim()
                            ->maxLength(255),
                        TextInput::make('business_phone')
                            ->label('Phone')
                            ->trim()
                            ->maxLength(255),
                        PhotoField::make('logo', SiteSetting::LOGO_DISK, SiteSetting::LOGO_FOLDER)
                            ->automaticallyResizeImagesToWidth('800')
                            ->automaticallyResizeImagesToHeight('800')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('settings-form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Save')->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        SiteSetting::current()->fill($this->form->getState())->save();

        // The preview already shows the new color, so the page doesn't have to load again.
        Notification::make()->success()->title('The settings are saved')->send();
    }
}
