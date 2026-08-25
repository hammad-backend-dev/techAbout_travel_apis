<?php

namespace App\Http\Middleware;

use App\Models\PartnerApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class PartnerAuthentication
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $plainKey = $request->bearerToken();

        if (!$plainKey) {
            return response()->json([
                'message' => 'Authentication required.',
            ], 401);
        }

        $partner = PartnerApiKey::all()
            ->first(function (PartnerApiKey $partner) use ($plainKey) {
                return Hash::check($plainKey, $partner->key_hash);
            });

        if (!$partner) {
            return response()->json([
                'message' => 'Invalid API key.',
            ], 401);
        }

        $request->attributes->set('partner', $partner);

        return $next($request);
    }
}