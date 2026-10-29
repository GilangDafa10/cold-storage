<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionStatusController extends Controller
{
    // Inspect the current login without replaying an operational request.
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $active = $user && $user->is_active;

        return response()->json($active ? [
            'authenticated' => true,
            'user_id' => $user->id,
            'csrf_token' => $request->session()->token(),
        ] : ['authenticated' => false], $active ? 200 : 401, [
            'Cache-Control' => 'no-store, private',
            'Vary' => 'Cookie',
        ]);
    }
}
