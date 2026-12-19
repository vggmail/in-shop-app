<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/** A purchase bill from a supplier. Its lines put stock in; payments reduce what is due. */
class SupplierInvoice extends Model
{
    use LogsActivity;

    public const UNPAID = 'Unpaid';
    public const PARTLY_PAID = 'Partly paid';
    public const PAID = 'Paid';
    public const CANCELLED = 'Cancelled';

    protected $fillable = [
        'supplier_id', 'invoice_number', 'invoice_date', 'subtotal', 'tax_amount', 'additional_charges',
        'total_amount', 'paid_amount', 'status', 'notes', 'created_by',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'subtotal' => 'float',
        'tax_amount' => 'float',
        'additional_charges' => 'float',
        'total_amount' => 'float',
        'paid_amount' => 'float',
    ];

    public function activityName(): ?string
    {
        return $this->invoice_number.' ('.$this->supplier()->value('name').')';
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items()
    {
        return $this->hasMany(SupplierInvoiceItem::class)->with('ingredient:id,name,unit');
    }

    public function payments()
    {
        return $this->hasMany(SupplierPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function getDueAmountAttribute(): float
    {
        return $this->status === self::CANCELLED ? 0.0 : round($this->total_amount - $this->paid_amount, 2);
    }

    public function getBadgeAttribute(): string
    {
        return [self::PAID => 'bg-success', self::PARTLY_PAID => 'bg-warning text-dark', self::CANCELLED => 'bg-secondary'][$this->status] ?? 'bg-danger';
    }
}
