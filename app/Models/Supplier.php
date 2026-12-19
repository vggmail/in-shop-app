<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use LogsActivity;

    public const ACTIVE = 'Active';
    public const INACTIVE = 'Inactive';

    protected $fillable = ['name', 'contact_person', 'phone', 'address', 'gst_number', 'status'];

    public function invoices()
    {
        return $this->hasMany(SupplierInvoice::class)->orderByDesc('invoice_date')->orderByDesc('id');
    }

    /** Bills that count: not the cancelled ones. */
    public function validInvoices()
    {
        return $this->hasMany(SupplierInvoice::class)->where('status', '!=', SupplierInvoice::CANCELLED);
    }

    public function payments()
    {
        return $this->hasMany(SupplierPayment::class)->orderByDesc('paid_on')->orderByDesc('id');
    }
}
