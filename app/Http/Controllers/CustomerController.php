<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CustomerController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('can:manage_customers')->except(['index', 'show']);
    }

    public function index(Request $request)
    {
        $query = Customer::with(['creator', 'updater'])
            ->latest();

        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        if ($request->has('type') && $request->type != '') {
            $query->where('type', $request->type);
        }

        if ($request->has('search') && $request->search != '') {
            $query->search($request->search);
        }

        $customers = $query->paginate(20);

        $types = [
            Customer::TYPE_INDIVIDUAL => 'Perorangan',
            Customer::TYPE_COMPANY => 'Perusahaan',
            Customer::TYPE_GOVERNMENT => 'Pemerintah',
        ];

        $statuses = [
            Customer::STATUS_ACTIVE => 'Aktif',
            Customer::STATUS_INACTIVE => 'Tidak Aktif',
            Customer::STATUS_BLACKLISTED => 'Diblacklist',
        ];

        return view('customers.index', compact('customers', 'types', 'statuses'));
    }

    public function create()
    {
        return view('customers.create');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'type' => 'required|in:' . implode(',', [
                Customer::TYPE_INDIVIDUAL,
                Customer::TYPE_COMPANY,
                Customer::TYPE_GOVERNMENT,
            ]),
            'email' => 'nullable|email|unique:customers,email',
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
            'status' => 'required|in:' . implode(',', [
                Customer::STATUS_ACTIVE,
                Customer::STATUS_INACTIVE,
                Customer::STATUS_BLACKLISTED,
            ]),
            'payment_terms' => 'required|in:' . implode(',', [
                Customer::PAYMENT_COD,
                Customer::PAYMENT_NET_7,
                Customer::PAYMENT_NET_15,
                Customer::PAYMENT_NET_30,
                Customer::PAYMENT_NET_60,
            ]),
            'credit_limit' => 'nullable|numeric|min:0',
            'current_balance' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $customer = Customer::create($request->all());

        return redirect()->route('customers.show', $customer)
            ->with('success', 'Customer berhasil ditambahkan');
    }

    public function show(Customer $customer)
    {
        $customer->load(['creator', 'updater', 'transactions' => function ($query) {
            $query->latest()->limit(10);
        }]);

        return view('customers.show', compact('customer'));
    }

    public function edit(Customer $customer)
    {
        return view('customers.edit', compact('customer'));
    }

    public function update(Request $request, Customer $customer)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'type' => 'required|in:' . implode(',', [
                Customer::TYPE_INDIVIDUAL,
                Customer::TYPE_COMPANY,
                Customer::TYPE_GOVERNMENT,
            ]),
            'email' => 'nullable|email|unique:customers,email,' . $customer->id,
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
            'status' => 'required|in:' . implode(',', [
                Customer::STATUS_ACTIVE,
                Customer::STATUS_INACTIVE,
                Customer::STATUS_BLACKLISTED,
            ]),
            'payment_terms' => 'required|in:' . implode(',', [
                Customer::PAYMENT_COD,
                Customer::PAYMENT_NET_7,
                Customer::PAYMENT_NET_15,
                Customer::PAYMENT_NET_30,
                Customer::PAYMENT_NET_60,
            ]),
            'credit_limit' => 'nullable|numeric|min:0',
            'current_balance' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        $customer->update($request->all());

        return redirect()->route('customers.show', $customer)
            ->with('success', 'Customer berhasil diperbarui');
    }

    public function destroy(Customer $customer)
    {
        // Check if customer has transactions
        if ($customer->transactions()->exists()) {
            return back()->with('error', 'Customer memiliki transaksi dan tidak dapat dihapus');
        }

        if ($customer->current_balance > 0) {
            return back()->with('error', 'Customer memiliki saldo dan tidak dapat dihapus');
        }

        $customer->delete();

        return redirect()->route('customers.index')
            ->with('success', 'Customer berhasil dihapus');
    }

    public function updateBalance(Request $request, Customer $customer)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric',
            'type' => 'required|in:increase,decrease,set',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $customer->updateBalance($request->amount, $request->type);

        // Add note
        if ($request->notes) {
            $customer->update([
                'notes' => $customer->notes . "\n[Saldo diupdate pada " . now()->format('d/m/Y') . "]: " . $request->notes
            ]);
        }

        return back()->with('success', 'Saldo customer berhasil diperbarui');
    }

    public function blacklist(Request $request, Customer $customer)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $customer->update([
            'status' => Customer::STATUS_BLACKLISTED,
            'notes' => $customer->notes . "\n[Diblacklist pada " . now()->format('d/m/Y') . "]: " . $request->reason,
        ]);

        return back()->with('success', 'Customer berhasil diblacklist');
    }

    public function activate(Request $request, Customer $customer)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $customer->update([
            'status' => Customer::STATUS_ACTIVE,
            'notes' => $customer->notes . "\n[Diaktifkan pada " . now()->format('d/m/Y') . "]" . ($request->reason ? ": " . $request->reason : ''),
        ]);

        return back()->with('success', 'Customer berhasil diaktifkan');
    }

    public function statistics()
    {
        $statistics = Customer::getStatistics();

        return response()->json($statistics);
    }

    public function getSelectOptions()
    {
        $options = Customer::getSelectOptions();

        return response()->json($options);
    }
}
