<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctorDelay extends Model
{
    //
    protected $fillable = [
        'user_id', 'type', 'start_date', 'end_date', 'delay_minutes', 'effective_at', 'schedule_id', 'reason', 'status'
    ];

}
