<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class LoginController extends Controller
{
    /**
     * Maximum login attempts
     */
    protected $maxAttempts = 5;

    /**
     * Decay minutes for rate limiting
     */
    protected $decayMinutes = 15;

    /**
     * Show the application's login form.
     */
    public function showLoginForm()
    {
        return view('auth.login');
    }

    /**
     * Handle a login request to the application.
     */
    public function login(Request $request)
    {
        // Rate limiting
        if (RateLimiter::tooManyAttempts($this->throttleKey($request), $this->maxAttempts)) {
            $seconds = RateLimiter::availableIn($this->throttleKey($request));

            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan login. Silakan coba lagi dalam ' . ceil($seconds / 60) . ' menit.',
            ]);
        }

        // Validate credentials
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        // Attempt login with email or username
        $field = filter_var($request->email, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $credentials[$field] = $request->email;
        unset($credentials['email']);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();

            // Check if user is active
            if (!$user->isActive()) {
                Auth::logout();
                throw ValidationException::withMessages([
                    'email' => 'Akun Anda tidak aktif. Silakan hubungi administrator.',
                ]);
            }

            // Check if user email is verified
            if (!$user->hasVerifiedEmail()) {
                Auth::logout();
                throw ValidationException::withMessages([
                    'email' => 'Email Anda belum diverifikasi. Silakan cek email Anda untuk verifikasi.',
                ]);
            }

            // Regenerate session
            $request->session()->regenerate();

            // Clear rate limiter
            RateLimiter::clear($this->throttleKey($request));

            // Update user login info
            $user->updateLastLogin();

            // Log login activity
            if (class_exists('App\Models\AuditLog')) {
                \App\Models\AuditLog::create([
                    'user_id' => $user->id,
                    'action' => 'login',
                    'description' => 'User login ke sistem',
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
            }

            // Redirect based on role
            $redirectTo = $this->redirectBasedOnRole($user);

            return redirect()->intended($redirectTo)
                ->with('success', 'Login berhasil! Selamat datang ' . $user->name);
        }

        // Increment failed attempts
        RateLimiter::hit($this->throttleKey($request));

        // Log failed login attempt
        if (class_exists('App\Models\AuditLog')) {
            \App\Models\AuditLog::create([
                'user_id' => null,
                'action' => 'failed_login',
                'description' => 'Percobaan login gagal untuk: ' . $request->email,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        throw ValidationException::withMessages([
            'email' => 'Email/Username atau password yang Anda masukkan salah.',
        ]);
    }

    /**
     * Log the user out of the application.
     */
    public function logout(Request $request)
    {
        $user = Auth::user();

        // Log logout activity
        if ($user && class_exists('App\Models\AuditLog')) {
            \App\Models\AuditLog::create([
                'user_id' => $user->id,
                'action' => 'logout',
                'description' => 'User logout dari sistem',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')
            ->with('success', 'Anda telah logout dari sistem.');
    }

    /**
     * Show account locked message
     */
    public function locked()
    {
        return view('auth.locked');
    }

    /**
     * Get the throttle key for the given request.
     */
    protected function throttleKey(Request $request)
    {
        return strtolower($request->input('email')) . '|' . $request->ip();
    }

    /**
     * Redirect user based on role
     */
    protected function redirectBasedOnRole(User $user)
    {
        switch ($user->role) {
            case 'admin_gudang':
                return route('dashboard');
            case 'supervisor':
                return route('inventory.dashboard');
            case 'operator':
                return route('items.index');
            default:
                return '/';
        }
    }

    /**
     * Show impersonation login form (for admin only)
     */
    public function showImpersonateForm()
    {
        if (!Auth::check() || !Auth::user()->canManageUsers()) {
            abort(403);
        }

        return view('auth.impersonate');
    }

    /**
     * Impersonate a user (for admin only)
     */
    public function impersonate(Request $request)
    {
        if (!Auth::check() || !Auth::user()->canManageUsers()) {
            abort(403);
        }

        $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $originalUserId = Auth::id();
        $impersonatedUser = User::findOrFail($request->user_id);

        // Store original user ID in session
        session(['impersonated_by' => $originalUserId]);

        Auth::login($impersonatedUser);

        // Log impersonation
        if (class_exists('App\Models\AuditLog')) {
            \App\Models\AuditLog::create([
                'user_id' => $originalUserId,
                'action' => 'impersonate',
                'description' => 'Impersonating user: ' . $impersonatedUser->name,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return redirect()->route('dashboard')
            ->with('info', 'Anda sekarang masuk sebagai ' . $impersonatedUser->name);
    }

    /**
     * Stop impersonating
     */
    public function stopImpersonating(Request $request)
    {
        if (!session('impersonated_by')) {
            return redirect()->route('dashboard');
        }

        $originalUserId = session('impersonated_by');
        $originalUser = User::findOrFail($originalUserId);

        Auth::login($originalUser);
        session()->forget('impersonated_by');

        return redirect()->route('users.index')
            ->with('success', 'Berhenti melakukan impersonate.');
    }
}
