<?php

namespace App\Filament\Resources\BlockedIpResource\Pages;

use App\Filament\Resources\BlockedIpResource;
use App\Filament\Widgets\BlockedIpCandidates;
use App\Filament\Widgets\WhitelistIpTable;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListBlockedIps extends ListRecords
{
    protected static string $resource = BlockedIpResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Blokir IP baru'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            BlockedIpCandidates::class,
            WhitelistIpTable::class,
        ];
    }

    public function getTitle(): string
    {
        return 'Blocked IPs';
    }

    public function getSubheading(): ?string
    {
        return 'Daftar IP yang ditolak middleware, plus kandidat dari data Activity. Tidak ada pemblokiran otomatis.';
    }
}
