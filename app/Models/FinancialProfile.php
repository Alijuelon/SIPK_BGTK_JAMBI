<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinancialProfile extends Model
{
    protected $guarded = [];

    protected $hidden = ['account_number_encrypted', 'npwp_encrypted'];

    protected $casts = [
        'account_number_encrypted' => 'encrypted',
        'npwp_encrypted' => 'encrypted',
        'verified_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public static function mask(?string $raw, int $visibleTail = 4): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $clean = preg_replace('/\s+/', '', trim($raw)) ?? '';
        $len = strlen($clean);
        if ($len <= $visibleTail) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', max(4, $len - $visibleTail)).substr($clean, -$visibleTail);
    }
}
