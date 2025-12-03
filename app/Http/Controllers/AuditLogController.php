<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class AuditLogController extends Controller
{
    /**
     * Middleware
     */
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin_gudang,supervisor');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = AuditLog::with('user')->latest();

        // Filter berdasarkan aksi
        if ($request->has('action') && $request->action != '') {
            $query->action($request->action);
        }

        // Filter berdasarkan model
        if ($request->has('model_type') && $request->model_type != '') {
            $query->modelType($request->model_type);
        }

        // Filter berdasarkan level
        if ($request->has('level') && $request->level != '') {
            $query->level($request->level);
        }

        // Filter berdasarkan user
        if ($request->has('user_id') && $request->user_id != '') {
            $query->byUser($request->user_id);
        }

        // Filter berdasarkan tanggal
        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        // Pencarian
        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $logs = $query->paginate(50);

        $users = User::where('status', 'active')->orderBy('name')->get();

        $actions = AuditLog::distinct('action')->pluck('action');
        $modelTypes = AuditLog::distinct('model_type')->whereNotNull('model_type')->pluck('model_type');

        $levels = [
            AuditLog::LEVEL_INFO => 'Info',
            AuditLog::LEVEL_WARNING => 'Peringatan',
            AuditLog::LEVEL_ERROR => 'Error',
            AuditLog::LEVEL_CRITICAL => 'Kritis',
        ];

        return view('audit-logs.index', compact('logs', 'users', 'actions', 'modelTypes', 'levels'));
    }

    /**
     * Display the specified resource.
     */
    public function show(AuditLog $auditLog)
    {
        $auditLog->load('user');

        return view('audit-logs.show', compact('auditLog'));
    }

    /**
     * Clear old audit logs.
     */
    public function clearOldLogs(Request $request)
    {
        if (!Auth::user()->canManageUsers()) {
            abort(403, 'Unauthorized action.');
        }

        $days = $request->get('days', 30);
        $cutoffDate = now()->subDays($days);

        $deleted = AuditLog::where('created_at', '<', $cutoffDate)->delete();

        // Log the cleanup
        AuditLog::logUserAction('cleanup_logs', Auth::user(), "Membersihkan {$deleted} log audit yang lebih lama dari {$days} hari");

        return back()->with('success', "Berhasil menghapus {$deleted} log audit yang lebih lama dari {$days} hari.");
    }

    /**
     * Export audit logs.
     */
    public function export(Request $request)
    {
        $query = AuditLog::with('user')->latest();

        // Apply filters
        if ($request->has('action') && $request->action != '') {
            $query->action($request->action);
        }

        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $logs = $query->get();

        // TODO: Implement export logic (Excel, PDF, etc.)

        return response()->json([
            'message' => 'Export feature to be implemented',
            'count' => $logs->count(),
        ]);
    }

    /**
     * Get audit log statistics.
     */
    public function statistics()
    {
        $total = AuditLog::count();
        $today = AuditLog::whereDate('created_at', today())->count();
        $errors = AuditLog::whereIn('level', [AuditLog::LEVEL_ERROR, AuditLog::LEVEL_CRITICAL])->count();

        $topActions = AuditLog::select('action', DB::raw('count(*) as count'))
            ->groupBy('action')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        $topUsers = AuditLog::select('user_id', DB::raw('count(*) as count'))
            ->whereNotNull('user_id')
            ->groupBy('user_id')
            ->orderByDesc('count')
            ->limit(10)
            ->with('user')
            ->get();

        $recentErrors = AuditLog::whereIn('level', [AuditLog::LEVEL_ERROR, AuditLog::LEVEL_CRITICAL])
            ->latest()
            ->limit(10)
            ->with('user')
            ->get();

        return response()->json([
            'total_logs' => $total,
            'today_logs' => $today,
            'error_logs' => $errors,
            'error_percentage' => $total > 0 ? round(($errors / $total) * 100, 2) : 0,
            'top_actions' => $topActions,
            'top_users' => $topUsers,
            'recent_errors' => $recentErrors,
        ]);
    }
}
