<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\CursorPaginator;

trait ApiResponse
{
    /*
     * Success Response
     */
    public function success(
        $data = null,
        string $message = 'Operation successful',
        int $status = 200
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'data' => $data,
            'message' => $message,
        ], $status);
    }

    /*
     * Error Response
     */

    public function error(
        string $message = 'Error',
        $errors = [],
        int $status = 400,
        ?string $code = null
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'message' => $message,
            'code' => $code,
            'errors' => $errors,
        ], $status);
    }


    /*
     * Length-Aware Paginated Response
     */
    public function paginated(
        LengthAwarePaginator $paginator
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    /*
     * Cursor Paginated Response
     */
    public function cursorPaginated(
        CursorPaginator $paginator,
        array $data,
        string $message = 'Data retrieved successfully.'
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => [
                'next_cursor' => $paginator->nextCursor()?->encode(),
            ],
        ]);
    }
}
