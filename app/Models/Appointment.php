<?php

namespace App\Models;
use Carbon\Carbon;

use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    //
    protected $fillable = [
        'user_id',
        'patient_name',
        'mobile',
        'appointment_time',
        'status',
        'token',
        'schedule_id',
        
    ];

    protected $appends = ['formatted_time'];

    protected $casts = [
        'appointment_time' => 'datetime',
    ];

    // Relationships
    public function doctor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function shift()
    {
        return $this->belongsTo(DoctorSchedule::class); // if shift table exists
    }

    public function getFormattedTimeAttribute()
        {
            return Carbon::parse($this->appointment_time)->format('g:i A'); // e.g., 9:00 AM
        }
}
