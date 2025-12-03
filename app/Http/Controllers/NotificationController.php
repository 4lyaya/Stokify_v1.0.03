<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    /**
     * Middleware
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        // Get filter parameters
        $type = $request->get('type');
        $read = $request->get('read');
        $search = $request->get('search');

        // Base query
        $query = $user->notifications();

        // Filter by type
        if ($type && $type !== 'all') {
            $query->where('type', 'like', '%' . str_replace('_', '', $type) . '%');
        }

        // Filter by read status
        if ($read === 'read') {
            $query->whereNotNull('read_at');
        } elseif ($read === 'unread') {
            $query->whereNull('read_at');
        }

        // Search in notification data
        if ($search) {
            $query->where('data', 'like', '%' . $search . '%');
        }

        // Order by latest
        $notifications = $query->latest()->paginate(20);

        // Count statistics
        $totalNotifications = $user->notifications()->count();
        $unreadNotifications = $user->unreadNotifications()->count();
        $readNotifications = $totalNotifications - $unreadNotifications;

        // Group notifications by type for filtering
        $notificationTypes = $user->notifications()
            ->select('type')
            ->distinct()
            ->get()
            ->map(function ($notification) {
                return [
                    'value' => class_basename($notification->type),
                    'label' => $this->getNotificationTypeLabel($notification->type),
                ];
            })
            ->prepend(['value' => 'all', 'label' => 'Semua Notifikasi']);

        if ($request->expectsJson()) {
            return response()->json([
                'notifications' => $notifications,
                'statistics' => [
                    'total' => $totalNotifications,
                    'unread' => $unreadNotifications,
                    'read' => $readNotifications,
                ],
            ]);
        }

        return view('notifications.index', compact('notifications', 'totalNotifications', 'unreadNotifications', 'readNotifications', 'notificationTypes'));
    }

    /**
     * Mark notification as read.
     */
    public function markAsRead(Request $request, $id = null)
    {
        $user = Auth::user();

        if ($id) {
            // Mark specific notification as read
            $notification = $user->notifications()->where('id', $id)->first();

            if ($notification && $notification->unread()) {
                $notification->markAsRead();

                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => true,
                        'message' => 'Notifikasi telah ditandai sebagai dibaca',
                        'notification' => $notification,
                    ]);
                }

                return back()->with('success', 'Notifikasi telah ditandai sebagai dibaca');
            }

            return response()->json(['error' => 'Notifikasi tidak ditemukan'], 404);
        } else {
            // Mark all notifications as read
            $user->unreadNotifications->markAsRead();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Semua notifikasi telah ditandai sebagai dibaca',
                    'count' => $user->unreadNotifications()->count(),
                ]);
            }

            return back()->with('success', 'Semua notifikasi telah ditandai sebagai dibaca');
        }
    }

    /**
     * Mark notification as unread.
     */
    public function markAsUnread(Request $request, $id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->where('id', $id)->first();

        if ($notification && $notification->read()) {
            $notification->update(['read_at' => null]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Notifikasi telah ditandai sebagai belum dibaca',
                    'notification' => $notification,
                ]);
            }

            return back()->with('success', 'Notifikasi telah ditandai sebagai belum dibaca');
        }

        return response()->json(['error' => 'Notifikasi tidak ditemukan'], 404);
    }

    /**
     * Delete a notification.
     */
    public function destroy(Request $request, $id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->where('id', $id)->first();

        if ($notification) {
            $notification->delete();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Notifikasi berhasil dihapus',
                ]);
            }

            return back()->with('success', 'Notifikasi berhasil dihapus');
        }

        return response()->json(['error' => 'Notifikasi tidak ditemukan'], 404);
    }

    /**
     * Delete all notifications.
     */
    public function destroyAll(Request $request)
    {
        $user = Auth::user();
        $type = $request->get('type');
        $readStatus = $request->get('read_status');

        $query = $user->notifications();

        if ($type && $type !== 'all') {
            $query->where('type', 'like', '%' . str_replace('_', '', $type) . '%');
        }

        if ($readStatus === 'read') {
            $query->whereNotNull('read_at');
        } elseif ($readStatus === 'unread') {
            $query->whereNull('read_at');
        }

        $count = $query->count();
        $query->delete();

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $count . ' notifikasi berhasil dihapus',
                'count' => $count,
            ]);
        }

        return back()->with('success', $count . ' notifikasi berhasil dihapus');
    }

    /**
     * Get notification details.
     */
    public function show(Request $request, $id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->where('id', $id)->first();

        if (!$notification) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'Notifikasi tidak ditemukan'], 404);
            }
            abort(404);
        }

        // Mark as read when viewing
        if ($notification->unread()) {
            $notification->markAsRead();
        }

        // Parse notification data
        $notificationData = $notification->data;
        $notificationType = class_basename($notification->type);

        if ($request->expectsJson()) {
            return response()->json([
                'notification' => $notification,
                'data' => $notificationData,
                'type' => $notificationType,
                'type_label' => $this->getNotificationTypeLabel($notification->type),
            ]);
        }

        return view('notifications.show', compact('notification', 'notificationData', 'notificationType'));
    }

    /**
     * Get unread notifications count (for navbar/badge).
     */
    public function unreadCount()
    {
        $count = Auth::user()->unreadNotifications()->count();

        return response()->json([
            'count' => $count,
        ]);
    }

    /**
     * Get latest notifications (for dropdown).
     */
    public function latest(Request $request)
    {
        $limit = $request->get('limit', 10);
        $notifications = Auth::user()->notifications()->latest()->take($limit)->get();

        return response()->json([
            'notifications' => $notifications,
        ]);
    }

    /**
     * Get notification statistics.
     */
    public function statistics()
    {
        $user = Auth::user();

        $total = $user->notifications()->count();
        $unread = $user->unreadNotifications()->count();
        $read = $total - $unread;

        // Group by type
        $byType = $user->notifications()
            ->select('type', \DB::raw('COUNT(*) as count'))
            ->groupBy('type')
            ->get()
            ->map(function ($item) {
                return [
                    'type' => class_basename($item->type),
                    'type_label' => $this->getNotificationTypeLabel($item->type),
                    'count' => $item->count,
                ];
            });

        // Group by day (last 30 days)
        $byDay = $user->notifications()
            ->where('created_at', '>=', now()->subDays(30))
            ->select(\DB::raw('DATE(created_at) as date'), \DB::raw('COUNT(*) as count'))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        return response()->json([
            'total' => $total,
            'unread' => $unread,
            'read' => $read,
            'unread_percentage' => $total > 0 ? round(($unread / $total) * 100, 2) : 0,
            'by_type' => $byType,
            'by_day' => $byDay,
        ]);
    }

    /**
     * Clear old notifications (older than 30 days).
     */
    public function clearOld(Request $request)
    {
        $days = $request->get('days', 30);
        $user = Auth::user();

        $count = $user->notifications()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        return response()->json([
            'success' => true,
            'message' => $count . ' notifikasi yang berusia lebih dari ' . $days . ' hari telah dihapus',
            'count' => $count,
        ]);
    }

    /**
     * Get notification type label.
     */
    private function getNotificationTypeLabel($type): string
    {
        $labels = [
            'ItemLowStockNotification' => 'Stok Hampir Habis',
            'ItemOutOfStockNotification' => 'Stok Habis',
            'StockAdjustmentNotification' => 'Penyesuaian Stok',
            'TransactionNotification' => 'Transaksi',
            'PurchaseOrderNotification' => 'Purchase Order',
            'SystemNotification' => 'Sistem',
            'AuditNotification' => 'Audit',
            'UserNotification' => 'Pengguna',
        ];

        $basename = class_basename($type);
        return $labels[$basename] ?? $basename;
    }

    /**
     * Subscribe to notification types.
     */
    public function subscribe(Request $request)
    {
        $user = Auth::user();
        $types = $request->get('types', []);

        // Store user notification preferences
        $user->notification_preferences = $types;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Preferensi notifikasi berhasil diperbarui',
            'preferences' => $types,
        ]);
    }

    /**
     * Get user notification preferences.
     */
    public function preferences()
    {
        $user = Auth::user();
        $preferences = $user->notification_preferences ?? [];

        // Available notification types
        $availableTypes = [
            'low_stock' => 'Stok Hampir Habis',
            'out_of_stock' => 'Stok Habis',
            'stock_adjustment' => 'Penyesuaian Stok',
            'transaction' => 'Transaksi',
            'purchase_order' => 'Purchase Order',
            'system' => 'Sistem',
            'audit' => 'Audit',
            'user' => 'Pengguna',
            'email' => 'Email Notifikasi',
            'push' => 'Push Notifikasi',
        ];

        return response()->json([
            'preferences' => $preferences,
            'available_types' => $availableTypes,
        ]);
    }

    /**
     * Test notification (for admin).
     */
    public function test(Request $request)
    {
        if (!Auth::user()->canManageInventory()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $type = $request->get('type', 'low_stock');
        $item = \App\Models\Item::first();

        if (!$item) {
            return response()->json(['error' => 'Tidak ada item untuk testing'], 404);
        }

        switch ($type) {
            case 'low_stock':
                Auth::user()->notify(new \App\Notifications\ItemLowStockNotification($item));
                break;
            case 'out_of_stock':
                Auth::user()->notify(new \App\Notifications\ItemOutOfStockNotification($item));
                break;
            default:
                return response()->json(['error' => 'Tipe notifikasi tidak valid'], 400);
        }

        return response()->json([
            'success' => true,
            'message' => 'Notifikasi test berhasil dikirim',
            'type' => $type,
        ]);
    }
}
