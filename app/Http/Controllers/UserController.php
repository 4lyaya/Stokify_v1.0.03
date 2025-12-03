<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    /**
     * Middleware
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin_gudang')->except(['profile', 'updateProfile', 'updateAvatar', 'notifications']);
        $this->middleware('can:manage_users')->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = User::where('id', '!=', Auth::id()) // Exclude current user
            ->where('role', '!=', 'superadmin'); // Exclude superadmin

        // Pencarian
        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        // Filter role
        if ($request->has('role') && $request->role != '') {
            $query->where('role', $request->role);
        }

        // Filter status
        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        $users = $query->latest()->paginate(15);

        $roles = [
            'admin_gudang' => 'Admin Gudang',
            'operator' => 'Operator',
            'supervisor' => 'Supervisor',
        ];

        $statuses = [
            'active' => 'Aktif',
            'inactive' => 'Tidak Aktif',
            'suspended' => 'Ditangguhkan',
        ];

        return view('users.index', compact('users', 'roles', 'statuses'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $roles = [
            'admin_gudang' => 'Admin Gudang',
            'operator' => 'Operator',
            'supervisor' => 'Supervisor',
        ];

        $statuses = [
            'active' => 'Aktif',
            'inactive' => 'Tidak Aktif',
        ];

        return view('users.create', compact('roles', 'statuses'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'username' => 'nullable|string|max:50|unique:users',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'role' => 'required|in:admin_gudang,operator,supervisor',
            'status' => 'required|in:active,inactive',
            'phone' => 'nullable|string|max:20',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = [
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role,
            'status' => $request->status,
            'phone' => $request->phone,
            'created_by' => Auth::id(),
        ];

        // Upload avatar jika ada
        if ($request->hasFile('avatar')) {
            $avatarPath = $request->file('avatar')->store('avatars', 'public');
            $data['avatar'] = basename($avatarPath);
        }

        $user = User::create($data);

        // Log activity
        if (class_exists('App\Models\AuditLog')) {
            \App\Models\AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'create_user',
                'description' => 'Membuat user baru: ' . $user->name,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return redirect()->route('users.index')
            ->with('success', 'User berhasil ditambahkan');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        // Prevent editing self from user management
        if ($user->id === Auth::id()) {
            return redirect()->route('profile')
                ->with('info', 'Silakan gunakan halaman profil untuk mengubah data diri Anda.');
        }

        $roles = [
            'admin_gudang' => 'Admin Gudang',
            'operator' => 'Operator',
            'supervisor' => 'Supervisor',
        ];

        $statuses = [
            'active' => 'Aktif',
            'inactive' => 'Tidak Aktif',
            'suspended' => 'Ditangguhkan',
        ];

        return view('users.edit', compact('user', 'roles', 'statuses'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
    {
        // Prevent updating self from user management
        if ($user->id === Auth::id()) {
            return redirect()->route('profile')
                ->with('info', 'Silakan gunakan halaman profil untuk mengubah data diri Anda.');
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'username' => 'nullable|string|max:50|unique:users,username,' . $user->id,
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'password' => ['nullable', 'confirmed', Rules\Password::defaults()],
            'role' => 'required|in:admin_gudang,operator,supervisor',
            'status' => 'required|in:active,inactive,suspended',
            'phone' => 'nullable|string|max:20',
            'avatar' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = [
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
            'role' => $request->role,
            'status' => $request->status,
            'phone' => $request->phone,
        ];

        // Update password jika diisi
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        // Upload avatar baru jika ada
        if ($request->hasFile('avatar')) {
            // Hapus avatar lama jika ada
            if ($user->avatar && Storage::disk('public')->exists('avatars/' . $user->avatar)) {
                Storage::disk('public')->delete('avatars/' . $user->avatar);
            }

            $avatarPath = $request->file('avatar')->store('avatars', 'public');
            $data['avatar'] = basename($avatarPath);
        }

        $user->update($data);

        // Log activity
        if (class_exists('App\Models\AuditLog')) {
            \App\Models\AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'update_user',
                'description' => 'Memperbarui user: ' . $user->name,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return redirect()->route('users.index')
            ->with('success', 'User berhasil diperbarui');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, User $user)
    {
        // Prevent deleting self
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        // Simpan nama untuk log
        $userName = $user->name;

        // Hapus avatar jika ada
        if ($user->avatar && Storage::disk('public')->exists('avatars/' . $user->avatar)) {
            Storage::disk('public')->delete('avatars/' . $user->avatar);
        }

        $user->delete();

        // Log activity
        if (class_exists('App\Models\AuditLog')) {
            \App\Models\AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'delete_user',
                'description' => 'Menghapus user: ' . $userName,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return back()->with('success', 'User berhasil dihapus');
    }

    /**
     * Show user profile
     */
    public function profile()
    {
        $user = Auth::user();
        return view('users.profile', compact('user'));
    }

    /**
     * Update user profile
     */
    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'username' => 'nullable|string|max:50|unique:users,username,' . $user->id,
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'password' => ['nullable', 'confirmed', Rules\Password::defaults()],
            'phone' => 'nullable|string|max:20',
            'current_password' => ['required_with:password', 'current_password'],
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = [
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
            'phone' => $request->phone,
        ];

        // Update password jika diisi
        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        // Log activity
        if (class_exists('App\Models\AuditLog')) {
            \App\Models\AuditLog::create([
                'user_id' => $user->id,
                'action' => 'update_profile',
                'description' => 'Memperbarui profil',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return back()->with('success', 'Profil berhasil diperbarui');
    }

    /**
     * Update user avatar
     */
    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $user = Auth::user();

        // Hapus avatar lama jika ada
        if ($user->avatar && Storage::disk('public')->exists('avatars/' . $user->avatar)) {
            Storage::disk('public')->delete('avatars/' . $user->avatar);
        }

        // Upload avatar baru
        $avatarPath = $request->file('avatar')->store('avatars', 'public');
        $user->update(['avatar' => basename($avatarPath)]);

        // Log activity
        if (class_exists('App\Models\AuditLog')) {
            \App\Models\AuditLog::create([
                'user_id' => $user->id,
                'action' => 'update_avatar',
                'description' => 'Memperbarui foto profil',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return back()->with('success', 'Foto profil berhasil diperbarui');
    }

    /**
     * Toggle user status
     */
    public function toggleStatus(Request $request, User $user)
    {
        // Prevent toggling self status
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Anda tidak dapat mengubah status akun sendiri.');
        }

        $newStatus = $user->status === 'active' ? 'inactive' : 'active';
        $user->update(['status' => $newStatus]);

        // Log activity
        if (class_exists('App\Models\AuditLog')) {
            \App\Models\AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'toggle_user_status',
                'description' => 'Mengubah status user ' . $user->name . ' menjadi ' . $newStatus,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return back()->with('success', 'Status user berhasil diubah');
    }

    /**
     * Show user notifications
     */
    public function notifications()
    {
        $user = Auth::user();
        $notifications = $user->notifications()->paginate(20);

        return view('users.notifications', compact('notifications'));
    }

    /**
     * Mark all notifications as read
     */
    public function markAllNotificationsAsRead(Request $request)
    {
        $user = Auth::user();
        $user->markNotificationsAsRead();

        return back()->with('success', 'Semua notifikasi telah ditandai sebagai dibaca');
    }

    /**
     * Mark notification as read
     */
    public function markNotificationAsRead(Request $request, $notificationId)
    {
        $user = Auth::user();
        $user->markNotificationAsRead($notificationId);

        return response()->json(['success' => true]);
    }

    /**
     * Get user statistics
     */
    public function statistics()
    {
        if (!Auth::user()->canManageUsers()) {
            abort(403, 'Unauthorized action.');
        }

        $totalUsers = User::count();
        $activeUsers = User::where('status', 'active')->count();
        $inactiveUsers = User::where('status', 'inactive')->count();
        $adminCount = User::where('role', 'admin_gudang')->count();
        $operatorCount = User::where('role', 'operator')->count();
        $supervisorCount = User::where('role', 'supervisor')->count();

        return response()->json([
            'total_users' => $totalUsers,
            'active_users' => $activeUsers,
            'inactive_users' => $inactiveUsers,
            'admin_count' => $adminCount,
            'operator_count' => $operatorCount,
            'supervisor_count' => $supervisorCount,
        ]);
    }
}
