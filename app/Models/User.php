<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/** Someone who can log in. Every account can do everything. */
#[Fillable(['name', 'username', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token', 'claude_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Letters, numbers, dots, dashes and underscores. Without an @ it can't be mistaken for an email address. */
    public const USERNAME_PATTERN = '/^[A-Za-z0-9._-]+$/';

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /** Stored in lowercase, so logging in works the same however it is typed. */
    protected function username(): Attribute
    {
        return Attribute::set(fn (string $value) => Str::lower($value));
    }

    /** Nobody needs an email address. A blank one is stored as null, because each address can only be used once. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value) => filled($value) ? Str::lower($value) : null);
    }

    /** Filament asks this on every request, so turning off an account locks it out at once. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    /** Makes a new token for Claude. The old one stops working. It can't be shown again, because only a hash is kept. */
    public function createClaudeToken(): string
    {
        $token = Str::random(48);
        $this->forceFill(['claude_token' => hash('sha256', $token)])->save();

        return $token;
    }

    public function removeClaudeToken(): void
    {
        $this->forceFill(['claude_token' => null])->save();
    }
}
