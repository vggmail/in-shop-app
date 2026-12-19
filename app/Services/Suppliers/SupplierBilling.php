<?php

namespace App\Services\Suppliers;

use App\Models\Ingredient;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoiceItem;
use App\Models\SupplierPayment;
use App\Services\Inventory\StockLedger;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Purchase bills and the payments against them. A bill puts its lines into stock
 * (through StockLedger) in the same transaction, so stock and bills never disagree.
 * Money is kept in decimal(15,2): line totals are rounded to paise, and a payment can
 * never be more than what is due on the bill.
 */
class SupplierBilling
{
    public function __construct(private StockLedger $stock)
    {
    }

    /**
     * @param  array{invoice_number: string, invoice_date: string, tax_amount?: ?float, additional_charges?: ?float, notes?: ?string, lines: array<int, array{ingredient_id: int, quantity: float|string, unit_price: float|string}>}  $data
     */
    public function createInvoice(Supplier $supplier, array $data): SupplierInvoice
    {
        if ($supplier->status !== Supplier::ACTIVE) {
            throw new RuntimeException("{$supplier->name} is inactive. Make it active to add a bill.");
        }

        $number = trim($data['invoice_number']);
        $lines = collect($data['lines'])->map(function ($line) {
            $quantity = round((float) $line['quantity'], 3);
            $price = round((float) $line['unit_price'], 2);
            if ($quantity <= 0) {
                throw new RuntimeException('Every line needs a quantity more than zero.');
            }

            return [
                'ingredient_id' => (int) $line['ingredient_id'],
                'quantity' => $quantity,
                'unit_price' => $price,
                'line_total' => round($quantity * $price, 2),
            ];
        });

        if ($lines->isEmpty()) {
            throw new RuntimeException('Add at least one item to the bill.');
        }

        $subtotal = round($lines->sum('line_total'), 2);
        $tax = round((float) ($data['tax_amount'] ?? 0), 2);
        $charges = round((float) ($data['additional_charges'] ?? 0), 2);

        return DB::transaction(function () use ($supplier, $data, $number, $lines, $subtotal, $tax, $charges) {
            Supplier::whereKey($supplier->id)->lockForUpdate()->first(); // a double click: one bill after the other
            $exists = SupplierInvoice::where('supplier_id', $supplier->id)->where('invoice_number', $number)->exists();
            if ($exists) {
                throw new RuntimeException("{$supplier->name} already has a bill numbered {$number}.");
            }

            $invoice = SupplierInvoice::create([
                'supplier_id' => $supplier->id,
                'invoice_number' => $number,
                'invoice_date' => $data['invoice_date'],
                'subtotal' => $subtotal,
                'tax_amount' => $tax,
                'additional_charges' => $charges,
                'total_amount' => round($subtotal + $tax + $charges, 2),
                'paid_amount' => 0,
                'status' => $this->statusFor(round($subtotal + $tax + $charges, 2), 0), // a free bill has nothing to pay
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            foreach ($lines as $line) {
                $ingredient = Ingredient::whereKey($line['ingredient_id'])->firstOrFail();
                SupplierInvoiceItem::create(['supplier_invoice_id' => $invoice->id] + $line);
                $this->stock->stockIn($ingredient, $line['quantity'], "Bill {$number} from {$supplier->name}");
            }

            return $invoice->load('items');
        });
    }

    /** Records a payment against a bill. Refuses more than is due. */
    public function pay(SupplierInvoice $invoice, float $amount, string $method, ?string $reference = null, ?string $note = null, ?string $paidOn = null): SupplierPayment
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new RuntimeException('The payment must be more than zero.');
        }

        return DB::transaction(function () use ($invoice, $amount, $method, $reference, $note, $paidOn) {
            $locked = SupplierInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $due = round((float) $locked->total_amount - (float) $locked->paid_amount, 2);
            if ($locked->status === SupplierInvoice::CANCELLED) {
                throw new RuntimeException('This bill was cancelled.');
            }
            if ($due <= 0) {
                throw new RuntimeException('This bill is already paid.');
            }
            if ($amount > $due) {
                throw new RuntimeException('Only '.number_format($due, 2).' is due on this bill.');
            }

            $payment = SupplierPayment::create([
                'supplier_id' => $locked->supplier_id,
                'supplier_invoice_id' => $locked->id,
                'amount' => $amount,
                'paid_on' => $paidOn ?? now()->toDateString(),
                'method' => $method,
                'reference' => $reference ?: null,
                'note' => $note ?: null,
                'created_by' => auth()->id(),
            ]);

            $paid = round((float) $locked->paid_amount + $amount, 2);
            $locked->update(['paid_amount' => $paid, 'status' => $this->statusFor((float) $locked->total_amount, $paid)]);

            return $payment;
        });
    }

    /** Takes out a payment that was entered by mistake. The bill is due again by that amount. */
    public function removePayment(SupplierPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $bill = SupplierInvoice::whereKey($payment->supplier_invoice_id)->lockForUpdate()->firstOrFail();
            $payment = SupplierPayment::whereKey($payment->id)->firstOrFail(); // gone already: nothing to take out twice
            $payment->delete();
            $paid = round($bill->paid_amount - $payment->amount, 2);
            $bill->update(['paid_amount' => $paid, 'status' => $this->statusFor($bill->total_amount, $paid)]);
        });
    }

    /** Cancels a bill that was entered by mistake: its items go out of stock again and its number is free. */
    public function cancelInvoice(SupplierInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $bill = SupplierInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($bill->status === SupplierInvoice::CANCELLED) {
                throw new RuntimeException('This bill was cancelled already.');
            }
            if ($bill->paid_amount > 0) {
                throw new RuntimeException('This bill has payments. Remove them first, then cancel the bill.');
            }

            foreach ($bill->items as $line) {
                $this->stock->takeBack($line->ingredient, $line->quantity, "Bill {$bill->invoice_number} cancelled");
            }
            $bill->update(['status' => SupplierInvoice::CANCELLED, 'invoice_number' => "{$bill->invoice_number} (cancelled {$bill->id})"]);
        });
    }

    public function statusFor(float $total, float $paid): string
    {
        if ($paid >= $total) {
            return SupplierInvoice::PAID;
        }

        return $paid > 0 ? SupplierInvoice::PARTLY_PAID : SupplierInvoice::UNPAID;
    }

    /** @return array{billed: float, paid: float, outstanding: float} */
    public function summary(Supplier $supplier): array
    {
        $billed = round((float) $supplier->validInvoices()->sum('total_amount'), 2);
        $paid = round((float) SupplierPayment::where('supplier_id', $supplier->id)->sum('amount'), 2);

        return ['billed' => $billed, 'paid' => $paid, 'outstanding' => round($billed - $paid, 2)];
    }
}
