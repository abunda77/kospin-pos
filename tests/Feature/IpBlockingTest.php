<?php

namespace Tests\Feature;

use App\Filament\Pages\ActivityLogs;
use App\Filament\Resources\BlockedIpResource\Pages\CreateBlockedIp;
use App\Filament\Resources\BlockedIpResource\Pages\ListBlockedIps;
use App\Filament\Widgets\BlockedIpCandidates;
use App\Filament\Widgets\WhitelistIpTable;
use App\Models\ActivityLog;
use App\Models\BlockedIp;
use App\Models\IpWhitelist;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class IpBlockingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_request_dari_ip_terblokir_ditolak_dan_mencatat_hits(): void
    {
        $blocked = $this->blockedIp('203.0.113.9');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/')->assertForbidden();

        $this->assertSame(1, $blocked->fresh()->hits);
        $this->assertNotNull($blocked->fresh()->last_hit_at);
    }

    public function test_penolakan_tercatat_di_activity_logs(): void
    {
        $this->blockedIp('203.0.113.9');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/')->assertForbidden();

        $this->assertTrue(
            ActivityLog::query()
                ->where('ip_address', '203.0.113.9')
                ->where('status_code', 403)
                ->exists()
        );
    }

    public function test_request_biasa_tercatat_di_activity_logs(): void
    {
        $this->get('/')->assertOk();

        $this->assertTrue(
            ActivityLog::query()
                ->where('ip_address', '127.0.0.1')
                ->where('method', 'GET')
                ->exists()
        );
    }

    public function test_ip_whitelist_dan_loopback_tidak_pernah_diblokir(): void
    {
        $blocked = $this->blockedIp('127.0.0.1');

        $this->get('/')->assertOk();

        $this->assertSame(0, $blocked->fresh()->hits);
    }

    public function test_entri_nonaktif_dan_kedaluwarsa_diabaikan(): void
    {
        $this->blockedIp('203.0.113.11', ['is_active' => false]);
        $this->blockedIp('203.0.113.12', ['blocked_until' => now()->subMinute()]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])->get('/')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.12'])->get('/')->assertOk();
    }

    public function test_blokir_diabaikan_saat_konfigurasi_mati(): void
    {
        config(['ip-blocking.enabled' => false]);

        $this->blockedIp('203.0.113.13');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.13'])->get('/')->assertOk();
    }

    public function test_kandidat_diambil_dari_kegagalan_activity(): void
    {
        $this->failureLogs('198.51.100.20', 5);

        Livewire::actingAs($this->superAdmin())
            ->test(BlockedIpCandidates::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords(ActivityLog::candidateQuery()->get())
            ->assertSee('198.51.100.20');
    }

    public function test_kandidat_mengabaikan_ip_di_bawah_ambang_dan_yang_sudah_diblokir(): void
    {
        $this->failureLogs('198.51.100.21', 2);            // di bawah ambang
        $this->failureLogs('198.51.100.22', 5);            // sudah diblokir
        $this->blockedIp('198.51.100.22');

        $candidates = ActivityLog::candidateQuery()->get();

        $this->assertTrue($candidates->isEmpty());
    }

    public function test_aksi_blokir_dari_kandidat_membuat_entri_baru(): void
    {
        $this->failureLogs('198.51.100.30', 5);

        $candidate = ActivityLog::candidateQuery()->first();

        Livewire::actingAs($this->superAdmin())
            ->test(BlockedIpCandidates::class)
            ->callTableAction('blockIp', $candidate, ['reason' => 'Dari panel kandidat'])
            ->assertNotified();

        $this->assertDatabaseHas('blocked_ips', [
            'ip_address' => '198.51.100.30',
            'reason' => 'Dari panel kandidat',
        ]);
    }

    public function test_aksi_blokir_dari_baris_activity_membuat_entri_baru(): void
    {
        $this->failureLogs('198.51.100.40', 1);

        $log = ActivityLog::query()->where('ip_address', '198.51.100.40')->firstOrFail();

        Livewire::actingAs($this->superAdmin())
            ->test(ActivityLogs::class)
            ->callTableAction('blockIp', $log, ['reason' => 'Dari baris Activity', 'permanent' => true])
            ->assertNotified();

        $this->assertDatabaseHas('blocked_ips', [
            'ip_address' => '198.51.100.40',
            'reason' => 'Dari baris Activity',
        ]);
    }

    public function test_ip_dari_whitelist_panel_tidak_diblokir(): void
    {
        $blocked = $this->blockedIp('203.0.113.60');
        IpWhitelist::create(['ip_address' => '203.0.113.60']);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.60'])->get('/')->assertOk();

        $this->assertSame(0, $blocked->fresh()->hits);
    }

    public function test_ip_whitelist_dikecualikan_dari_kandidat(): void
    {
        $this->failureLogs('198.51.100.60', 5);
        IpWhitelist::create(['ip_address' => '198.51.100.60']);

        $this->assertTrue(ActivityLog::candidateQuery()->get()->isEmpty());
    }

    public function test_tambah_whitelist_dari_panel(): void
    {
        Livewire::actingAs($this->superAdmin())
            ->test(WhitelistIpTable::class)
            ->callTableAction('addWhitelistIp', data: [
                'ip_address' => '203.0.113.70',
                'note' => 'Kantor pusat',
            ])
            ->assertNotified();

        $this->assertDatabaseHas('ip_whitelists', [
            'ip_address' => '203.0.113.70',
            'note' => 'Kantor pusat',
        ]);
    }

    public function test_clear_activity_menghapus_semua_log(): void
    {
        $this->failureLogs('198.51.100.70', 3);

        Livewire::actingAs($this->superAdmin())
            ->test(ActivityLogs::class)
            ->callTableAction('clearActivity', data: ['scope' => 'all'])
            ->assertNotified();

        $this->assertSame(0, ActivityLog::count());
    }

    public function test_clear_activity_dengan_scope_hari_hanya_menghapus_log_lama(): void
    {
        $this->failureLogs('198.51.100.71', 2);
        ActivityLog::query()->update(['created_at' => now()->subDays(40)]);
        $this->failureLogs('198.51.100.72', 1);

        Livewire::actingAs($this->superAdmin())
            ->test(ActivityLogs::class)
            ->callTableAction('clearActivity', data: ['scope' => '30'])
            ->assertNotified();

        $this->assertSame(1, ActivityLog::count());
        $this->assertSame('198.51.100.72', ActivityLog::query()->first()->ip_address);
    }

    public function test_halaman_activity_dapat_dirender_untuk_super_admin(): void
    {
        $this->failureLogs('198.51.100.23', 1);

        Livewire::actingAs($this->superAdmin())
            ->test(ActivityLogs::class)
            ->assertSuccessful()
            ->assertSee('Activity');
    }

    public function test_halaman_blocked_ips_dapat_dirender_untuk_super_admin(): void
    {
        $this->blockedIp('203.0.113.14', ['reason' => 'Brute force login']);

        Livewire::actingAs($this->superAdmin())
            ->test(ListBlockedIps::class)
            ->assertSuccessful()
            ->assertSee('203.0.113.14')
            ->assertSee('Brute force login');
    }

    public function test_pengguna_tanpa_izin_tidak_dapat_mengakses_halaman_activity(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertFalse(ActivityLogs::canAccess());
    }

    public function test_form_membuat_blokir_permanen_baru(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin)
            ->test(CreateBlockedIp::class)
            ->fillForm([
                'ip_address' => '203.0.113.50',
                'reason' => 'Uji form create',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $blocked = BlockedIp::query()->where('ip_address', '203.0.113.50')->first();

        $this->assertNotNull($blocked);
        $this->assertNull($blocked->blocked_until);
        $this->assertSame($admin->id, $blocked->blocked_by);
        $this->assertTrue($blocked->isCurrentlyBlocking());
    }

    public function test_form_menolak_memblokir_ip_yang_sedang_dipakai(): void
    {
        Livewire::actingAs($this->superAdmin())
            ->test(CreateBlockedIp::class)
            ->fillForm(['ip_address' => '127.0.0.1'])
            ->call('create')
            ->assertHasFormErrors(['ip_address']);

        $this->assertSame(0, BlockedIp::count());
    }

    private function superAdmin(): User
    {
        $permissions = [
            'page_ActivityLogs',
            'view_any_blocked::ip',
            'view_blocked::ip',
            'create_blocked::ip',
            'update_blocked::ip',
            'delete_blocked::ip',
            'delete_any_blocked::ip',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function blockedIp(string $ip, array $overrides = []): BlockedIp
    {
        return BlockedIp::create(array_merge([
            'ip_address' => $ip,
            'reason' => 'Percobaan login berulang',
            'blocked_by_name' => 'Admin Uji',
            'is_active' => true,
        ], $overrides));
    }

    private function failureLogs(string $ip, int $total, int $statusCode = 404): void
    {
        for ($i = 0; $i < $total; $i++) {
            ActivityLog::create([
                'user_name' => 'Guest',
                'method' => 'GET',
                'url' => 'http://localhost/catalog',
                'route_name' => 'catalog',
                'status_code' => $statusCode,
                'ip_address' => $ip,
                'created_at' => now(),
            ]);
        }
    }
}
