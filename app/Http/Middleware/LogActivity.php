<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogActivity
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $user = Auth::user();
        $isApi = $request->is('api/*');
        if (! $user && ! $isApi) {
            return $response;
        }

        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $response;
        }

        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $route = $request->route();
        $subjectType = null;
        $subjectId = null;
        $subject = null;
        if ($route) {
            foreach ($route->parameters() as $parameter) {
                if (is_object($parameter) && method_exists($parameter, 'getKey')) {
                    $subject = $parameter;
                    $subjectType = get_class($parameter);
                    $subjectId = $parameter->getKey();
                    break;
                }
            }
        }

        $properties = collect($request->except(['_token', 'password', 'password_confirmation']))
            ->map(fn ($value) => is_scalar($value) || is_array($value) ? $value : '[file]')
            ->all();

        try {
            ActivityLog::create([
                'user_id' => $user?->id,
                'school_id' => $user?->school_id ?? $subject?->school_id ?? $request->input('school_id'),
                'branch_id' => $user?->branch_id ?? $subject?->branch_id ?? $request->input('branch_id'),
                'action' => $route?->getName() ?: $request->path(),
                'method' => $request->method(),
                'route_name' => $route?->getName(),
                'url' => $request->fullUrl(),
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'description' => null,
                'properties' => $properties,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            ]);
        } catch (\Throwable) {
            // Audit logging must never break the request.
        }

        return $response;
    }
}