<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\DoctorSchedule;
use App\Models\Appointment;
use App\Models\DoctorDelay;
use Carbon\Carbon;
use Auth;
use App\Events\AppointmentCreated;
use App\Events\AppointmentStatusUpdated;
use App\Services\AppointmentService;

class AppointmentController extends Controller
{
     protected $service;

    public function __construct(AppointmentService $service)
    {
        $this->service = $service;
    }

     // End Appointment
    public function end($id)
    {
        $appointment = Appointment::findOrFail($id);

        $appointment->status = 'completed';
        $appointment->save();

        // 🔑 Adjust future appointments
        $this->adjustFutureAppointments($appointment, Carbon::now());

        // Single broadcast
        event(new AppointmentStatusUpdated([
            'action' => 'end',
            'id' => $appointment->id,
            'status' => $appointment->status,
            'doctorId' => $appointment->user_id,
        ], $appointment->user_id));

        return response()->json([
            'success' => true,
            'message' => 'Appointment ended & future appointments updated',
        ]);
    }

    // Cancel Appointment
    public function cancel($id)
    {
        $appointment = Appointment::findOrFail($id);

        $appointment->status = 'cancelled';
        $appointment->save();

        // 🔑 Adjust future appointments (start from cancelled slot time)
       // $this->adjustFutureAppointments($appointment, Carbon::parse($appointment->appointment_time));
        $this->service->rebasePendingAppointments(Auth()->id(), $appointment->schedule_id);

        // Single broadcast
        event(new AppointmentStatusUpdated([
            'action' => 'cancel',
            'id' => $appointment->id,
            'doctorId' => $appointment->user_id,
        ], $appointment->user_id));

        return response()->json([
            'success' => true,
            'status' => $appointment->status,
            'message' => 'Appointment cancelled successfully',
        ]);
    }

    /**
     * 🔧 Shared method to shift all future appointments by 10 min gaps.
     */
    private function adjustFutureAppointments(Appointment $appointment, Carbon $startTime)
    {
        $todayDate = now()->toDateString();

        $nextAppointments = Appointment::where('user_id', $appointment->user_id)
            ->whereDate('created_at', $todayDate)
            ->where('schedule_id', $appointment->schedule_id)
            ->where('status', 'pending')
           // ->where('appointment_time', '>', $appointment->appointment_time)
            //->orderBy('appointment_time', 'asc')
            ->get();

        $nextTime = $startTime;

        foreach ($nextAppointments as $next) {
            $next->appointment_time = $nextTime;
            $next->save();

            $nextTime->addMinutes(10);
        }
    }


    public function drShiftAppointmnet($doctor, $shift){
        $data = Appointment::where('user_id', $doctor)
            ->where('schedule_id', $shift)
            ->whereDate('created_at', now()->toDateString()) ->get();
            //->orderBy('appointment_time')
            return $data;

    }
    // Start Appointment
    public function start($id)
    {

        $appointment = Appointment::findOrFail($id);

        // Only update status to started
        $appointment->status = 'started';
        $appointment->save();

         event(new AppointmentStatusUpdated([
                    'id' => $appointment->id,
                    'patient_name' => $appointment->patient_name,
                    'time' => $appointment->appointment_time->format('H:i:s'),
                    'status' => $appointment->status,
                    'token' => $appointment->token,
                    'formatted_time' => $appointment->appointment_time->format('g:i A'),
                ],  $appointment->user_id));

        return response()->json([
            'success' => true,
            'message' => 'Appointment started successfully'
        ]);
    }

    

   

    public function drViewAppointment()
    {
        $userId = Auth::id();
        $today = now()->format('l'); // e.g., 'Friday'
        $todayDate = now()->toDateString();
        $currentTime = now()->format('H:i:s');

        // Find the closest upcoming shift
        $shift = DoctorSchedule::where('user_id', $userId)
            ->where('days', $today)
            ->where('to_time', '>', $currentTime)
            ->orderBy('from_time', 'asc')
            ->first();

        $appointments = [];
        if ($shift) {

             $this->service->rebasePendingAppointments($userId, $shift->id);

            $appointments = Appointment::whereDate('created_at', $todayDate)
                ->where([
                    'user_id' => $userId,
                    'schedule_id' => $shift->id
                ])
                ->get();
        }

        return Inertia::render('Appointment/DrAppointment', [
            'appointments' => $appointments,
            'shift' => $shift
        ]);
    }

