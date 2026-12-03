<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Tiny endpoints that used to be route closures. Closures prevent
 * `php artisan route:cache`, which production needs for fast routing.
 */
class MiscController extends Controller
{
    public function home(): RedirectResponse
    {
        return redirect()->route('login');
    }

    public function refreshCsrf(): JsonResponse
    {
        return response()->json(['token' => csrf_token()]);
    }
}