<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    use LogsActivity;

    protected $fillable = ['date', 'name'];

    protected $casts = ['date' => 'date:Y-m-d'];

    public function activityName(): ?string
    {
        return $this->name.', '.$this->date->format('d M Y');
    }
}
