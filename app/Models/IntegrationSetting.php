<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationSetting extends Model
{
    protected $fillable = ['provider', 'manual_mode', 'credentials', 'last_test_status', 'last_tested_at'];

    protected $casts = ['manual_mode' => 'boolean', 'credentials' => 'encrypted:array', 'last_tested_at' => 'datetime'];
}
