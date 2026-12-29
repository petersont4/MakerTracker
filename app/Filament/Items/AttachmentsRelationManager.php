<?php

namespace App\Filament\Items;

use App\Models\Attachment;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** The files and links on the page of a tool or a supply, such as datasheets. */
class AttachmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'attachments';

    protected static ?string $title = 'Files and links';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            $this->name(),
            ItemFields::url('url')
                ->required()
                ->hidden(fn (?Attachment $record) => $record?->isFile() ?? false),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->paginated(false)
            ->recordAction(null)
            ->recordUrl(fn (Attachment $record) => $record->link(), shouldOpenInNewTab: true)
            ->columns([
                TextColumn::make('name')
                    ->icon(fn (Attachment $record) => $record->isFile() ? Heroicon::OutlinedDocument : Heroicon::OutlinedLink)
                    ->description(fn (Attachment $record) => $record->isFile() ? null : Str::limit($record->url, 80))
                    ->wrap()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Added')
                    ->date()
                    ->sortable()
                    ->visibleFrom('sm'),
            ])
            ->headerActions([
                $this->addFiles(),
                $this->addLink(),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->tooltip('Edit')
                    ->modalWidth(Width::Large)
                    ->modalHeading(fn (Attachment $record) => "Edit {$record->name}"),
                DeleteAction::make()
                    ->iconButton()
                    ->tooltip('Delete')
                    ->modalHeading(fn (Attachment $record) => "Delete {$record->name}"),
            ])
            ->emptyStateHeading('No files or links yet')
            ->emptyStateDescription(null);
    }

    private function addFiles(): Action
    {
        return Action::make('addFiles')
            ->label('Add files')
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large)
            ->schema([
                FileUpload::make('files')
                    ->multiple()
                    ->required()
                    ->disk(Attachment::DISK)
                    ->directory(Attachment::FOLDER)
                    ->visibility('private')
                    ->preventFilePathTampering()
                    ->previewable(false)
                    ->maxSize(65536)
                    ->helperText('Up to 64 MB each.')
                    ->storeFileNamesIn('names'),
            ])
            ->action(function (array $data) {
                foreach ($data['files'] as $file) {
                    $this->getOwnerRecord()->attachments()->create([
                        'name' => Str::limit($data['names'][$file] ?? basename($file), 255, ''),
                        'file' => $file,
                    ]);
                }

                Notification::make()->success()->title(count($data['files']) === 1 ? 'File added' : 'Files added')->send();
            });
    }

    private function addLink(): Action
    {
        return Action::make('addLink')
            ->label('Add link')
            ->modalSubmitActionLabel('Save')
            ->modalWidth(Width::Large)
            ->schema([
                $this->name(),
                ItemFields::url('url')->required(),
            ])
            ->action(function (array $data) {
                $this->getOwnerRecord()->attachments()->create($data);
                Notification::make()->success()->title('Link added')->send();
            });
    }

    private function name(): TextInput
    {
        return TextInput::make('name')
            ->required()
            ->trim()
            ->maxLength(255);
    }
}
