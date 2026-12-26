<?php

namespace App\Filament\Resources\Customers\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;

/** Used on the customer page, and in the window that adds a customer from a project. */
class CustomerForm
{
    /** @return list<Component> */
    public static function fields(): array
    {
        return [
            TextInput::make('name')
                ->required()
                ->trim()
                ->maxLength(255)
                ->columnSpanFull(),
            TextInput::make('email')
                ->email()
                ->trim()
                ->maxLength(255),
            TextInput::make('phone')
                ->tel()
                // Any way of writing it is fine, such as with an extension.
                ->telRegex('/.*/')
                ->trim()
                ->maxLength(50),
            Textarea::make('address')
                ->autosize()
                ->maxLength(1000)
                ->columnSpanFull(),
            Textarea::make('notes')
                ->autosize()
                ->maxLength(5000)
                ->columnSpanFull(),
        ];
    }
}
