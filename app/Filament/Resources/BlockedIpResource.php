<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BlockedIpResource\Pages;
use App\Models\ActivityLog;
use App\Models\BlockedIp;
use BezhanSalleh\FilamentShield\Contracts\HasShieldPermissions;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BlockedIpResource extends Resource implements HasShieldPermissions
{
    protected static ?string $model = BlockedIp::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?string $navigationLabel = 'Blocked IPs';

    protected static ?string $modelLabel = 'Blocked IP';

    protected static ?string $pluralModelLabel = 'Blocked IPs';

    protected static ?string $recordTitleAttribute = 'ip_address';

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): ?string
    {
        return 'Keamanan';
    }

    public static function getPermissionPrefixes(): array
    {
        return [
            'view',
            'view_any',
            'create',
            'update',
            'delete',
            'delete_any',
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $active = static::getModel()::query()->active()->count();

        return $active > 0 ? (string) $active : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('ip_address')
                ->label('Alamat IP')
                ->placeholder('contoh: 203.0.113.9')
                ->required()
                ->maxLength(45)
                ->rule('ip')
                ->unique(ignoreRecord: true)
                ->rules([
                    fn (): Closure => function (string $attribute, $value, Closure $fail) {
                        if (trim((string) $value) === (string) request()->ip()) {
                            $fail('Anda tidak dapat memblokir alamat IP yang sedang Anda gunakan.');
                        }
                    },
                ])
                ->helperText('IPv4 atau IPv6. IP yang sedang Anda pakai tidak dapat diblokir.'),

            Forms\Components\Textarea::make('reason')
                ->label('Alasan')
                ->rows(3)
                ->maxLength(255)
                ->placeholder('contoh: brute force login 120x dalam 10 menit')
                ->helperText('Tulis alasan yang bisa dibaca orang lain saat meninjau daftar ini.')
                ->columnSpanFull(),

            Forms\Components\Toggle::make('permanent')
                ->label('Blokir permanen')
                ->default(fn (?BlockedIp $record): bool => $record?->blocked_until === null)
                ->dehydrated(false)
                ->live(),

            Forms\Components\DateTimePicker::make('blocked_until')
                ->label('Berakhir pada')
                ->seconds(false)
                ->after('now')
                ->visible(fn (Forms\Get $get): bool => ! $get('permanent'))
                ->required(fn (Forms\Get $get): bool => ! $get('permanent')),

            Forms\Components\Toggle::make('is_active')
                ->label('Aktif')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('ip_address')
                    ->label('Alamat IP')
                    ->searchable()
                    ->sortable()
                    ->fontFamily('mono')
                    ->copyable(),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->getStateUsing(fn (BlockedIp $record): string => $record->statusLabel())
                    ->color(fn (BlockedIp $record): string => $record->statusColor()),

                Tables\Columns\TextColumn::make('reason')
                    ->label('Alasan')
                    ->limit(40)
                    ->placeholder('—')
                    ->searchable(),

                Tables\Columns\TextColumn::make('blocked_by_name')
                    ->label('Diblokir oleh')
                    ->getStateUsing(fn (BlockedIp $record): string => $record->blocked_by_name
                        ?? $record->blocker?->name
                        ?? 'System')
                    ->description(fn (BlockedIp $record): string => $record->created_at?->format('d M Y H:i') ?? '—'),

                Tables\Columns\TextColumn::make('blocked_until')
                    ->label('Berakhir')
                    ->dateTime('d M Y H:i')
                    ->placeholder('Permanen')
                    ->sortable(),

                Tables\Columns\TextColumn::make('hits')
                    ->label('Ditolak')
                    ->badge()
                    ->color(fn (BlockedIp $record): string => $record->hits > 0 ? 'danger' : 'gray')
                    ->formatStateUsing(fn (int $state): string => $state.'x')
                    ->sortable(),

                Tables\Columns\TextColumn::make('last_hit_at')
                    ->label('Terakhir ditolak')
                    ->since()
                    ->placeholder('—')
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('state')
                    ->label('Status')
                    ->options([
                        'active' => 'Aktif',
                        'expired' => 'Kedaluwarsa',
                        'inactive' => 'Nonaktif',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->filterState($data['value'] ?? null)),

                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Saklar aktif'),

                Tables\Filters\Filter::make('created_at')
                    ->label('Rentang dibuat')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('Dari'),
                        Forms\Components\DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->actions([
                static::blockAction(),

                Tables\Actions\Action::make('toggleActive')
                    ->label(fn (BlockedIp $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                    ->icon(fn (BlockedIp $record): string => $record->is_active ? 'heroicon-o-pause' : 'heroicon-o-play')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription(fn (BlockedIp $record): string => $record->is_active
                        ? 'Blokir dinonaktifkan tanpa menghapus riwayatnya.'
                        : 'Blokir akan ditegakkan kembali.')
                    ->action(function (BlockedIp $record): void {
                        $record->update(['is_active' => ! $record->is_active]);

                        Notification::make()
                            ->title($record->is_active ? 'Blokir IP diaktifkan kembali.' : 'Blokir IP dinonaktifkan.')
                            ->success()
                            ->send();
                    }),

                Tables\Actions\EditAction::make()->label('Ubah'),

                Tables\Actions\DeleteAction::make()->label('Hapus'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('Belum ada IP yang diblokir')
            ->emptyStateDescription('Blokir IP dari halaman Activity atau tombol "Blokir IP baru" di atas.');
    }

    /**
     * Aksi blokir yang dipakai bersama oleh tabel Blocked IPs dan halaman Activity.
     */
    public static function blockAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('blockIp')
            ->label('Blokir IP')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->modalHeading(fn (ActivityLog|BlockedIp $record): string => 'Blokir IP '.$record->ip_address)
            ->modalSubmitActionLabel('Blokir')
            ->form([
                Forms\Components\Textarea::make('reason')
                    ->label('Alasan')
                    ->rows(3)
                    ->maxLength(255)
                    ->default('Terlalu banyak permintaan gagal pada menu Activity.')
                    ->required(),

                Forms\Components\Toggle::make('permanent')
                    ->label('Blokir permanen')
                    ->default(true)
                    ->live(),

                Forms\Components\DateTimePicker::make('blocked_until')
                    ->label('Berakhir pada')
                    ->seconds(false)
                    ->after('now')
                    ->visible(fn (Forms\Get $get): bool => ! $get('permanent'))
                    ->required(fn (Forms\Get $get): bool => ! $get('permanent')),
            ])
            ->action(fn (ActivityLog|BlockedIp $record, array $data) => static::createBlock($record->ip_address, $data));
    }

    /**
     * @param  array{reason?: string, permanent?: bool, blocked_until?: mixed}  $data
     */
    protected static function createBlock(string $ip, array $data): void
    {
        $ip = trim($ip);

        if ($ip === (string) request()->ip()) {
            Notification::make()
                ->title('Tidak dapat memblokir alamat IP yang sedang Anda gunakan.')
                ->danger()
                ->send();

            return;
        }

        if (BlockedIp::query()->where('ip_address', $ip)->exists()) {
            Notification::make()
                ->title('Alamat IP sudah ada di daftar blokir.')
                ->warning()
                ->send();

            return;
        }

        BlockedIp::create([
            'ip_address' => $ip,
            'reason' => $data['reason'] ?? null,
            'blocked_until' => ($data['permanent'] ?? true) ? null : ($data['blocked_until'] ?? null),
            'blocked_by' => auth()->id(),
            'blocked_by_name' => auth()->user()?->name,
            'is_active' => true,
        ]);

        Notification::make()
            ->title('Alamat IP '.$ip.' diblokir.')
            ->success()
            ->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBlockedIps::route('/'),
            'create' => Pages\CreateBlockedIp::route('/create'),
            'edit' => Pages\EditBlockedIp::route('/{record}/edit'),
        ];
    }
}
