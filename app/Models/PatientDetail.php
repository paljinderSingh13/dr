<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientDetail extends Model
{
    //

    protected $fillable = ['appointment_id', 'age', 'gender', 'weight', 'bp', 'fever', 'additional_info'];
    protected $casts = [
        'additional_info' => 'array', // Laravel will auto-json_encode/decode
    ];
}
