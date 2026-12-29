<?php

namespace App\Console\Commands;

use App\Services\SystemSettingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PurgeAuditLogs extends Command
{
    protected $signature = 'audit:purge {--days= : Override retensi hari} {--force : Benar-benar hapus data}';

    protected $description = 'Purge audit log yang lebih tua dari masa retensi (dry-run secara default).';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: SystemSettingService::get('audit_retention_days', 365));
        if ($days < 30) {
            $this->error('Retensi minimal 30 hari. Operasi dibatalkan.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $query = DB::table('audit_logs')->where('created_at', '<', $cutoff);
        $count = (clone $query)->count();

        if (! $this->option('force')) {
            $this->info("Dry-run: {$count} catatan audit lebih tua dari {$days} hari akan dihapus.");

            return self::SUCCESS;
        }

        $query->delete();

        DB::table('audit_logs')->insert([
            'user_id' => null,
            'event' => 'audit_logs.purged',
            'ip_address' => null,
            'metadata' => json_encode(['days' => $days, 'deleted' => $count, 'cutoff' => $cutoff->toDateTimeString()]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->info("{$count} catatan audit dihapus.");

        return self::SUCCESS;
    }
}
