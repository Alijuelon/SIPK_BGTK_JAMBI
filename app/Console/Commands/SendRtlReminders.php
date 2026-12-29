<?php

namespace App\Console\Commands;

use App\Services\RtlService;
use Illuminate\Console\Command;

class SendRtlReminders extends Command
{
    protected $signature = 'rtl:send-reminders';

    protected $description = 'Kirim pengingat RTL dalam aplikasi (H-7, H-1, dan terlambat) secara idempoten.';

    public function handle(RtlService $rtl): int
    {
        $created = $rtl->backfillAll();
        $counts = $rtl->sendReminders();
        $this->info(sprintf(
            'Laporan RTL dimaterialisasi: %d. Pengingat terkirim: H-7=%d, H-1=%d, terlambat=%d.',
            $created,
            $counts['h7'],
            $counts['h1'],
            $counts['overdue'],
        ));

        return self::SUCCESS;
    }
}
