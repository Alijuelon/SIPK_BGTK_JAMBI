<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApplicationProfile extends Model
{
    protected $guarded = [];

    protected $hidden = ['nik_encrypted', 'account_encrypted', 'tax_id_encrypted'];

    protected $casts = [
        'nik_encrypted' => 'encrypted',
        'account_encrypted' => 'encrypted',
        'tax_id_encrypted' => 'encrypted',
    ];
}
