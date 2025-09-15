<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Events\AppointmentStatusUpdated;
use App\Models\Appointment;
use App\Models\DoctorDelay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DelayController extends Controller
{
    //
    /**
     * Show list / form for delays (Inertia or blade)
     */
    public function index()
    {
        $doctorId = Auth::id();

        // load today's delays for the doctor and recent ones
        $delays = DoctorDelay::where('user_id', $doctorId)
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        // You probably use Inertia – adjust as needed
        return inertia('Delays/Index', [
            'delays' => $delays,
        ]);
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
            'status' => 'applied',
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
