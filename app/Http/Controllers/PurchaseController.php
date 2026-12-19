<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Services\Suppliers\SupplierBilling;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PurchaseController extends Controller
{
    public function index(Request $request)
    {
        $invoices = SupplierInvoice::with('supplier:id,name')
            ->when($request->filled('supplier'), fn ($q) => $q->where('supplier_id', (int) $request->supplier))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderByDesc('invoice_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();
        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);

        return view('admin.purchases.index', compact('invoices', 'suppliers'));
    }

    public function create()
    {
        $suppliers = Supplier::where('status', Supplier::ACTIVE)->orderBy('name')->get(['id', 'name']);
        $ingredients = Ingredient::orderBy('name')->get(['id', 'name', 'unit', 'cost_per_unit']);

        return view('admin.purchases.create', compact('suppliers', 'ingredients'));
    }

    public function store(Request $request, SupplierBilling $billing)
    {
        // Blank rows (no ingredient chosen) are ignored, so the form can keep an empty row.
        $request->merge(['lines' => array_values(array_filter((array) $request->input('lines'), fn ($line) => is_array($line) && ! empty($line['ingredient_id'])))]);

        $validated = $request->validate([
            'supplier_id' => 'required|integer|exists:suppliers,id',
            'invoice_number' => 'required|string|max:100',
            'invoice_date' => 'required|date|before_or_equal:today',
            'tax_amount' => 'nullable|numeric|min:0|max:99999999',
            'additional_charges' => 'nullable|numeric|min:0|max:99999999',
            'notes' => 'nullable|string|max:1000',
            'lines' => 'required|array|min:1|max:100',
            'lines.*.ingredient_id' => ['required', 'integer', Rule::exists('ingredients', 'id')->whereNull('deleted_at')],
            'lines.*.quantity' => 'required|numeric|min:0.001|max:999999',
            'lines.*.unit_price' => 'required|numeric|min:0|max:9999999',
        ], [
            'lines.required' => 'Add at least one item to the bill.',
            'lines.min' => 'Add at least one item to the bill.',
        ]);

        $supplier = Supplier::findOrFail($validated['supplier_id']);

        try {
            $invoice = $billing->createInvoice($supplier, $validated);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['invoice_number' => $e->getMessage()]);
        }

        return redirect()->route('purchases.show', $invoice->id)->with('success', 'Bill saved and stock added.');
    }

    public function show(SupplierInvoice $purchase)
    {
        $purchase->load(['supplier', 'items', 'payments']);

        return view('admin.purchases.show', ['invoice' => $purchase]);
    }

    public function pay(Request $request, SupplierInvoice $purchase, SupplierBilling $billing)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:99999999',
            'paid_on' => 'required|date|before_or_equal:today',
            'method' => 'required|in:'.implode(',', SupplierPayment::METHODS),
            'reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:255',
        ]);

        try {
            $billing->pay($purchase, (float) $validated['amount'], $validated['method'], $validated['reference'] ?? null, $validated['note'] ?? null, $validated['paid_on']);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Payment recorded.');
    }

    public function removePayment(SupplierInvoice $purchase, int $payment, SupplierBilling $billing)
    {
        $billing->removePayment(SupplierPayment::where('supplier_invoice_id', $purchase->id)->findOrFail($payment));

        return redirect()->back()->with('success', 'Payment removed. The amount is due again.');
    }

    public function cancel(SupplierInvoice $purchase, SupplierBilling $billing)
    {
        try {
            $billing->cancelInvoice($purchase);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Bill cancelled. Its items were taken out of stock.');
    }
}
