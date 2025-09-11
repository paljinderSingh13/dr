<?php

namespace App\Models;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class DoctorSchedule extends Model
{
    protected $fillable = [
        'id','user_id', 'days', 'from_time', 'to_time'
    ];

     protected $appends = ['from','to'];

    public function user()
        {
            return $this->belongsTo(User::class);
        }

         public function getFromAttribute()
        {
            return Carbon::parse($this->from_time)->format('g:i A'); // e.g., 9:00 AM
        }

         public function getToAttribute()
        {
            return Carbon::parse($this->to_time)->format('g:i A'); // e.g., 9:00 AM
        }
}
