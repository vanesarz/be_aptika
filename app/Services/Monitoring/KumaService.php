<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class KumaService
{
    protected string $adapterUrl;

    public function __construct()
    {
        $this->adapterUrl = rtrim(
            config(
                'services.kuma_adapter.url',
                'http://127.0.0.1:8001'
            ),
            '/'
        );
    }

    public function createMonitor(
        string $name,
        string $url,
        int $timeout = 10
    ): array {
        $response = Http::timeout($timeout + 5)
            ->post($this->adapterUrl . '/monitors', [
                'name' => $name,
                'url' => $url,
            ]);

        if (!$response->successful()) {
            throw new RuntimeException(
                'Gagal membuat monitor Uptime Kuma: ' . $response->body()
            );
        }

        return $response->json();
    }

    public function getMonitorStatus(int $monitorId): array
    {
        $response = Http::timeout(10)
            ->get(
                $this->adapterUrl .
                '/monitors/' .
                $monitorId .
                '/status'
            );

        if (!$response->successful()) {
            throw new RuntimeException(
                'Gagal mengambil status monitor Uptime Kuma: ' .
                $response->body()
            );
        }

        return $response->json();
    }

    public function deleteMonitor(int $monitorId): array
    {
        $response = Http::timeout(15)
            ->delete(
                $this->adapterUrl .
                '/monitors/' .
                $monitorId
            );

        if (!$response->successful()) {
            throw new RuntimeException(
                'Gagal menghapus monitor Uptime Kuma: ' .
                $response->body()
            );
        }

        return $response->json();
    }
}