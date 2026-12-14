<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $dbOk = false;

        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        $release = trim((string) config('app.release', ''));
        if ($release === '') {
            $gitHead = base_path('.git/HEAD');
            if (is_file($gitHead)) {
                $head = trim((string) file_get_contents($gitHead));
                if (str_starts_with($head, 'ref:')) {
                    $ref = trim(substr($head, 4));
                    $refFile = base_path('.git/'.$ref);
                    $release = is_file($refFile) ? substr(trim((string) file_get_contents($refFile)), 0, 7) : 'unknown';
                } else {
                    $release = substr($head, 0, 7);
                }
            } else {
                $release = 'unknown';
            }
        }

        return ApiResponse::success([
            'app' => config('app.name'),
            'env' => config('app.env'),
            'version' => 'v1',
            'release' => $release,
            'chat_realtime' => (bool) config('broadcasting.chat_realtime', false),
            'database' => $dbOk ? 'ok' : 'unavailable',
            'timezone' => config('app.timezone'),
            'locale' => app()->getLocale(),
        ], __('api.health_ok'));
    }
}
