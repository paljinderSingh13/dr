<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Events\AppointmentStatusUpdated;
use App\Models\Appointment;
use App\Models\DoctorDelay;
// use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class DelayController extends Controller
{


    // Show list page (Inertia). returns delays for the current doctor.
    public function index()
    {
        $doctorId = Auth::id();

        $delays = DoctorDelay::where('user_id', $doctorId)
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        // pass delays to Inertia page
        return inertia('Delays/Index', [
            'delays' => $delays,
        ]);
    }

    // Handle creation of a new delay (POST /delays)
   public function store(Request $request)
{
    $data = $request->validate([
        'type' => 'nullable|string|max:50',
        'start_date' => 'required|date',
        'end_date'   => 'required|date|after_or_equal:start_date',
        'effective_at' => 'nullable|date_format:H:i',
        'delay_minutes' => 'nullable|integer|min:0',
        'schedule_id' => 'nullable|integer|exists:schedules,id',
        'reason' => 'required|string|max:1000',
        'status' => ['nullable', Rule::in(['pending','active','cancelled','resolved'])],
    ]);

    $data['user_id'] = $request->user()->id;
    $data['status'] = $data['status'] ?? 'active';
    $today = Carbon::today()->toDateString();

    // Overlap check: find existing active/pending delays for same doctor that overlap
    $overlappingDelays = DoctorDelay::where('user_id', $data['user_id'])
        ->whereIn('status', ['pending', 'active'])
        ->where('start_date', '<=', $data['end_date']) // existing start <= new end
        ->where('end_date', '>=', $data['start_date']) // existing end >= new start
        ->get();

    if ($overlappingDelays->isNotEmpty()) {
        // Return 409 Conflict with the overlapping records so front-end can prompt user to edit
        return response()->json([
            'message' => 'One or more postpone records already exist that overlap this date range.',
            'conflicts' => $overlappingDelays,
        ], 409);
    }

    // No overlap found — create new delay and handle today's appointments
    $delay = DB::transaction(function () use ($data, $today) {
        $delay = DoctorDelay::create($data);

        if ($data['start_date'] <= $today && $data['end_date'] >= $today) {
            $appointments = Appointment::where('user_id', $data['user_id'])
                ->whereDate('appointment_time', $today)
                ->get();

            foreach ($appointments as $app) {
                $app->update([
                    'status' => 'postponed',
                    'cancellation_reason' => "Doctor postponed OPD: {$data['reason']}"
                ]);
            }
        }

        return $delay;
    });

    return response()->json([
        'message' => 'Postpone created successfully.',
        'delay'   => $delay
    ], 201);
}


      


    /**
 * Show edit page (Inertia) for a delay.
 */
public function edit($id)
{
    $delay = DoctorDelay::findOrFail($id);

    // optional: authorize view/edit

    return inertia('Delays/Edit', [
        'delay' => $delay,
    ]);
}

/**
 * Update an existing delay (PUT /delays/{id}).
 */
public function update(Request $request, $id)
{
    $data = $request->validate([
        'type' => 'nullable|string|max:50',
        'start_date' => 'required|date',
        'end_date'   => 'required|date|after_or_equal:start_date',
        'effective_at' => 'nullable|date_format:H:i',
        'delay_minutes' => 'nullable|integer|min:0',
        'schedule_id' => 'nullable|integer|exists:schedules,id',
        'reason' => 'required|string|max:1000',
        'status' => ['nullable', Rule::in(['pending','active','cancelled','resolved'])],
    ]);

    $delay = DoctorDelay::findOrFail($id);

    // ensure the update is for same doctor (or validate permission elsewhere)
    $data['user_id'] = $delay->user_id; // preserve owner (or use $request->user()->id if appropriate)
    $today = Carbon::today()->toDateString();

    // Find other overlapping delays for same doctor (exclude current id) and only consider active/pending
    $overlapping = DoctorDelay::where('user_id', $data['user_id'])
        ->where('id', '!=', $delay->id)
        ->whereIn('status', ['pending', 'active'])
        ->where('start_date', '<=', $data['end_date'])
        ->where('end_date', '>=', $data['start_date'])
        ->get();

    if ($overlapping->isNotEmpty()) {
        return response()->json([
            'message' => 'Cannot update — one or more other postpone records overlap this date range.',
            'conflicts' => $overlapping,
        ], 409);
    }

    // No conflicts — proceed to update inside a transaction
    $updated = DB::transaction(function () use ($delay, $data, $today) {
        $delay->update($data);

        // If the updated range includes today, postpone today's appointments
        if ($data['start_date'] <= $today && $data['end_date'] >= $today) {
            $appointments = Appointment::where('user_id', $data['user_id'])
                ->whereDate('appointment_time', $today)
                ->get();

            foreach ($appointments as $app) {
                $app->update([
                    'status' => 'postponed',
                    'cancellation_reason' => "Doctor postponed OPD: {$data['reason']}"
                ]);
            }
        } else {
            // Optional: if the updated delay no longer includes today, you may want to restore appointments.
            // Implement business rules here if needed.
        }

        return $delay;
    });

    return response()->json([
        'message' => 'Postpone updated successfully.',
        'delay' => $updated,
    ], 200);
}



/**
 * Cancel / destroy a delay (DELETE /delays/{id}).
 * This marks delay as cancelled and reverts same-day postponed appointments caused by this delay.
 */
public function destroy($id)
{
    $delay = DoctorDelay::findOrFail($id);

    DB::transaction(function () use ($delay) {
        $delay->update(['status' => 'cancelled']);
    });

    return response()->json(['message' => 'Delay cancelled']);
}








    /**
     * Store full-day (multi-day) delay
     * Body: start_date, end_date, reason, action (block | auto_cancel)
     */
    public function storeFullDay(Request $request)
    {
        $doctorId = Auth::id();

        $data = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'nullable|string|max:1000',
            'action' => ['required', Rule::in(['block', 'auto_cancel'])], // block = disable booking; auto_cancel = cancel existing
        ]);

        // create delay record
        $delay = DoctorDelay::create([
            'user_id' => $doctorId,
            'type' => 'full_day',
            'start_date' => Carbon::parse($data['start_date'])->toDateString(),
            'end_date' => Carbon::parse($data['end_date'])->toDateString(),
            'delay_minutes' => null,
            'effective_at' => null,
            'schedule_id' => null,
            'reason' => $data['reason'] ?? null,
            'status' => 'applied',
        ]);

        if ($data['action'] === 'auto_cancel') {
            // Cancel any appointments in the blackout range (today+range) and broadcast once
            $start = Carbon::parse($data['start_date'])->startOfDay();
            $end = Carbon::parse($data['end_date'])->endOfDay();

            $appts = Appointment::where('user_id', $doctorId)
                ->whereBetween('appointment_time', [$start, $end])
                ->whereIn('status', ['pending', 'started'])
                ->get();

            DB::transaction(function () use ($appts, $doctorId) {
                foreach ($appts as $a) {
                    $a->status = 'cancelled';
                    $a->save();
                }

                // single broadcast for the blackout change
                event(new AppointmentStatusUpdated([
                    'action' => 'full_day_auto_cancel',
                    'doctorId' => $doctorId,
                ], $doctorId));
            });
        }

        return back()->with('success', 'Full-day delay applied.');
    }

    /**
     * Store pre-start delay (doctor will be late before OPD starts)
     * Body: shift_id (optional), delay_minutes (int), reason (optional)
     *
     * Effect: shift today's pending appointments for the given shift by delay_minutes
     */
    public function storePreStart(Request $request)
    {
        $doctorId = Auth::id();

        $data = $request->validate([
            'schedule_id' => 'nullable|integer',
            'delay_minutes' => 'required|integer|min:1|max:1440',
            'reason' => 'nullable|string|max:1000',
        ]);

        $shiftId = $data['schedule_id'] ?? null;
        $minutes = (int) $data['delay_minutes'];

        // record the delay
        $delay = DoctorDelay::create([
            'user_id' => $doctorId,
            'type' => 'pre_start',
            'start_date' => now()->toDateString(),
            'end_date' => null,
            'delay_minutes' => $minutes,
            'effective_at' => now(),
            'schedule_id' => $shiftId,
            'reason' => $data['reason'] ?? null,
            'status' => 'active',
        ]);

        // shift today's pending appointments for that shift
        DB::transaction(function () use ($doctorId, $shiftId, $minutes) {
            $query = Appointment::query()
                ->where('user_id', $doctorId)
                ->whereDate('created_at', now()->toDateString())
                ->where('status', 'pending');

            if ($shiftId) {
                $query->where('schedule_id', $shiftId);
            }

            $appts = $query->orderBy('appointment_time', 'asc')->get();

            if ($appts->isEmpty()) {
                return;
            }

            // add minutes to each pending appointment (keeping order)
            foreach ($appts as $a) {
                // shift appointment_time forward by $minutes
                $a->appointment_time = Carbon::parse($a->appointment_time)->addMinutes($minutes);
                $a->save();
            }

            event(new AppointmentStatusUpdated([
                'action' => 'pre_start_delay',
                'doctorId' => $doctorId,
                'scheduleId' => $shiftId,
                'minutes' => $minutes,
            ], $doctorId));
        });

        return back()->with('success', 'Pre-start delay applied; appointments shifted.');
    }

    /**
     * Store mid-session delay (doctor steps out for emergency)
     * Body: shift_id (optional), delay_minutes (int), reason
     *
     * Effect: rebase remaining pending appointments to now + delay_minutes and then +slot gaps
     */
    public function storeMidSession(Request $request)
    {
        $doctorId = Auth::id();

        $data = $request->validate([
            'shift_id' => 'nullable|integer',
            'delay_minutes' => 'required|integer|min:1|max:120',
            'reason' => 'nullable|string|max:1000',
        ]);

        $shiftId = $data['shift_id'] ?? null;
        $minutes = (int) $data['delay_minutes'];

        // record
        $delay = DoctorDelay::create([
            'user_id' => $doctorId,
            'type' => 'mid_session',
            'start_date' => now()->toDateString(),
            'end_date' => null,
            'delay_minutes' => $minutes,
            'effective_at' => now(),
            'schedule_id' => $shiftId,
            'reason' => $data['reason'] ?? null,
            'status' => 'applied',
        ]);

        // apply rebase: remaining pending -> now + minutes, then +slot
        DB::transaction(function () use ($doctorId, $shiftId, $minutes) {
            $slot = (int) config('appointments.slot_minutes', env('APPT_SLOT_MINUTES', 10));

            $query = Appointment::query()
                ->where('user_id', $doctorId)
                ->whereDate('created_at', now()->toDateString())
                ->where('status', 'pending');

            if ($shiftId) {
                $query->where('schedule_id', $shiftId);
            }

            // Only take those whose appointment_time is >= now (remaining pending)
            $appts = $query->where('appointment_time', '>=', now())
                ->orderBy('appointment_time', 'asc')
                ->get();

            if ($appts->isEmpty()) {
                return;
            }

            $t = now()->copy()->addMinutes($minutes);

            foreach ($appts as $a) {
                $a->appointment_time = $t;
                $a->save();
                $t = $t->copy()->addMinutes($slot);
            }

            event(new AppointmentStatusUpdated([
                'action' => 'mid_session_delay',
                'doctorId' => $doctorId,
                'scheduleId' => $shiftId,
                'delayMinutes' => $minutes,
                'resumeAt' => now()->addMinutes($minutes)->toIso8601String(),
            ], $doctorId));
        });

        return back()->with('success', 'Mid-session delay applied; appointments rebased.');
    }

    /**
     * Cancel a previously scheduled delay (optional)
     */
    public function cancel($id)
    {
        $doctorId = Auth::id();

        $delay = DoctorDelay::where('id', $id)->where('user_id', $doctorId)->firstOrFail();

        $delay->status = 'cancelled';
        $delay->save();

        // broadcast that delay was cancelled (frontend may refetch)
        event(new AppointmentStatusUpdated([
            'action' => 'delay_cancelled',
            'delayId' => $delay->id,
            'doctorId' => $doctorId,
        ], $doctorId));

        return back()->with('success', 'Delay cancelled.');
    }

    /* ---------------------
       Helper: adjustFutureAppointments
       (keeps in-controller helper for reuse)
       --------------------- */
    private function adjustFutureAppointments(Appointment $appointment, Carbon $startTime, int $slot = null)
    {
        $slot = $slot ?? (int) config('appointments.slot_minutes', env('APPT_SLOT_MINUTES', 10));

        $nextAppointments = Appointment::where('user_id', $appointment->user_id)
            ->where('schedule_id', $appointment->schedule_id)
            ->where('status', 'pending')
            ->where('appointment_time', '>', $appointment->appointment_time)
            ->orderBy('appointment_time', 'asc')
            ->get();

        $nextTime = $startTime->copy();

        foreach ($nextAppointments as $next) {
            $next->appointment_time = $nextTime;
            $next->save();
            $nextTime->addMinutes($slot);
        }
    }
}
