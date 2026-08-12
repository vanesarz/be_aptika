<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Http\Controllers\Monitoring\MonitoringApplicationController;

class SyncMonitoring extends Command
{
    protected $signature = 'monitoring:sync';

    protected $description = 'Sinkronisasi status monitoring dengan Uptime Kuma';

    public function handle()
    {
        $this->info('Memulai sinkronisasi monitoring...');

        try {
            $controller = app(MonitoringApplicationController::class);

            $response = $controller->sync();

            $this->info('Sinkronisasi berhasil.');

            return Command::SUCCESS;

        } catch (\Throwable $e) {

            $this->error(
                'Sinkronisasi gagal: ' . $e->getMessage()
            );

            return Command::FAILURE;
        }
    }
}