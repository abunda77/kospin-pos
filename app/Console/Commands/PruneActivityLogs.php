<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use Illuminate\Console\Command;

class PruneActivityLogs extends Command
{
    protected $signature = 'activity:prune {--days= : Simpan log N hari terakhir (default: config activity-log.keep_days)}';

    protected $description = 'Hapus log aktivitas yang lebih lama dari masa retensi';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('activity-log.keep_days', 30));

        if ($days < 1) {
            $this->error('Jumlah hari minimal 1.');

            return self::FAILURE;
        }

        $deleted = ActivityLog::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("{$deleted} baris activity_logs lebih lama dari {$days} hari dihapus.");

        return self::SUCCESS;
    }
}
