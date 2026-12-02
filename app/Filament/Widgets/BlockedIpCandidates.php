<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\BlockedIpResource;
use App\Models\ActivityLog;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Model;

class BlockedIpCandidates extends TableWidget
{
    protected static ?string $heading = 'Kandidat Blokir';

    protected int|string|array $columnSpan = 'full';

    /**
     * Baris kandidat adalah hasil agregasi, jadi kuncinya memakai IP dan
     * pencarian record tidak boleh memakai `find()` pada query ber-group.
     */
    public function getTableRecordKey(Model $record): string
    {
        return (string) $record->ip_address;
    }

    protected function resolveTableRecord(?string $key): ?Model
    {
        if ($key === null) {
            return null;
        }

        return ActivityLog::candidateQuery()->where('ip_address', $key)->first();
    }

    public function table(Table $table): Table
    {
        $hours = (int) config('ip-blocking.candidate_window_hours', 24);
        $minimum = (int) config('ip-blocking.candidate_min_failures', 5);

        return $table
            ->query(ActivityLog::candidateQuery())
            ->description("IP dengan minimal {$minimum} response gagal (4xx/5xx) dalam {$hours} jam terakhir. Kandidat tidak diblokir otomatis.")
            ->columns([
                Tables\Columns\TextColumn::make('ip_address')
                    ->label('Alamat IP')
                    ->fontFamily('mono'),

                Tables\Columns\TextColumn::make('failures')
                    ->label('Kegagalan')
                    ->badge()
                    ->color('warning')
                    ->formatStateUsing(fn (int $state): string => $state.'x'),

                Tables\Columns\TextColumn::make('last_seen')
                    ->label('Terakhir terlihat')
                    ->since(),
            ])
            ->actions([
                BlockedIpResource::blockAction(),
            ])
            ->paginated(false)
            ->emptyStateHeading('Belum ada IP mencurigakan')
            ->emptyStateDescription("Tidak ada IP dengan {$minimum}+ response gagal dalam {$hours} jam terakhir.");
    }
}
