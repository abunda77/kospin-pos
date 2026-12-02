<?php

namespace App\Filament\Pages;

use App\Filament\Resources\BlockedIpResource;
use App\Models\ActivityLog;
use App\Models\BlockedIp;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ActivityLogs extends Page implements HasTable
{
    use HasPageShield;
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Activity';

    protected static ?string $title = 'Activity';

    protected static ?string $slug = 'activity';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.activity-logs';

    public static function getNavigationGroup(): ?string
    {
        return 'Keamanan';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Audit trail setiap request: method, status, IP, dan user agent. Dari sini IP bisa langsung diblokir.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(ActivityLog::query())
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s')
                    ->sortable(),

                Tables\Columns\TextColumn::make('ip_address')
                    ->label('Alamat IP')
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->description(fn (ActivityLog $record): ?string => $record->user_name ?? 'Guest'),

                Tables\Columns\TextColumn::make('method')
                    ->label('Method')
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('url')
                    ->label('URL')
                    ->limit(60)
                    ->tooltip(fn (ActivityLog $record): string => $record->url)
                    ->searchable(),

                Tables\Columns\TextColumn::make('status_code')
                    ->label('Status')
                    ->badge()
                    ->color(fn (ActivityLog $record): string => ActivityLog::statusColor($record->status_code))
                    ->sortable(),

                Tables\Columns\TextColumn::make('duration_ms')
                    ->label('Durasi')
                    ->suffix(' ms')
                    ->placeholder('—')
                    ->sortable(),

                Tables\Columns\TextColumn::make('route_name')
                    ->label('Route')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('user_agent')
                    ->label('User agent')
                    ->limit(60)
                    ->tooltip(fn (ActivityLog $record): ?string => $record->user_agent)
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('referer')
                    ->label('Referer')
                    ->limit(60)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('error')
                    ->label('Error')
                    ->limit(60)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\Filter::make('ip_address')
                    ->label('Alamat IP')
                    ->form([
                        Forms\Components\TextInput::make('ip')
                            ->label('IP mengandung')
                            ->placeholder('203.0.113'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['ip'] ?? null, fn (Builder $q, $ip) => $q->where('ip_address', 'like', '%'.$ip.'%'))),

                Tables\Filters\SelectFilter::make('method')
                    ->label('Method')
                    ->options(fn (): array => ActivityLog::query()
                        ->distinct()
                        ->pluck('method', 'method')
                        ->all()),

                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'success' => '2xx Sukses',
                        'redirect' => '3xx Redirect',
                        'client_error' => '4xx Client error',
                        'server_error' => '5xx Server error',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query->filterStatus($data['value'] ?? null)),

                Tables\Filters\Filter::make('created_at')
                    ->label('Rentang waktu')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('Dari'),
                        Forms\Components\DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->actions([
                BlockedIpResource::blockAction(),
            ])
            ->headerActions([
                Tables\Actions\Action::make('clearActivity')
                    ->label('Clear Activity')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->modalHeading('Bersihkan history log')
                    ->modalDescription('Log yang dihapus tidak dapat dikembalikan.')
                    ->modalSubmitActionLabel('Hapus log')
                    ->form([
                        Forms\Components\Select::make('scope')
                            ->label('Yang dihapus')
                            ->options([
                                '30' => 'Log lebih lama dari 30 hari',
                                '7' => 'Log lebih lama dari 7 hari',
                                'all' => 'Semua log',
                            ])
                            ->default('30')
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $query = ActivityLog::query();

                        if ($data['scope'] !== 'all') {
                            $query->where('created_at', '<', now()->subDays((int) $data['scope']));
                        }

                        $deleted = $query->delete();

                        Notification::make()
                            ->title($deleted.' baris log dihapus.')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([])
            ->recordUrl(null)
            ->emptyStateHeading('Belum ada aktivitas tercatat')
            ->emptyStateDescription('Log akan terisi setelah ada request masuk ke aplikasi (bukan halaman admin).');
    }

    /**
     * Ringkasan singkat di atas tabel.
     *
     * @return array<int, array{label: string, value: int}>
     */
    public function summary(): array
    {
        $since = now()->subHours(24);

        return [
            ['label' => 'Request 24 jam', 'value' => ActivityLog::query()->where('created_at', '>=', $since)->count()],
            ['label' => 'Gagal 24 jam', 'value' => ActivityLog::query()->where('created_at', '>=', $since)->where('status_code', '>=', 400)->count()],
            ['label' => 'IP diblokir aktif', 'value' => BlockedIp::query()->active()->count()],
        ];
    }
}
