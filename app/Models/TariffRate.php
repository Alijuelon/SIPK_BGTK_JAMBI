<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TariffRate extends Model
{
    protected $guarded = [];

    protected $casts = [
        'amount' => 'float',
        'effective_from' => 'date',
        'effective_to' => 'date',
        'is_active' => 'boolean',
    ];
}
