<?php

namespace App\Filament\Widgets;

use App\Models\IpWhitelist;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class WhitelistIpTable extends TableWidget
{
    protected static ?string $heading = 'Whitelist IP';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(IpWhitelist::query()->latest())
            ->description('IP di daftar ini selalu diloloskan middleware, walau ada di daftar blokir. Loopback (127.0.0.1, ::1) sudah otomatis dikecualikan dari config.')
            ->columns([
                Tables\Columns\TextColumn::make('ip_address')
                    ->label('Alamat IP')
                    ->fontFamily('mono')
                    ->copyable(),

                Tables\Columns\TextColumn::make('note')
                    ->label('Catatan')
                    ->placeholder('—')
                    ->limit(60),

                Tables\Columns\TextColumn::make('created_by_name')
                    ->label('Ditambahkan oleh')
                    ->placeholder('System')
                    ->description(fn (IpWhitelist $record): ?string => $record->created_at?->format('d M Y H:i')),
            ])
            ->headerActions([
                Tables\Actions\Action::make('addWhitelistIp')
                    ->label('Tambah IP')
                    ->icon('heroicon-o-plus')
                    ->color('success')
                    ->modalHeading('Tambah IP ke whitelist')
                    ->modalSubmitActionLabel('Tambahkan')
                    ->form([
                        Forms\Components\TextInput::make('ip_address')
                            ->label('Alamat IP')
                            ->placeholder('contoh: 203.0.113.9')
                            ->required()
                            ->maxLength(45)
                            ->rule('ip')
                            ->unique(table: 'ip_whitelists', column: 'ip_address')
                            ->helperText('IP kantor, VPN, atau monitoring yang tidak boleh ikut terblokir.'),

                        Forms\Components\Textarea::make('note')
                            ->label('Catatan')
                            ->rows(2)
                            ->maxLength(255)
                            ->placeholder('contoh: IP kantor pusat (NAT bersama)'),
                    ])
                    ->action(function (array $data): void {
                        IpWhitelist::create([
                            'ip_address' => trim($data['ip_address']),
                            'note' => $data['note'] ?: null,
                            'created_by' => auth()->id(),
                            'created_by_name' => auth()->user()?->name,
                        ]);

                        Notification::make()
                            ->title('Alamat IP '.$data['ip_address'].' masuk whitelist.')
                            ->success()
                            ->send();
                    }),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make()
                    ->label('Hapus')
                    ->modalDescription('IP ini akan kembali tunduk pada daftar blokir.'),
            ])
            ->paginated(false)
            ->emptyStateHeading('Belum ada IP yang di-whitelist')
            ->emptyStateDescription('Tambahkan IP kantor/VPN agar tidak pernah ikut terblokir.');
    }
}
