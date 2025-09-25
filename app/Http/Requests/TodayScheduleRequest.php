<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\TodaySchedule;

class TodayScheduleRequest extends FormRequest
{
    public function authorize()
    {
        // Add your authorization logic (e.g. check user is doctor/admin)
        return true;
    }

    public function rules()
    {
        return [
            //'user_id'    => ['required','integer','exists:users,id'],
            'schedule_id'=> ['nullable','integer','exists:doctor_schedules,id'],
            'from_time'  => ['required','date_format:H:i'],
            'to_time'    => ['required','date_format:H:i','after:from_time'],
            'mode'       => ['required','in:' . TodaySchedule::MODE_OVERRIDE . ',' . TodaySchedule::MODE_AD_HOC],
            'note'       => ['nullable','string','max:255'],
        ];
    }
}
