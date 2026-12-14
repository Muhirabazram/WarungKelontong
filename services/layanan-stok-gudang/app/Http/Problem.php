<?php

namespace App\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pembuat respons galat Problem Details (RFC 9457), seragam dengan kasir-warung:
 * type memakai URN urn:warung-kelontong:masalah:<slug>.
 */
class Problem
{
    public static function response(Request $request, int $status, string $slug, string $title,
        string $detail, array $tambahan = []): JsonResponse
    {
        return response()->json(array_merge([
            'type' => "urn:warung-kelontong:masalah:{$slug}",
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
            'instance' => $request->getRequestUri(),
        ], $tambahan), $status, ['Content-Type' => 'application/problem+json']);
    }
}
