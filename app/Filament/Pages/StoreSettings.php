<?php

namespace App\Filament\Pages;

use App\Support\Settings;
use BackedEnum;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class StoreSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $title = 'Store Settings';

    protected string $view = 'filament.pages.store-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Auth::user()?->hasRole('owner') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(Settings::many(array_keys(Settings::DEFAULTS)));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Store')->schema([
                    TextInput::make('store_name')->required()->maxLength(255),
                    Textarea::make('store_address')->rows(2),
                    TextInput::make('store_phone')->tel(),
                    TextInput::make('store_tax_id')->label('Tax ID (NPWP)'),
                ]),
                Section::make('Receipt')->schema([
                    TextInput::make('receipt_footer')->maxLength(255),
                ]),
                Section::make('Tax')->schema([
                    Radio::make('tax_mode')
                        ->options([
                            'none' => 'No tax',
                            'inclusive' => 'Prices include tax',
                            'exclusive' => 'Add tax at checkout',
                        ])
                        ->required()
                        ->live()
                        ->helperText(fn ($get) => match ($get('tax_mode')) {
                            'inclusive' => 'Rp 11.100 shelf price → customer pays Rp 11.100, of which PPN Rp 1.100',
                            'exclusive' => 'Rp 10.000 shelf price → customer pays Rp 11.100',
                            default => null,
                        }),
                    TextInput::make('tax_rate')
                        ->numeric()->minValue(0)->maxValue(100)->suffix('%')
                        ->required(fn ($get) => $get('tax_mode') !== 'none')
                        ->visible(fn ($get) => $get('tax_mode') !== 'none'),
                ]),
                Section::make('Discounts')->schema([
                    TextInput::make('cashier_discount_cap_percent')
                        ->label('Cashier discount cap')
                        ->numeric()->minValue(0)->maxValue(100)->suffix('%')
                        ->required()
                        ->helperText('Highest discount a cashier can give; managers and owners have no cap'),
                ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        foreach (array_keys(Settings::DEFAULTS) as $key) {
            // Hidden fields (tax_rate when tax_mode = none) keep their stored value.
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $numeric = in_array($key, ['tax_rate', 'cashier_discount_cap_percent'], true);
            Settings::set($key, $numeric ? (float) $data[$key] : $data[$key]);
        }

        Notification::make()->title('Settings saved')->success()->send();
    }
}
