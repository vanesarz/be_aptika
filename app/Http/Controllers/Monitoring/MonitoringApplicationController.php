<?php

namespace App\Http\Controllers\Monitoring;
use App\Models\MonitoringApplication;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use App\Services\Monitoring\KumaService;
class MonitoringApplicationController extends Controller
{
    public function index(): JsonResponse
    {
        $applications = MonitoringApplication::latest()->get();

        return response()->json([
            'success' => true,
            'message' => 'Monitoring applications retrieved successfully',
            'data' => $applications,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $application = MonitoringApplication::find($id);

        if (!$application) {
            return response()->json([
                'success' => false,
                'message' => 'Monitoring application not found',
                'errors' => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Monitoring application retrieved successfully',
            'data' => $application,
        ]);
    }

    public function store(Request $request,KumaService $kumaService): JsonResponse {
    $validated = $request->validate([
        'name' => ['required', 'string', 'max:255'],
        'url' => ['required', 'url'],
        'opd_id' => ['nullable', 'integer'],
        'monitoring_method' => ['nullable', 'string', 'max:50'],
        'retry_count' => ['nullable', 'integer', 'min:0', 'max:10'],
        'timeout' => ['nullable', 'integer', 'min:1', 'max:120'],
        'keyword' => ['nullable', 'string', 'max:255'],
        'is_active' => ['nullable', 'boolean'],
    ]);

    // Buat monitor di Uptime Kuma terlebih dahulu
    $monitor = $kumaService->createMonitor(
        $validated['name'],
        $validated['url'],
        $validated['timeout'] ?? 10
    );

    // Ambil monitor ID dari adapter
    $kumaMonitorId = $monitor['monitorID']
        ?? $monitor['monitorId']
        ?? $monitor['id']
        ?? null;

    if (!$kumaMonitorId) {
        return response()->json([
            'success' => false,
            'message' => 'Monitor berhasil dibuat tetapi monitor ID tidak ditemukan.',
            'errors' => $monitor,
        ], 502);
    }

    $validated['kuma_monitor_id'] = $kumaMonitorId;
    $validated['status'] = 'ONLINE';

    $application = MonitoringApplication::create($validated);

    return response()->json([
        'success' => true,
        'message' => 'Monitoring application created successfully',
        'data' => $application,
    ], 201);
}

    public function update(Request $request, int $id): JsonResponse
    {
        $application = MonitoringApplication::find($id);

        if (!$application) {
            return response()->json([
                'success' => false,
                'message' => 'Monitoring application not found',
                'errors' => null,
            ], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'url' => ['sometimes', 'url'],
            'opd_id' => ['nullable', 'integer'],
            'monitoring_method' => ['sometimes', 'string', 'max:50'],
            'retry_count' => ['sometimes', 'integer', 'min:0', 'max:10'],
            'timeout' => ['sometimes', 'integer', 'min:1', 'max:120'],
            'keyword' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'string', 'max:30'],
        ]);

        $application->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Monitoring application updated successfully',
            'data' => $application->fresh(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $application = MonitoringApplication::find($id);

        if (!$application) {
            return response()->json([
                'success' => false,
                'message' => 'Monitoring application not found',
                'errors' => null,
            ], 404);
        }

        $application->delete();

        return response()->json([
            'success' => true,
            'message' => 'Monitoring application deleted successfully',
            'data' => null,
        ]);
    }
public function sync(): JsonResponse
{
    $adapterUrl = env(
        'KUMA_ADAPTER_URL',
        'http://127.0.0.1:8001'
    );

    // ==========================================
    // 1. Ambil semua monitor dari Uptime Kuma
    // ==========================================

    try {
        $response = Http::timeout(10)
            ->get($adapterUrl . '/monitors');
    } catch (\Illuminate\Http\Client\ConnectionException $e) {
        Log::error('Kuma Adapter tidak dapat dihubungi', [
            'url' => $adapterUrl . '/monitors',
            'error' => $e->getMessage(),
        ]);

        return response()->json([
            'success' => false,
            'message' => 'Kuma Adapter tidak dapat dihubungi.',
        ], 502);
    }

    if (!$response->successful()) {
        return response()->json([
            'success' => false,
            'message' => 'Gagal mengambil data dari Kuma Adapter.',
        ], 502);
    }

    $monitorResponse = $response->json();

    /*
     * Adapter mengembalikan:
     *
     * {
     *     "value": [
     *         {
     *             "id": 8,
     *             "name": "Portal Jawa Barat - Aptika"
     *         }
     *     ],
     *     "Count": 10
     * }
     */

    $monitors = $monitorResponse['value']
        ?? $monitorResponse['data']
        ?? $monitorResponse;

    $monitorIds = collect($monitors)
        ->map(function ($monitor) {

            if (is_array($monitor)) {
                return $monitor['id'] ?? null;
            }

            if (is_object($monitor)) {
                return $monitor->id ?? null;
            }

            return null;
        })
        ->filter(fn ($id) => $id !== null)
        ->map(fn ($id) => (int) $id)
        ->values()
        ->toArray();

    // Debug sementara
    Log::info('KUMA MONITOR IDS', [
        'monitor_ids' => $monitorIds,
        'count' => count($monitorIds),
    ]);


    // ==========================================
    // 2. Ambil aplikasi monitoring
    // ==========================================

    $applications = MonitoringApplication::query()
        ->whereNotNull('kuma_monitor_id')
        ->get();


    // ==========================================
    // 3. Sinkronisasi setiap aplikasi
    // ==========================================

    foreach ($applications as $application) {

        $kumaId = (int) $application->kuma_monitor_id;


        // ==========================================
        // Tidak mempunyai ID Kuma
        // ==========================================

        if (!$kumaId) {
            $application->update([
                'status' => 'KUMA_MISSING',
                'is_active' => false,
            ]);

            continue;
        }


        // ==========================================
        // Monitor sudah tidak ada di Kuma
        // ==========================================

        if (!in_array($kumaId, $monitorIds, true)) {

            $application->update([
                'status' => 'KUMA_MISSING',
                'is_active' => false,
            ]);

            continue;
        }


        // ==========================================
        // Monitor masih ada
        // Ambil status langsung dari Kuma
        // ==========================================

        try {

            $statusResponse = Http::timeout(10)
                ->get(
                    $adapterUrl . "/monitors/{$kumaId}/status"
                );

        } catch (\Illuminate\Http\Client\ConnectionException $e) {

            Log::warning('Gagal mengambil status Kuma', [
                'application_id' => $application->id,
                'kuma_monitor_id' => $kumaId,
                'error' => $e->getMessage(),
            ]);

            continue;
        }


        // ==========================================
        // Response status Kuma gagal
        // ==========================================

        if (!$statusResponse->successful()) {

            Log::warning('Status Kuma gagal diambil', [
                'application_id' => $application->id,
                'kuma_monitor_id' => $kumaId,
                'http_status' => $statusResponse->status(),
            ]);

            continue;
        }



            $kumaStatus = $statusResponse->json('status');

            $status = match ($kumaStatus) {
                'ONLINE' => 'ONLINE',
                'OFFLINE' => 'OFFLINE',
                'PENDING' => 'WARNING',
                default => 'UNKNOWN',
            };

        // ==========================================
        // Simpan status ke database
        // ==========================================

        $application->update([
            'status' => $status,
            'is_active' => true,
        ]);

        Log::info('Monitoring synchronized', [
            'application_id' => $application->id,
            'name' => $application->name,
            'kuma_monitor_id' => $kumaId,
            'kuma_status' => $kumaStatus,
            'status' => $status,
        ]);
    }


    // ==========================================
    // 4. Response
    // ==========================================

    return response()->json([
        'success' => true,
        'message' => 'Monitoring berhasil disinkronkan.',
    ]);
}
}