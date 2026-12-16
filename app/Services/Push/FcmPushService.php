<?php

namespace App\Services\Push;

use App\Models\PushToken;
use App\Models\User;
use App\Models\UserAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class FcmPushService
{
    /**
     * @param  list<int>  $userIds
     * @param  array<string, mixed>  $data
     */
    public function notifyUsers(
        array $userIds,
        string $title,
        string $body,
        array $data = [],
        ?string $kind = null,
        bool $storeAlert = true,
    ): int {
        $userIds = array_values(array_unique(array_filter($userIds)));
        if ($userIds === []) {
            return 0;
        }

        $title = Str::limit(trim($title), 80, '');
        $body = Str::limit(trim($body), 240, '');
        if ($title === '' || $body === '') {
            return 0;
        }

        if ($storeAlert && $kind !== null) {
            foreach ($userIds as $userId) {
                UserAlert::query()->create([
                    'user_id' => $userId,
                    'kind' => $kind,
                    'dedupe' => $kind.'-'.Str::uuid()->toString(),
                    'listing_id' => isset($data['listing_id']) ? (int) $data['listing_id'] : null,
                    'saved_search_id' => null,
                    'title' => $title,
                    'body' => $body,
                ]);
            }
        }

        $tokens = PushToken::query()
            ->whereIn('user_id', $userIds)
            ->pluck('token')
            ->filter(fn ($token): bool => is_string($token) && $token !== '' && ! str_starts_with($token, 'ExponentPushToken'))
            ->unique()
            ->values();

        return $this->sendToTokens($tokens, $title, $body, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function notifyUser(User|int $user, string $title, string $body, array $data = [], ?string $kind = null): int
    {
        $id = $user instanceof User ? $user->id : $user;

        return $this->notifyUsers([$id], $title, $body, $data, $kind);
    }

    /**
     * @param  Collection<int, string>|list<string>  $tokens
     * @param  array<string, mixed>  $data
     */
    public function sendToTokens(Collection|array $tokens, string $title, string $body, array $data = []): int
    {
        $list = collect($tokens)
            ->filter(fn ($token): bool => is_string($token) && $token !== '' && ! str_starts_with($token, 'ExponentPushToken'))
            ->unique()
            ->values();

        if ($list->isEmpty()) {
            return 0;
        }

        try {
            $accessToken = $this->accessToken();
            $projectId = $this->projectId();
        } catch (Throwable) {
            return 0;
        }

        $payloadData = [];
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            $payloadData[(string) $key] = is_scalar($value) ? (string) $value : (string) json_encode($value);
        }

        $sent = 0;
        foreach ($list as $token) {
            try {
                $response = Http::timeout(12)
                    ->withToken($accessToken)
                    ->acceptJson()
                    ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                        'message' => [
                            'token' => $token,
                            'notification' => [
                                'title' => $title,
                                'body' => $body,
                            ],
                            'data' => $payloadData,
                            'android' => [
                                'priority' => 'HIGH',
                                'notification' => [
                                    'channel_id' => 'default',
                                    'sound' => 'default',
                                    'default_vibrate_timings' => true,
                                ],
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $sent++;

                    continue;
                }

                $error = (string) data_get($response->json(), 'error.status', '');
                $details = (string) data_get($response->json(), 'error.details.0.errorCode', '');
                if (in_array($error, ['NOT_FOUND', 'INVALID_ARGUMENT'], true)
                    || in_array($details, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)
                    || str_contains((string) data_get($response->json(), 'error.message', ''), 'not a valid FCM')) {
                    PushToken::query()->where('token', $token)->delete();
                }
            } catch (Throwable) {
                // Keep going — other devices may still receive the push.
            }
        }

        return $sent;
    }

    private function projectId(): string
    {
        $fromEnv = trim((string) config('services.firebase.project_id', ''));
        if ($fromEnv !== '') {
            return $fromEnv;
        }

        $creds = $this->credentials();
        $projectId = trim((string) ($creds['project_id'] ?? ''));
        if ($projectId === '') {
            throw new RuntimeException('FIREBASE_PROJECT_ID missing.');
        }

        return $projectId;
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm.access_token', 50 * 60, function (): string {
            $creds = $this->credentials();
            $clientEmail = (string) ($creds['client_email'] ?? '');
            $privateKey = (string) ($creds['private_key'] ?? '');
            if ($clientEmail === '' || $privateKey === '') {
                throw new RuntimeException('Firebase service account incomplete.');
            }

            $now = time();
            $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
            $claims = $this->base64UrlEncode(json_encode([
                'iss' => $clientEmail,
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ], JSON_THROW_ON_ERROR));

            $unsigned = $header.'.'.$claims;
            $key = openssl_pkey_get_private($privateKey);
            if ($key === false) {
                throw new RuntimeException('Invalid Firebase private key.');
            }

            $signature = '';
            if (! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Unable to sign Firebase JWT.');
            }

            $jwt = $unsigned.'.'.$this->base64UrlEncode($signature);
            $response = Http::asForm()
                ->timeout(12)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if (! $response->successful()) {
                throw new RuntimeException('Firebase OAuth token request failed.');
            }

            $token = (string) $response->json('access_token');
            if ($token === '') {
                throw new RuntimeException('Firebase OAuth token empty.');
            }

            return $token;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function credentials(): array
    {
        $json = trim((string) config('services.firebase.credentials_json', ''));
        if ($json !== '') {
            $decoded = json_decode($json, true);
            if (! is_array($decoded)) {
                throw new RuntimeException('FIREBASE_CREDENTIALS_JSON invalid.');
            }

            return $decoded;
        }

        $path = trim((string) config('services.firebase.credentials', ''));
        if ($path === '') {
            throw new RuntimeException('FIREBASE_CREDENTIALS missing.');
        }

        if (! str_starts_with($path, DIRECTORY_SEPARATOR)) {
            $path = base_path($path);
        }

        if (! is_readable($path)) {
            throw new RuntimeException('Firebase credentials file not readable.');
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Firebase credentials file invalid JSON.');
        }

        return $decoded;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