    protected function getTodayPostponesForDoctor(int $userId)
    {
        $todayDate = Carbon::today()->toDateString();

        // statuses that should be treated as blocking (adjust if your app differs)
        $activeStatuses = ['pending', 'active', 'applied'];

        $postpones = DoctorDelay::where('user_id', $userId)
            ->whereIn('status', $activeStatuses)
            ->whereDate('start_date', '<=', $todayDate)
            ->whereDate('end_date', '>=', $todayDate)
            ->orderByDesc('id')
            ->get();

        return $postpones;
    }

public function getAppointment()
{
    $userId = Auth::id();
    $today = now()->format('l');
    $todayDate = now()->toDateString();

    // --- Use the helper to check for postpones covering today ---
    $postponesToday = $this->getTodayPostponesForDoctor($userId);

    if ($postponesToday->isNotEmpty()) {
        // Render the postpone page in-place (no extra route needed)
        return Inertia::render('Appointment/PostponeToday', [
            'postpones' => $postponesToday,
            'today'     => $todayDate,
        ]);
    }


    $this->service->rebasePendingAppointments($userId);

    // today's shifts 'id', `user_id`, `days`, `from_time`, `to_time`
    $shifts = DoctorSchedule::select('id', 'user_id', 'days', 'from_time', 'to_time')->where('user_id', $userId)
                ->where('days', $today)
                ->orderBy('from_time','asc')
                ->get()
                ->map(function ($shift) use ($userId, $todayDate) {
                    // find applied pre_start delay for this shift today
                    $delay = \App\Models\DoctorDelay::where('user_id', $userId)
                        ->where('schedule_id', $shift->id)
                        ->where('type', 'pre_start')
                        ->where('status', 'active')
                        ->whereDate('start_date', $todayDate)
                        ->orderByDesc('id')
                        ->first();

                    // append delay info to shift
                    $shift->delay_minutes = $delay?->delay_minutes ?? 0;

                    if ($delay) {
                        $shiftStart = \Carbon\Carbon::parse($shift->from_time);
                        $shift->new_start_time = $shiftStart->copy()->addMinutes($delay->delay_minutes)->format('g:i A');
                        $shift->delay_msg = " $delay->reason Shift delayed by {$delay->delay_minutes} mins. New start: {$shift->new_start_time} ";
                    } else {
                        $shift->new_start_time = \Carbon\Carbon::parse($shift->from_time)->format('g:i A');
                        $shift->delay_msg = null;
                    }

                    return $shift;
                });

                //dd($shifts);

    // today's appointments
    $appointments = Appointment::with('shift')
        ->whereDate('created_at', $todayDate)
        ->where('user_id', $userId)
        ->get();

    return Inertia::render('Appointment/Appointment', [
        'shifts' => $shifts,
        'appointments' => $appointments,
    ]);
}


   public function fetch_appointment(){
        $userId = Auth::id();
        $todayDate = now()->toDateString();
        $appointments = Appointment::with('shift')
            ->whereDate('created_at', $todayDate)
            ->where('user_id', $userId)
            ->get();
        return $appointments;
   }

    public function store(Request $request)
        {
               //dd(Auth()->id());
            $request->validate([
                'patient_name' => 'required|string|max:255',
                'mobile' => 'required|string|regex:/^[0-9]{10,12}$/',
                'appointment_time' => 'required',
                'schedule_id' => 'required',
            ]);
            $lastAppointment = Appointment::where('schedule_id', $request->schedule_id)
                                ->where('user_id', auth()->id())
                                ->whereDate('created_at', Carbon::today())
                                ->orderBy('appointment_time', 'desc')
                                ->first();
            // If no previous appointment, use shift's from_time
            if (!$lastAppointment) {
                $schedule = DoctorSchedule::findOrFail($request->schedule_id);

                // Check if there is an applied pre_start delay for this schedule today
                $delay_minutes = \App\Models\DoctorDelay::where('user_id', auth()->id())
                    ->where('schedule_id', $request->schedule_id)
                    ->where('type', 'pre_start')
                    ->where('status', 'active')
                    ->whereDate('start_date', \Carbon\Carbon::today())
                    ->orderByDesc('id') // latest delay
                    ->value('delay_minutes'); // ✅ only latest, not sum

                $shiftStart = \Carbon\Carbon::parse($schedule->from_time);

                if ($delay_minutes) {
                    // if delay exists, add delay_minutes
                    $nextAppointmentTime = $shiftStart->copy()->addMinutes($delay_minutes);
                } else {
                    // normal shift start
                    $nextAppointmentTime = $shiftStart;
                }
            } else {
                $nextAppointmentTime = Carbon::parse($lastAppointment->appointment_time)->addMinutes(10);
            }

            // Generate token for queueing
           $token = Appointment::where('schedule_id', $request->schedule_id)->where('user_id', auth()->id())
                                                                            ->whereDate('created_at', Carbon::today())
                                                                            ->count() + 1;
            $appointment = Appointment::create([
                'user_id' => Auth()->id(),
                'patient_name' => $request->patient_name,
                'mobile' => $request->mobile,
                'appointment_time' => $nextAppointmentTime,
                'status' => 'pending',
                'token' => $token,
                'schedule_id' => $request->schedule_id,
            ]);

              $this->service->rebasePendingAppointments(Auth()->id(), $request->schedule_id);

            event(new AppointmentCreated([
                    'id' => $appointment->id,
                    'patient_name' => $appointment->patient_name,
                    'time' => $appointment->appointment_time->format('H:i:s'),
                    'status' => $appointment->status,
                    'token' => $appointment->token,
                    'formatted_time' => $appointment->appointment_time->format('g:i A'),
                ],  $appointment->user_id));


            return redirect()->back()->with('success', 'Appointment created successfully.');
        }
}
