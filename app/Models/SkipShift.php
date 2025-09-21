<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SkipShift extends Model
{
    //
    use HasFactory;

    protected $fillable = [
        'user_id',
        'schedule_id',
        'today_date',
        'reason',
        'other_reason',
    ];
}
