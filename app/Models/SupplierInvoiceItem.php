<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierInvoiceItem extends Model
{
    protected $fillable = ['supplier_invoice_id', 'ingredient_id', 'quantity', 'unit_price', 'line_total'];

    protected $casts = ['quantity' => 'float', 'unit_price' => 'float', 'line_total' => 'float'];

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }
}
