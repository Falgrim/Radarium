<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSpecialistsCatalogAccess
{
    /**
     * Временно раздел «Проектирование» открыт только по тарифу «Компания».
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && $user->canAccessSpecialistsCatalog()) {
            return $next($request);
        }

        return redirect()
            ->route('catalog.builders')
            ->with('show_specialists_locked_modal', true);
    }
};
