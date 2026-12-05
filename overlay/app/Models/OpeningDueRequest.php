<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpeningDueRequest extends Model
{
    protected $guarded = [];

    protected $casts = [
        'estimated_amount' => 'decimal:2',
        'accountant_verified_amount' => 'decimal:2',
        'accountant_submitted_at' => 'datetime',
        'head_reviewed_at' => 'datetime',
    ];

    public const STATUSES = [
        'pending_accountant' => 'Pending Accountant Check',
        'pending_head' => 'Pending Head Sir Approval',
        'changes_requested' => 'Changes Requested by Head Sir',
        'approved' => 'Approved & Invoiced',
    ];

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment()
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function accountant()
    {
        return $this->belongsTo(User::class, 'accountant_id');
    }

    public function headReviewer()
    {
        return $this->belongsTo(User::class, 'head_reviewed_by');
    }

    public function feeInvoice()
    {
        return $this->belongsTo(FeeInvoice::class);
    }
}
