<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

/** Manajemen pengguna & peran (khusus admin, lihat UserPolicy). */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'users';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Pengguna';

    protected static ?string $modelLabel = 'pengguna';

    protected static ?string $pluralModelLabel = 'pengguna';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Akun')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label('Nama')
                        ->required()
                        ->maxLength(255),

                    TextInput::make('email')
                        ->label('Email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true),

                    TextInput::make('password')
                        ->label(fn (string $operation): string => $operation === 'create' ? 'Kata sandi' : 'Kata sandi baru')
                        ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Kosongkan jika tidak ingin mengganti.' : null)
                        ->password()
                        ->revealable()
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->rule(Password::defaults())
                        ->confirmed()
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->autocomplete('new-password'),

                    TextInput::make('password_confirmation')
                        ->label('Ulangi kata sandi')
                        ->password()
                        ->revealable()
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(false)
                        ->autocomplete('new-password'),
                ]),

            Section::make('Hak akses')
                ->columnSpanFull()
                ->schema([
                    Radio::make('role')
                        ->label('Peran')
                        ->options(User::ROLE_LABELS)
                        ->descriptions(User::ROLE_DESCRIPTIONS)
                        ->default(User::ROLE_OPERATOR)
                        ->required()
                        ->in(array_keys(User::ROLE_LABELS))
                        ->rules([
                            fn (?User $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                if ($record && $record->is(auth()->user()) && $value !== User::ROLE_ADMIN) {
                                    $fail('Anda tidak bisa menurunkan peran akun sendiri.');
                                }
                            },
                        ]),

                    Toggle::make('is_active')
                        ->label('Akun aktif')
                        ->helperText('Akun nonaktif tidak bisa masuk ke web admin.')
                        ->default(true)
                        ->rules([
                            fn (?User $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                                if ($record && $record->is(auth()->user()) && ! $value) {
                                    $fail('Anda tidak bisa menonaktifkan akun sendiri.');
                                }
                            },
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable()
                    ->description(fn (User $record): string => $record->email),

                TextColumn::make('role')
                    ->label('Peran')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => User::ROLE_LABELS[$state] ?? 'Tanpa akses')
                    ->color(fn (?string $state): string => match ($state) {
                        User::ROLE_ADMIN => 'danger',
                        User::ROLE_OPERATOR => 'primary',
                        User::ROLE_VIEWER => 'gray',
                        default => 'warning',
                    })
                    ->placeholder('Tanpa akses'),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),

                TextColumn::make('last_login_at')
                    ->label('Terakhir masuk')
                    ->since()
                    ->dateTimeTooltip('d M Y H:i')
                    ->placeholder('Belum pernah')
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('role')->label('Peran')->options(User::ROLE_LABELS),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (User $record, DeleteAction $action): void {
                        if (static::isLastActiveAdmin($record)) {
                            \Filament\Notifications\Notification::make()->danger()->title('Admin terakhir tidak bisa dihapus')->send();
                            $action->cancel();
                        }
                    }),
            ]);
    }

    /** Mencegah sistem kehilangan semua admin aktif. */
    public static function isLastActiveAdmin(User $user): bool
    {
        return $user->role === User::ROLE_ADMIN
            && $user->is_active
            && User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->count() <= 1;
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::query()->count();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}