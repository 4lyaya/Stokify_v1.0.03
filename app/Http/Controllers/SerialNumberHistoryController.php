<?php

namespace App\Http\Controllers;

use App\Models\SerialNumberHistory;
use App\Models\SerialNumber;
use Illuminate\Http\Request;

class SerialNumberHistoryController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:view_reports');
    }

    public function index(Request $request)
    {
        $query = SerialNumberHistory::with(['serialNumber', 'serialNumber.item', 'transaction', 'fromLocation', 'toLocation', 'creator'])
            ->latest();

        if ($request->has('serial_number_id') && $request->serial_number_id != '') {
            $query->where('serial_number_id', $request->serial_number_id);
        }

        if ($request->has('action') && $request->action != '') {
            $query->where('action', $request->action);
        }

        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $histories = $query->paginate(20);

        $serialNumbers = SerialNumber::with('item')->orderBy('serial_number')->get();

        $actions = [
            SerialNumberHistory::ACTION_CREATED => 'Dibuat',
            SerialNumberHistory::ACTION_ALLOCATED => 'Dialokasikan',
            SerialNumberHistory::ACTION_SOLD => 'Terjual',
            SerialNumberHistory::ACTION_RETURNED => 'Dikembalikan',
            SerialNumberHistory::ACTION_DAMAGED => 'Rusak',
            SerialNumberHistory::ACTION_LOST => 'Hilang',
            SerialNumberHistory::ACTION_EXPIRED => 'Kadaluarsa',
            SerialNumberHistory::ACTION_RESERVED => 'Dipesan',
            SerialNumberHistory::ACTION_LOCATION_CHANGED => 'Pindah Lokasi',
            SerialNumberHistory::ACTION_STATUS_CHANGED => 'Status Berubah',
            SerialNumberHistory::ACTION_WARRANTY_UPDATED => 'Garansi Diperbarui',
            SerialNumberHistory::ACTION_SPECIFICATION_UPDATED => 'Spesifikasi Diperbarui',
            SerialNumberHistory::ACTION_TRANSFERRED => 'Ditransfer',
            SerialNumberHistory::ACTION_INSPECTED => 'Diinspeksi',
            SerialNumberHistory::ACTION_REPAIRED => 'Diperbaiki',
            SerialNumberHistory::ACTION_DISPOSED => 'Dibuang',
        ];

        return view('serial-number-histories.index', compact('histories', 'serialNumbers', 'actions'));
    }

    public function show(SerialNumberHistory $serialNumberHistory)
    {
        $serialNumberHistory->load([
            'serialNumber',
            'serialNumber.item',
            'transaction',
            'fromLocation',
            'toLocation',
            'creator'
        ]);

        return view('serial-number-histories.show', compact('serialNumberHistory'));
    }

    public function serialHistory(SerialNumber $serialNumber)
    {
        $histories = $serialNumber->histories()
            ->with(['transaction', 'fromLocation', 'toLocation', 'creator'])
            ->latest()
            ->paginate(20);

        return view('serial-number-histories.serial-history', compact('serialNumber', 'histories'));
    }

    public function statistics(Request $request)
    {
        $startDate = $request->get('start_date', now()->subMonth()->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->format('Y-m-d'));

        $statistics = SerialNumberHistory::getStatistics($startDate, $endDate);

        if ($request->expectsJson()) {
            return response()->json($statistics);
        }

        return view('serial-number-histories.statistics', compact('statistics', 'startDate', 'endDate'));
    }

    public function export(Request $request)
    {
        $query = SerialNumberHistory::with(['serialNumber', 'serialNumber.item', 'transaction', 'creator'])
            ->latest();

        // Apply filters
        if ($request->has('start_date') && $request->start_date != '') {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date') && $request->end_date != '') {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $histories = $query->get();

        // TODO: Implement export logic (Excel, PDF, etc.)

        return response()->json([
            'message' => 'Export feature to be implemented',
            'count' => $histories->count(),
        ]);
    }
}
