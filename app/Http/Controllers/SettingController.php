<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\SettingRequest;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function __construct(private ActivityLogger $logger) {}

    public function index(): View
    {
        Gate::authorize(Permission::SettingsManage->value);

        return view('settings.index', [
            'settings' => $this->values(),
        ]);
    }

    /**
     * Nilai yang sedang berlaku, termasuk bawaan untuk pengaturan yang dikosongkan.
     *
     * @return array{stock_reserve: int, upload_limit_mb: int, app_name: string}
     */
    private function values(): array
    {
        return [
            'stock_reserve' => Setting::stockReserve(),
            'upload_limit_mb' => Setting::uploadLimitMb(),
            'app_name' => Setting::appName(),
        ];
    }

    public function update(SettingRequest $request): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data): void {
            $before = $this->values();

            foreach ($data as $key => $value) {
                Setting::put($key, $value === null ? null : (string) $value);
            }

            $after = $this->values();

            foreach (array_keys(array_diff_assoc($after, $before)) as $key) {
                $this->logger->log('setting.updated', Setting::query()->where('key', $key)->firstOrFail(), [
                    'key' => $key, 'before' => $before[$key], 'after' => $after[$key],
                ]);
            }
        });

        return ApiResponse::success('Pengaturan disimpan.', $this->values());
    }
}
