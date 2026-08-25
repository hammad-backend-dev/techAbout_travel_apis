<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckScope
{
    public function handle(
        Request $request,
        Closure $next,
        string $scope
    ): Response {
        $partner = $request->attributes->get('partner');

        if (!$partner) {
            return response()->json([
                'message' => 'Authentication required.',
            ], 401);
        }

        if (!in_array($scope, $partner->scopes, true)) {
            return response()->json([
                'message' => 'Insufficient scope.',
            ], 403);
        }

        return $next($request);
    }
}