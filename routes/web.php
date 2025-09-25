<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DelayController;
use App\Http\Controllers\Doctor\DoctorScheduleController;
use App\Http\Controllers\Doctor\AppointmentController;
use App\Http\Controllers\Doctor\PatientDetailController;
use App\Http\Controllers\SkipShiftController;
use App\Http\Controllers\TodayScheduleController;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;


Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

 Route::post('/patient-Detail', [PatientDetailController::class, 'store'])->name('patient.detail.store');
 Route::get('/patient-detail/{appointment_id}', [PatientDetailController::class, 'show'])
    ->name('patient.detail.show');

Route::put('/patient-detail/{patient}', [PatientDetailController::class, 'update'])->name('patient.detail.update');

Route::middleware('auth')->group(function () {




    Route::prefix('today-schedules')->group(function () {
    Route::get('/meta', [TodayScheduleController::class, 'index']);            // GET meta for a user/date
    Route::post('/',     [TodayScheduleController::class, 'store']);          // create/upsert (single or many)
    Route::put('/{id}',  [TodayScheduleController::class, 'update']);         // update row by id
    Route::delete('/{id}', [TodayScheduleController::class, 'destroy']);      // delete a row by id (undo skip / remove override / delete ad-hoc)
    Route::delete('/',   [TodayScheduleController::class, 'destroyAll']);     // optional: delete all for user/date when body empty
});

    // Route::get('/today-schedules/meta', [TodayScheduleController::class, 'index'])
    //  ->name('today-schedules.meta');
     


    // Route::get('/today-schedules', [TodayScheduleController::class, 'index'])
    //     ->name('today-schedules.index');

    // // Preview a single original schedule (used for showing "Preview — Original shifts")
    // Route::get('/today-schedules/preview/{schedule_id}', [TodayScheduleController::class, 'previewOriginalShift'])
    //     ->name('today-schedules.preview');

    // // CRUD for today's schedules (Add more / Change / Delete)
    // Route::post('/today-schedules', [TodayScheduleController::class, 'store'])
    //     ->name('today-schedules.store');

    // Route::put('/today-schedules/{todaySchedule}', [TodayScheduleController::class, 'update'])
    //     ->name('today-schedules.update');

    // Route::delete('/today-schedules/{todaySchedule}', [TodayScheduleController::class, 'destroy'])
    //     ->name('today-schedules.destroy');

    //     Route::get('/skip-shifts', [SkipShiftController::class, 'index'])->name('skip-shifts.index');
    //     Route::post('/skip-shifts', [SkipShiftController::class, 'store'])->name('skip_shifts.store');
    //     //Route::get('/skip-shifts/{skipShift}', [SkipShiftController::class, 'show'])->name('skip_shifts.show');
    //   // Route::put('/skip-shifts', [SkipShiftController::class, 'update']);

    // // NEW: delete group (unselect all)
    // Route::delete('/skip-shifts/{skipShift}', [SkipShiftController::class, 'destroy']);

     // Page (Inertia)
    Route::get('/delays', [DelayController::class, 'index'])->name('delays.index');

    // Create (form posts here via axios)
    Route::post('/delays', [DelayController::class, 'store'])->name('delays.store');

    // list page already: GET /delays -> DelayController@index
    Route::get('/delays/{id}/edit', [DelayController::class, 'edit'])->name('delays.edit');

    // update and delete endpoints (used by axios from the frontend)
    Route::put('/delays/{id}', [DelayController::class, 'update'])->name('delays.update');
    Route::delete('/delays/{id}', [DelayController::class, 'destroy'])->name('delays.destroy');


// Render Inertia Edit page and pass delayId so the page fetches via API
Route::get('/delays/{id}/edit', function ($id) {
return inertia('Delays/Edit', ['delayId' => $id]);
})->name('delays.edit');

Route::get('doctor-delays/preview', [DelayController::class, 'preview']);
Route::post('doctor-delays', [DelayController::class, 'store']);
Route::get('doctor-delays/{id}', [DelayController::class, 'show']);
Route::put('doctor-delays/{id}', [DelayController::class, 'update']);
Route::delete('doctor-delays/{id}', [DelayController::class, 'destroy']);


// Availability check used by patient booking UI
Route::get('doctor-delays/check', [DelayController::class, 'checkAvailability']);



Route::get('/doctor/delays', [DelayController::class, 'index'])->name('delays.index');

// Create delays
Route::post('/doctor/delays/full-day', [DelayController::class, 'storeFullDay']);
Route::post('/doctor/delays/pre-start', [DelayController::class, 'storePreStart'])->name('start.delay');
Route::post('/doctor/delays/mid-session', [DelayController::class, 'storeMidSession']);

// Optional: cancel a scheduled delay
Route::post('/doctor/delays/{id}/cancel', [DelayController::class, 'cancel']);

// schedule
// web.php or routes file
Route::post('/doctor/schedule/save-day/{day}', [DoctorScheduleController::class, 'saveDay'])->name('doctor.schedule.saveDay');

    Route::post('/doctor/schedule/shift', [DoctorScheduleController::class, 'upsertShift'])->name('doctor.schedule.shift.upsert');
    Route::delete('/doctor/schedule/shift/{id}', [DoctorScheduleController::class, 'deleteShift'])->name('doctor.schedule.shift.delete');

    Route::post('/appointments/{id}/cancel', [AppointmentController::class, 'cancel'])->name('appointments.cancel');

    Route::get('/doctor/{doctor}/shift/{shift}/appointments', [AppointmentController::class, 'drShiftAppointmnet'])->name('doctor.shift.appointments');

    Route::get('/fetch_appointment', [AppointmentController::class, 'fetch_appointment'])->name('fetch.appointment');
    Route::get('/appointment', [AppointmentController::class, 'getAppointment'])->name('dr.appointment');
    Route::post('/appointments', [AppointmentController::class, 'store'])->name('appointments.store');
    
    Route::get('/dr-appointment', [AppointmentController::class, 'drViewAppointment'])->name('dr.view.appointment');
    
    
    Route::get('/appointments/{id}/start', [AppointmentController::class, 'start'])->name('appointments.start');
    Route::post('/appointments/{id}/end', [AppointmentController::class, 'end'])->name('appointments.end');



    Route::get('/appointment_old', function () {
            return Inertia::render('AppointmentComponent');
        })->name('dr.appointments');
    Route::get('/doctor-schedule', [DoctorScheduleController::class, 'show'])->name('doctor.schedule');
    Route::post('/doctor-schedule', [DoctorScheduleController::class, 'store'])->name('doctor.schedule.store');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
