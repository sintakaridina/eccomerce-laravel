<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Http;

use App\Shared\Domain\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProblemDetails
{
    public static function fromDomainException(DomainException $e, Request $request): JsonResponse
    {
        return response()->json([
            'type' => $e->errorType,
            'title' => $e->title,
            'status' => $e->httpStatus,
            'detail' => $e->getMessage(),
            'instance' => $request->getPathInfo(),
            'trace_id' => $request->attributes->get('trace_id', ''),
        ], $e->httpStatus, ['Content-Type' => 'application/problem+json']);
    }
}
