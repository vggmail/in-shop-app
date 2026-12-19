<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Services\Suppliers\SupplierBilling;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function index()
    {
        $suppliers = Supplier::withSum('validInvoices as billed_total', 'total_amount')
            ->withSum('payments as paid_total', 'amount')
            ->orderBy('name')
            ->get();

        $totals = [
            'billed' => round((float) $suppliers->sum('billed_total'), 2),
            'paid' => round((float) $suppliers->sum('paid_total'), 2),
        ];
        $totals['outstanding'] = round($totals['billed'] - $totals['paid'], 2);

        return view('admin.suppliers.index', compact('suppliers', 'totals'));
    }

    public function store(Request $request)
    {
        Supplier::create($this->validated($request));

        return redirect()->route('suppliers.index')->with('success', 'Supplier added.');
    }

    public function show(Supplier $supplier, SupplierBilling $billing)
    {
        $supplier->load(['invoices', 'payments.invoice:id,invoice_number']);
        $summary = $billing->summary($supplier);

        return view('admin.suppliers.show', compact('supplier', 'summary'));
    }

    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($this->validated($request));

        return redirect()->back()->with('success', 'Supplier updated.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:1000',
            'gst_number' => 'nullable|string|max:20',
            'status' => 'required|in:Active,Inactive',
        ]);

        foreach (['contact_person', 'phone', 'address', 'gst_number'] as $field) {
            $data[$field] = filled($data[$field] ?? null) ? trim($data[$field]) : null;
        }

        return $data;
    }
}
