<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

final class ApiViewer
{
    public static function user(Request $request): ?User
    {
        $user = $request->user('sanctum') ?? $request->user() ?? auth('sanctum')->user();
        if ($user instanceof User) {
            return $user;
        }

        $plain = $request->bearerToken();
        if (! is_string($plain) || $plain === '') {
            return null;
        }

        $access = PersonalAccessToken::findToken($plain);
        $tokenable = $access?->tokenable;

        return $tokenable instanceof User ? $tokenable : null;
    }
}
