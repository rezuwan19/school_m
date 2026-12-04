<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Exam extends Model
{
    protected $guarded = [];
    protected $casts = [
        'is_visible' => 'boolean',
        'target_class_ids' => 'array',
        'exam_fee' => 'decimal:2',
        'fee_due_date' => 'date:Y-m-d',
    ];

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** এই পরীক্ষা নির্দিষ্ট ক্লাসের জন্য কি না (খালি হলে সব ক্লাসের জন্য প্রযোজ্য)। */
    public function appliesToClass(int $schoolClassId): bool
    {
        $ids = array_map('intval', $this->target_class_ids ?? []);

        return $ids === [] || in_array($schoolClassId, $ids, true);
    }
}
