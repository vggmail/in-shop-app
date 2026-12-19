<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PaymentAttempt extends Model {
    // hash_string and calculated_hash are old columns: they held the salt and are always empty now
    protected $fillable = [
        "order_id", "txnid", "mihpayid", "status", "amount", 
        "request_data", "response_data", "error_message"
    ];
    protected $casts = [
        "request_data" => "array",
        "response_data" => "array"
    ];
    public function order() { return $this->belongsTo(Order::class); }
}
