<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;
    protected $hidden = ["pin", "device_token"]; // never in a JSON answer
    protected $fillable = ["name", "phone", "email", "total_orders", "total_spending"];
    public function orders()
    {
        return $this->hasMany(Order::class);
    }
    public function addresses()
    {
        return $this->hasMany(CustomerAddress::class);
    }
}
