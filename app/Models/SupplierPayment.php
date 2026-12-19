<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SupplierPayment extends Model
{
    use LogsActivity, SoftDeletes;

    public const METHODS = ['Cash', 'Bank transfer', 'UPI', 'Cheque', 'Card'];

    protected $fillable = ['supplier_id', 'supplier_invoice_id', 'amount', 'paid_on', 'method', 'reference', 'note', 'created_by'];

    protected $casts = ['amount' => 'float', 'paid_on' => 'date'];

    public function activityName(): ?string
    {
        return '₹'.number_format($this->amount, 2).' for bill '.$this->invoice()->value('invoice_number');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function invoice()
    {
        return $this->belongsTo(SupplierInvoice::class, 'supplier_invoice_id');
    }
}
