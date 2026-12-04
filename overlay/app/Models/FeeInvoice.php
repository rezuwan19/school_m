<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeeInvoice extends Model
{
    protected $guarded = [];
    protected $casts = ['due_date' => 'date:Y-m-d'];

    public function typeLabel(): string
    {
        return \App\Services\Fees\FeeType::label($this->fee_type);
    }

    public function enrollment()
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function payments()
    {
        return $this->hasMany(FeePayment::class);
    }

    public function waivers()
    {
        return $this->hasMany(FeeWaiver::class);
    }
}
