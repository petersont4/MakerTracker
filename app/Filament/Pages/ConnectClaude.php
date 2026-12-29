<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Support\ClaudeExtension;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/** Connects the Claude app to MakerTracker, for the account that is logged in. */
class ConnectClaude extends Page
{
    protected static ?string $title = 'Claude';

    protected static ?string $slug = 'claude';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?int $navigationSort = 8;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected string $view = 'filament.pages.connect-claude';

    /** Only right after it was made. */
    public ?string $token = null;

    public function isOn(): bool
    {
        return $this->user()->claude_token !== null;
    }

    /** @return array<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download extension')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => response()->streamDownload(
                    fn () => print ClaudeExtension::contents(url('/')),
                    ClaudeExtension::FILE_NAME,
                    ['Content-Type' => 'application/octet-stream'],
                )),
            Action::make('createToken')
                ->label(fn () => $this->isOn() ? 'New token' : 'Create token')
                ->icon(Heroicon::OutlinedKey)
                ->requiresConfirmation(fn () => $this->isOn())
                ->modalDescription(fn () => $this->isOn() ? 'The old token stops working.' : null)
                ->action(fn () => $this->token = $this->user()->createClaudeToken()),
            Action::make('turnOff')
                ->label('Turn off')
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('danger')
                ->outlined()
                ->visible(fn () => $this->isOn())
                ->requiresConfirmation()
                ->modalDescription('Claude can\'t use MakerTracker until you create a new token.')
                ->action(function () {
                    $this->user()->removeClaudeToken();
                    $this->token = null;
                    Notification::make()->success()->title('Claude turned off')->send();
                }),
        ];
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
