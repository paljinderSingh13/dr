<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use App\Models\Appointment;
use App\Models\DoctorSchedule;
use App\Events\AppointmentStatusUpdated;

class AppointmentService
{
    /**
     * Rebase pending appointments for a doctor+schedule.
     *
     * @param int $doctorId
     * @param int|null $scheduleId
     * @param int $slotMinutes
     * @return bool
     */

     function live_shift($userId){
        $today = now()->format('l'); // e.g., 'Friday'
        $todayDate = now()->toDateString();
        $currentTime = now()->format('H:i:s');

        // Find the closest upcoming shift
        $shift = DoctorSchedule::where('user_id', $userId)
            ->where('days', $today)
            ->where('to_time', '>', $currentTime)
            ->orderBy('from_time', 'asc')
            ->first();
        return ($shift) ? $shift->id: null;
     }
    public function rebasePendingAppointments(int $doctorId, ?int $scheduleId = null, int $slotMinutes = null): bool
    {
        $slotMinutes = $slotMinutes ?? (int) config('appointments.slot_minutes', env('APPT_SLOT_MINUTES', 10));
        $today = now()->toDateString();
        $now = Carbon::now();

        return DB::transaction(function () use ($doctorId, $scheduleId, $slotMinutes, $today, $now) {
            $query = Appointment::where('user_id', $doctorId)
                ->whereDate('created_at', $today)
                ->where('status', 'pending');

            if ($scheduleId) {
                $query->where('schedule_id', $scheduleId);
            }else{
                $scheduleId = $this->live_shift($doctorId);
                 if ($scheduleId){
                     $query->where('schedule_id', $scheduleId);
                }
            }

            $pending = $query->orderBy('appointment_time', 'asc')->lockForUpdate()->get();

            if ($pending->isEmpty()) {
                return false;
            }

            $first = $pending->first();

            if (Carbon::parse($first->appointment_time)->gte($now)) {
                return false;
            }

            $t = $now->copy();
            $changed = false;

            foreach ($pending as $a) {
                if (Carbon::parse($a->appointment_time)->ne($t)) {
                    $a->appointment_time = $t;
                    $a->save();
                    $changed = true;
                }
                $t = $t->copy()->addMinutes($slotMinutes);
            }

            if ($changed) {
                event(new AppointmentStatusUpdated([
                    'action' => 'auto_rebase',
                    'doctorId' => $doctorId,
                    'scheduleId' => $scheduleId,
                    'status'=>"update_time",
                    'when' => $now->toIso8601String(),
                ], $doctorId));
            }

            return $changed;
        });
    }
}
