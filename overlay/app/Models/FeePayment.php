<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeePayment extends Model
{
    public const METHODS = [
        'cash' => 'Cash',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
        'rocket' => 'Rocket',
        'bank' => 'Bank',
    ];

    protected $guarded = [];
    protected $casts = ['paid_at' => 'datetime'];

    public function methodLabel(): string
    {
        return self::METHODS[strtolower((string) $this->method)] ?? ucfirst((string) $this->method);
    }

    public function invoice()
    {
        return $this->belongsTo(FeeInvoice::class, 'fee_invoice_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
