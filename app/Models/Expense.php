<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\LogsActivity;

class Expense extends Model {
    use LogsActivity, SoftDeletes;

    public function activityName(): ?string { return $this->category . ' ₹' . number_format((float) $this->amount, 2); }

    protected $fillable = ["category", "amount", "date", "description"];
}