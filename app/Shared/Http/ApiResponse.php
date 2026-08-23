<?php

declare(strict_types=1);

namespace App\Shared\Http;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Centralised factory for consistent JSON API responses.
 *
 * All responses follow the envelope:
 *   { "success": bool, "data": mixed|null, "message": string|null, "errors": array|null }
 *
 * Usage:
 *   return ApiResponse::success($resource, 'Created.', Response::HTTP_CREATED);
 *   return ApiResponse::error('Something went wrong.', Response::HTTP_UNPROCESSABLE_ENTITY);
 */
final class ApiResponse
{
    public static function success(
        mixed $data = null,
        ?string $message = null,
        int $status = Response::HTTP_OK,
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'data' => $data,
            'message' => $message,
        ], $status);
    }

    public static function error(
        string $message,
        int $status = Response::HTTP_INTERNAL_SERVER_ERROR,
        ?array $errors = null,
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'data' => null,
            'message' => $message,
            'errors' => $errors,
        ], $status);
    }

    public static function noContent(): JsonResponse
    {
        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
