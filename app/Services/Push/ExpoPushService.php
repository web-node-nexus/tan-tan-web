<?php

namespace App\Services\Push;

use App\Models\PushToken;
use App\Models\User;
use App\Models\UserAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

final class ExpoPushService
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
            ->filter()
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
        $list = collect($tokens)->filter()->unique()->values();
        if ($list->isEmpty()) {
            return 0;
        }

        $sent = 0;
        foreach ($list->chunk(100) as $chunk) {
            $payload = [];
            foreach ($data as $key => $value) {
                if ($value === null) {
                    continue;
                }
                $payload[(string) $key] = is_scalar($value) ? (string) $value : json_encode($value);
            }

            $messages = $chunk->map(fn (string $token): array => [
                'to' => $token,
                'title' => $title,
                'body' => $body,
                'sound' => 'default',
                'priority' => 'high',
                'channelId' => 'default',
                'data' => $payload,
            ])->values()->all();

            try {
                $response = Http::timeout(12)
                    ->acceptJson()
                    ->post('https://exp.host/--/api/v2/push/send', $messages);

                if ($response->successful()) {
                    $sent += count($messages);
                    $this->pruneInvalidTokens($response->json());
                }
            } catch (Throwable) {
                // In-app alert (if any) is already stored.
            }
        }

        return $sent;
    }

    /**
     * @param  mixed  $payload
     */
    private function pruneInvalidTokens(mixed $payload): void
    {
        $rows = is_array($payload) ? ($payload['data'] ?? $payload) : null;
        if (! is_array($rows)) {
            return;
        }

        $bad = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $status = $row['status'] ?? null;
            $error = $row['details']['error'] ?? ($row['message'] ?? null);
            if ($status === 'error' && in_array($error, ['DeviceNotRegistered', 'InvalidCredentials'], true)) {
                // Expo does not echo the token back on every error shape — skip prune unless present.
            }
        }

        // Best-effort: Expo ticket details sometimes include the Expo push token in `details.expoPushToken`.
        foreach ($rows as $row) {
            if (! is_array($row) || ($row['status'] ?? null) !== 'error') {
                continue;
            }
            $token = $row['details']['expoPushToken'] ?? null;
            if (is_string($token) && $token !== '') {
                $bad[] = $token;
            }
        }

        if ($bad !== []) {
            PushToken::query()->whereIn('token', $bad)->delete();
        }
    }
}
