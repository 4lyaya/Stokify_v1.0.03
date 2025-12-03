<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        // Cek apakah user sudah login
        if (!$request->user()) {
            return redirect()->route('login')
                ->with('error', 'Silakan login terlebih dahulu.');
        }

        // Cek apakah user aktif
        if (!$request->user()->isActive()) {
            auth()->logout();
            return redirect()->route('login')
                ->with('error', 'Akun Anda tidak aktif. Silakan hubungi administrator.');
        }

        // Cek apakah user memiliki role yang diizinkan
        if (!in_array($request->user()->role, $roles)) {
            // Log unauthorized access attempt
            if (class_exists('App\Models\AuditLog')) {
                \App\Models\AuditLog::create([
                    'user_id' => $request->user()->id,
                    'action' => 'unauthorized_access',
                    'description' => 'Attempted to access ' . $request->fullUrl(),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            // Redirect berdasarkan role user
            if ($request->user()->isAdminGudang()) {
                return redirect()->route('dashboard')
                    ->with('error', 'Anda tidak memiliki izin untuk mengakses halaman tersebut.');
            } elseif ($request->user()->isSupervisor()) {
                return redirect()->route('inventory.index')
                    ->with('error', 'Anda tidak memiliki izin untuk mengakses halaman tersebut.');
            } else {
                return redirect()->route('home')
                    ->with('error', 'Anda tidak memiliki izin untuk mengakses halaman tersebut.');
            }
        }

        // Update last activity
        $request->user()->update(['last_activity_at' => now()]);

        return $next($request);
    }
}

// Middleware tambahan untuk permission
class CheckPermission
{
    public function handle(Request $request, Closure $next, $permission)
    {
        if (!$request->user() || !$request->user()->can($permission)) {
            abort(403, 'Unauthorized action.');
        }

        return $next($request);
    }
}
