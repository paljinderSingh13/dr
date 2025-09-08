<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\DoctorSchedule;
use Auth;
use Inertia\Inertia;

class DoctorScheduleController extends Controller
{

     public function show()
        {
            $rawSchedules = DoctorSchedule::where('user_id', Auth::id())
                ->orderBy('days')
                ->orderBy('from_time')
                ->get()
                ->groupBy('days');

           $formatted = [];

        foreach ($rawSchedules as $day => $entries) {
            $formatted[$day] = $entries->map(function ($entry) {
                return [
                    'from' => \Carbon\Carbon::createFromFormat('H:i:s', $entry->from_time)->format('h:i A'),
                    'to' => \Carbon\Carbon::createFromFormat('H:i:s', $entry->to_time)->format('h:i A'),
                ];
            });
        }

        return Inertia::render('Schedule/Schedule', [
            'savedSchedules' => $formatted
        ]);
        }

    public function store(Request $request)
    {
        
        dd($request->all());
        // $request->validate([
        //     'schedule' => 'required|array',
        //     'schedule.*.day' => 'required|string',
        //     'schedule.*.from_time' => 'required|date_format:h:i K',
        //     'schedule.*.to_time' => 'required|date_format:h:i K',
        // ]);

        $doctorId = Auth::id(); // or pass doctor_id if admin

        // Optional: delete previous entries
        DoctorSchedule::where('user_id', $doctorId)->delete();

        foreach ($request->schedule as $shift) {
            DoctorSchedule::create([
                'user_id' => $doctorId,
                'days' => $shift['day'],
                'from_time' => date('H:i:s', strtotime($shift['from_time'])),
                'to_time' => date('H:i:s', strtotime($shift['to_time'])),
            ]);
        }

        return redirect()->back()->with('success', 'Schedule saved successfully.');
    }
   
}
