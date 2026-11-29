<?php

namespace App\Http\Middleware;

use App\Support\DemoMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Last line of defence for the public demo: the UI already hides or explains
 * the unavailable buttons, but a hand-made request must not be able to delete
 * a course, change a password or start a real checkout.
 */
class DemoReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! DemoMode::enabled() || ! DemoMode::isWriteMethod($request->method())) {
            return $next($request);
        }

        if (DemoMode::allowsApiWrite($request)) {
            return $next($request);
        }

        if ($request->expectsJson() || str_starts_with($request->path(), 'api/')) {
            return response()->json([
                'message' => DemoMode::API_MESSAGE,
                'demo' => true,
            ], 403);
        }

        return back()->with('demo_error', DemoMode::API_MESSAGE);
    }
}
