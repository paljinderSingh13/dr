<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\DoctorSchedule;
use App\Models\Appointment;
use Auth;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;


class DoctorScheduleController extends Controller
{
   public function upsertShift(Request $request)
{
    $doctorId = Auth::id();

    $data = $request->validate([
        'id' => 'nullable|integer',
        'day' => 'required|string',
        'from_time' => 'required|string',
        'to_time' => 'required|string',
    ]);

    // normalize times for DB (24-hour H:i:s)
    $from = date('H:i:s', strtotime($data['from_time']));
    $to = date('H:i:s', strtotime($data['to_time']));
    $day = $data['day'];

    DB::beginTransaction();
    try {
        if (!empty($data['id'])) {
            // update existing, but first check conflicts (optional)
            $shift = DoctorSchedule::where('id', $data['id'])->where('user_id', $doctorId)->first();

            if (!$shift) {
                DB::rollBack();
                return response()->json(['error' => 'Shift not found'], 404);
            }

            // check future appointments inside current shift (existing window)
            $now = Carbon::now();
            $hasFuture = Appointment::where('user_id', $doctorId)
                ->where('status', '!=', 'cancelled')
                ->where('appointment_time', '>=', $now)
                ->whereRaw("DAYNAME(appointment_time) = ?", [$shift->days])
                ->whereTime('appointment_time', '>=', $shift->from_time)
                ->whereTime('appointment_time', '<=', $shift->to_time)
                ->exists();

            if ($hasFuture) {
                // check whether new range still contains all those future appointments
                $conflict = Appointment::where('user_id', $doctorId)
                    ->where('status', '!=', 'cancelled')
                    ->where('appointment_time', '>=', $now)
                    ->whereRaw("DAYNAME(appointment_time) = ?", [$shift->days])
                    ->where(function($q) use ($from, $to) {
                        $q->whereTime('appointment_time', '<', $from)
                          ->orWhereTime('appointment_time', '>', $to);
                    })->exists();

                if ($conflict) {
                    DB::rollBack();
                    return response()->json([
                        'error' => 'Cannot modify shift — there are future appointments that would fall outside the new time range.'
                    ], 409);
                }
            }

            // assign directly to avoid MassAssignmentException
            $shift->from_time = $from;
            $shift->to_time = $to;
            $shift->save();

            DB::commit();

            // return fresh instance
            $shift->refresh();
             return redirect()->back()->with('success', 'Appointment created successfully.');
            // return response()->json(['message' => 'Shift updated', 'shift' => $shift]);
        } else {
            // create new shift WITHOUT mass-assignment
            $new = new DoctorSchedule();
            $new->user_id = $doctorId;
            $new->days = $day;
            $new->from_time = $from;
            $new->to_time = $to;
            $new->save();

            DB::commit();
           // return response()->json(['message' => 'Shift created', 'shift' => $new], 201);
            return redirect()->back()->with('success', 'Appointment created successfully.');
        }
    } catch (\Throwable $e) {
        DB::rollBack();
        \Log::error('upsertShift error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        // TEMPORARY: return the real error during development
        return response()->json(['error' => $e->getMessage()], 500);
    }
}



public function deleteShift(Request $request, $id)
{
    $shift = DoctorSchedule::where('id', $id)->first();
    if (!$shift) {
        return response()->json(['error' => 'Shift not found'], 404);
    }

    try {

        $today = now()->format('l'); // e.g., 'Friday'
        // If shift is NOT today: block delete if ANY appointment is linked (past/present/future)
        if ($shift->days !== $today) {
            $shift->delete();
            return response()->json(['message' => 'Shift deleted']);
        }

        $todayDate = now()->toDateString();
        $currentTime = now()->format('H:i:s');
        // Find the closest upcoming shift
        $current_shift = DoctorSchedule::where('id', $id)
            ->where('days', $today)
            ->where('to_time', '>', $currentTime)
            ->first();

            if($current_shift){
                $hasAny = Appointment::where('schedule_id', $shift->id)
                ->where('status', '!=', 'cancelled')
                ->exists();

                if ($hasAny) {
                    return response()->json([
                        'error' => 'Cannot delete shift — there are current or future appointments in this shift today 123.'
                    ], 409);
                }
            }

        // Safe to delete
        $shift->delete();
        return response()->json(['message' => 'Shift deleted']);
    } catch (\Throwable $e) {
        Log::error('deleteShift error: '.$e->getMessage()."\n".$e->getTraceAsString());
        return response()->json([
            'error' => 'Failed to delete shift',
            'exception' => $e->getMessage()
        ], 500);
    }
}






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
                    'id' =>  $entry->id,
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



            public function saveDay(Request $request, $day)
            {
                $doctorId = Auth::id();

                $request->validate([
                    'schedule' => 'required|array',
                    'schedule.*.from_time' => 'required|string',
                    'schedule.*.to_time' => 'required|string',
                    'schedule.*.id' => 'nullable|integer'
                ]);

                $incoming = collect($request->input('schedule', []))
                    ->map(function ($s) {
                        return [
                            'id' => $s['id'] ?? null,
                            // normalize to H:i:s for DB storage/comparison
                            'from_time' => date('H:i:s', strtotime($s['from_time'])),
                            'to_time'   => date('H:i:s', strtotime($s['to_time'])),
                        ];
                    });

                DB::beginTransaction();
                try {
                    // Get existing shifts for this doctor & day
                    $existing = DoctorSchedule::where('user_id', $doctorId)
                                ->where('days', $day)
                                ->get();

                    // Map existing by id
                    $existingById = $existing->keyBy('id');

                    // Track incoming ids
                    $incomingIds = $incoming->pluck('id')->filter()->all();

                    $warnings = [];

                    // 1) Upsert incoming entries (update if id present, otherwise create)
                    foreach ($incoming as $shift) {
                        if ($shift['id']) {
                            // update existing (if exists)
                            if (isset($existingById[$shift['id']])) {
                                $existingById[$shift['id']]->update([
                                    'from_time' => $shift['from_time'],
                                    'to_time' => $shift['to_time'],
                                ]);
                            } else {
                                // id not found (maybe deleted) -> create new to be safe
                                DoctorSchedule::create([
                                    'user_id' => $doctorId,
                                    'days' => $day,
                                    'from_time' => $shift['from_time'],
                                    'to_time' => $shift['to_time'],
                                ]);
                            }
                        } else {
                            // new shift
                            DoctorSchedule::create([
                                'user_id' => $doctorId,
                                'days' => $day,
                                'from_time' => $shift['from_time'],
                                'to_time' => $shift['to_time'],
                            ]);
                        }
                    }

                    // 2) Delete existing shifts that are not in incoming IDs (i.e. removed by doctor)
                    foreach ($existingById as $id => $row) {
                        if (!in_array($id, $incomingIds, true)) {
                            // check for future appointments that fall into this shift
                            $now = Carbon::now();

                            // Adapt query to your appointment storage:
                            // This assumes Appointment model has 'doctor_id' and 'appointment_datetime' (datetime).
                            $hasFuture = Appointment::where('doctor_id', $doctorId)
                                ->where('status', '!=', 'cancelled') // optional
                                ->where('appointment_datetime', '>=', $now)
                                ->whereRaw("DAYNAME(appointment_datetime) = ?", [$row->days])
                                ->whereTime('appointment_datetime', '>=', $row->from_time)
                                ->whereTime('appointment_datetime', '<=', $row->to_time)
                                ->exists();

                            if ($hasFuture) {
                                $warnings[] = "Skipped deleting {$row->days} {$row->from_time}-{$row->to_time} because there are future appointments.";
                                continue;
                            }

                            // safe to delete
                            $row->delete();
                        }
                    }

                    DB::commit();

                    return back()->with(['success' => 'Day schedule saved.', 'warnings' => $warnings]);

                } catch (\Throwable $e) {
                    DB::rollBack();
                    \Log::error('saveDay error: '.$e->getMessage());
                    return back()->with('error', 'Failed to save schedule.');
                }
            }

   
}
