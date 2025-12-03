<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SupplierController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage_inventory')->except(['index', 'show']);
    }

    public function index(Request $request)
    {
        $query = Supplier::with(['creator', 'updater'])
            ->withItemsCount()
            ->latest();

        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $suppliers = $query->paginate(20);

        return view('suppliers.index', compact('suppliers'));
    }

    public function create()
    {
        return view('suppliers.create');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:suppliers,email',
            'phone' => 'nullable|string|max:20',
            'contact_person' => 'nullable|string|max:100',
            'contact_phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:10',
            'website' => 'nullable|url',
            'tax_id' => 'nullable|string|max:50',
            'status' => 'required|in:active,inactive,blacklisted',
            'payment_terms' => 'required|in:cod,net_7,net_15,net_30,net_60',
            'notes' => 'nullable|string',
            'credit_limit' => 'nullable|numeric|min:0',
            'current_balance' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = $request->only([
            'name',
            'email',
            'phone',
            'contact_person',
            'contact_phone',
            'address',
            'city',
            'state',
            'country',
            'postal_code',
            'website',
            'tax_id',
            'status',
            'payment_terms',
            'notes',
            'credit_limit',
            'current_balance'
        ]);

        $supplier = Supplier::create($data);

        return redirect()->route('suppliers.show', $supplier)
            ->with('success', 'Supplier berhasil ditambahkan');
    }

    public function show(Supplier $supplier)
    {
        $supplier->load(['creator', 'updater']);

        return view('suppliers.show', compact('supplier'));
    }

    public function edit(Supplier $supplier)
    {
        return view('suppliers.edit', compact('supplier'));
    }

    public function update(Request $request, Supplier $supplier)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:suppliers,email,' . $supplier->id,
            'phone' => 'nullable|string|max:20',
            'contact_person' => 'nullable|string|max:100',
            'contact_phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:10',
            'website' => 'nullable|url',
            'tax_id' => 'nullable|string|max:50',
            'status' => 'required|in:active,inactive,blacklisted',
            'payment_terms' => 'required|in:cod,net_7,net_15,net_30,net_60',
            'notes' => 'nullable|string',
            'credit_limit' => 'nullable|numeric|min:0',
            'current_balance' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $data = $request->only([
            'name',
            'email',
            'phone',
            'contact_person',
            'contact_phone',
            'address',
            'city',
            'state',
            'country',
            'postal_code',
            'website',
            'tax_id',
            'status',
            'payment_terms',
            'notes',
            'credit_limit',
            'current_balance'
        ]);

        $supplier->update($data);

        return redirect()->route('suppliers.show', $supplier)
            ->with('success', 'Supplier berhasil diperbarui');
    }

    public function destroy(Supplier $supplier)
    {
        // Check if supplier can be deleted
        $validation = $supplier->canBeDeleted();

        if (!$validation['can_delete']) {
            return back()->with('error', implode(' ', $validation['errors']));
        }

        $supplier->delete();

        return redirect()->route('suppliers.index')
            ->with('success', 'Supplier berhasil dihapus');
    }

    public function updateBalance(Request $request, Supplier $supplier)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0',
            'type' => 'required|in:increase,decrease,set',
            'note' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $success = $supplier->updateBalance($request->amount, $request->type);

        if ($success) {
            // Add note
            if ($request->note) {
                $supplier->update([
                    'notes' => $supplier->notes . "\n[Saldo diupdate pada " . now()->format('d/m/Y') . "]: " . $request->note
                ]);
            }

            return back()->with('success', 'Saldo supplier berhasil diperbarui');
        }

        return back()->with('error', 'Gagal memperbarui saldo supplier');
    }

    public function blacklist(Request $request, Supplier $supplier)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $supplier->blacklist($request->reason);

        return back()->with('success', 'Supplier berhasil diblacklist');
    }

    public function activate(Request $request, Supplier $supplier)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $supplier->activate($request->reason);

        return back()->with('success', 'Supplier berhasil diaktifkan');
    }

    public function performance(Supplier $supplier)
    {
        $metrics = $supplier->getPerformanceMetrics();

        return view('suppliers.performance', compact('supplier', 'metrics'));
    }

    public function getSelectOptions()
    {
        $options = Supplier::getSelectOptions();

        return response()->json($options);
    }

    public function statistics()
    {
        $statistics = Supplier::getStatistics();

        return response()->json($statistics);
    }
}
