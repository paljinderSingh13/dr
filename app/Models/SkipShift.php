<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SkipShift extends Model
{
    //


    protected $fillable = [
        'user_id',
        'schedule_id',
        'shift_index',
        'today_date',
        'reason',
        'other_reason',
    ];

    // Optionally cast types
    protected $casts = [
        'today_date' => 'date',
        'shift_index' => 'integer',
    ];
}
