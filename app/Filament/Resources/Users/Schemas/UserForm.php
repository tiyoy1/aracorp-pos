<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),

                TextInput::make('email')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),

                Select::make('role')
                    ->options([
                        'owner' => 'Owner',
                        'manager' => 'Manager',
                        'cashier' => 'Cashier',
                    ])
                    ->default('cashier')
                    ->required()
                    ->helperText('Owner: everything, including staff and settings. Manager: products, stock, purchase orders, reports. Cashier: the cashier screen only.'),

                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->minLength(8)
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave blank to keep the current password' : null),

                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true)
                    ->helperText("Inactive staff can't sign in"),
            ]);
    }
}
