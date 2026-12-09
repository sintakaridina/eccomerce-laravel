<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use App\Modules\Customer\Domain\TokenServiceInterface;
use App\Shared\Domain\DomainException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class JwtAuthMiddleware
{
    public function __construct(private readonly TokenServiceInterface $jwt) {}

    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $header = (string) $request->header('Authorization', '');
        if (str_starts_with($header, 'Bearer ')) {
            $claims = $this->jwt->parseAccessToken(substr($header, 7));
            if ($claims !== null) {
                $request->attributes->set('auth_user_id', $claims['sub']);
                $request->attributes->set('auth_role', $claims['role']);
            } elseif ($mode !== 'optional') {
                throw DomainException::unauthorized();
            }
        } elseif ($mode !== 'optional') {
            throw DomainException::unauthorized();
        }

        if ($mode === 'admin' && $request->attributes->get('auth_role') !== 'admin') {
            throw DomainException::forbidden('Admin role required.');
        }

        return $next($request);
    }
}
