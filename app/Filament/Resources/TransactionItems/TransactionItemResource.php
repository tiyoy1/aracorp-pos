<?php

namespace App\Filament\Resources\TransactionItems;

use App\Filament\Resources\TransactionItems\Pages\CreateTransactionItem;
use App\Filament\Resources\TransactionItems\Pages\EditTransactionItem;
use App\Filament\Resources\TransactionItems\Pages\ListTransactionItems;
use App\Filament\Resources\TransactionItems\Pages\ViewTransactionItem;
use App\Filament\Resources\TransactionItems\Schemas\TransactionItemForm;
use App\Filament\Resources\TransactionItems\Schemas\TransactionItemInfolist;
use App\Filament\Resources\TransactionItems\Tables\TransactionItemsTable;
use App\Models\TransactionItem;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class TransactionItemResource extends Resource
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 1;

    protected static ?string $model = TransactionItem::class;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user?->hasAnyRole(['owner', 'manager']) ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return TransactionItemForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return TransactionItemInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TransactionItemsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTransactionItems::route('/'),
            'create' => CreateTransactionItem::route('/create'),
            'view' => ViewTransactionItem::route('/{record}'),
            'edit' => EditTransactionItem::route('/{record}/edit'),
        ];
    }
}
