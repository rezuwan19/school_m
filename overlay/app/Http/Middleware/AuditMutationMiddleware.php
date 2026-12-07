<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditMutationMiddleware
{
    /** @var array<int, string> */
    private const MUTATION_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Read-only POST endpoints that should not be recorded as state changes.
     *
     * @var array<int, string>
     */
    private const IGNORED_ROUTES = [
        'scan.lookup',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        AuditLog::$recordedInRequest = false;
        $actorBefore = $request->user();

        $response = $next($request);

        if (! in_array(strtoupper($request->method()), self::MUTATION_METHODS, true)) {
            return $response;
        }

        if (AuditLog::$recordedInRequest) {
            return $response;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        if ($routeName !== '' && in_array($routeName, self::IGNORED_ROUTES, true)) {
            return $response;
        }

        // Skip failed HTTP responses and validation error redirects
        if ($response->getStatusCode() >= 400) {
            return $response;
        }
        if ($request->hasSession() && $request->session()->has('errors')) {
            return $response;
        }

        $actor = $request->user() ?? $actorBefore;
        if (! $actor) {
            return $response;
        }

        $auditable = null;
        $params = $request->route()?->parameters() ?? [];
        foreach ($params as $param) {
            if ($param instanceof Model) {
                $auditable = $param;
                break;
            }
        }

        $event = $routeName !== ''
            ? $routeName
            : strtolower($request->method()) . ':' . ltrim($request->path(), '/');

        $payload = $request->except(['_token', '_method']);
        foreach ($request->allFiles() as $fileKey => $fileVal) {
            $payload[$fileKey] = $fileVal;
        }

        $desc = strtoupper($request->method()) . ' /' . ltrim($request->path(), '/');

        try {
            AuditLog::record(
                $event,
                $auditable,
                null,
                $payload !== [] ? $payload : null,
                $actor->id,
                $request->ip(),
                $desc,
                false
            );
        } catch (\Throwable) {
            // Never break user response if audit table is mid-migration
        }

        return $response;
    }
}
