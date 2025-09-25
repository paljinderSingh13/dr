<?php

namespace App\Http\Controllers;

use App\Models\SkipShift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SkipShiftController extends Controller
{
    /**
     * Show — return a grouped representation for editing.
     *
     * We treat the provided $skipShift id as a representative row.
     * Then we return all rows sharing schedule_id + today_date (+ user_id)
     * as a single group, including `skip_selected` array for checkboxes.
     */
  public function update(Request $request, SkipShift $skipShift)
    {
        $userId = auth()->id();
        if (!$userId) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        // Make sure the authenticated user owns this skip representative
        if ($skipShift->user_id !== $userId) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        // Basic validation: skipSelected may be absent or empty (means delete)
        $data = $request->validate([
            'skipSelected'   => ['nullable','array'],
            'skipSelected.*' => ['integer'],
            'reason'         => ['nullable','string','max:50'],
            'other_reason'   => ['nullable','string','max:255'],
        ]);

        $skipSelected = $data['skipSelected'] ?? [];
        $reason = $data['reason'] ?? null;
        $otherReason = $data['other_reason'] ?? null;

        // If user provided schedule ids, require reason (can't save skips w/o reason)
        if (is_array($skipSelected) && count($skipSelected) > 0 && !$reason) {
            return response()->json(['message' => 'The reason field is required when selecting shifts.'], 422);
        }

        $scheduleId = $skipShift->schedule_id;
        $todayDate = $skipShift->today_date;

        DB::beginTransaction();
        try {
            // If no skipSelected provided (or empty) -> delete all skips for this user+date
            if (!is_array($skipSelected) || count($skipSelected) === 0) {
                SkipShift::where('user_id', $userId)
                    ->where('today_date', $todayDate)
                    ->delete();

                DB::commit();
                return response()->json([
                    'message' => 'All skip shifts removed for the date.',
                    'data' => []
                ], 200);
            }

            // Otherwise: replace the group
            // Delete existing rows for this user+date (we will insert new rows)
            SkipShift::where('user_id', $userId)
                ->where('today_date', $todayDate)
                ->delete();

            // Prepare insert rows (one row per schedule_id)
            $now = now()->toDateTimeString();
            $rows = [];
            foreach ($skipSelected as $sid) {
                $rows[] = [
                    'user_id'      => $userId,
                    'schedule_id'  => (int) $sid,
                    'today_date'   => $todayDate,
                    'reason'       => $reason,
                    'other_reason' => $reason === 'other' ? ($otherReason ?? null) : null,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ];
            }

            // Bulk insert
            SkipShift::insert($rows);

            // Return the newly saved rows
            $saved = SkipShift::where('user_id', $userId)
                ->where('today_date', $todayDate)
                ->whereIn('schedule_id', array_map('intval', $skipSelected))
                ->get();

            DB::commit();

            return response()->json([
                'message' => 'Skip shifts updated',
                'data' => $saved,
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::error('skip_shifts update error: '.$e->getMessage(), ['exception'=>$e]);
            return response()->json(['message' => 'Failed to update skip shifts'], 500);
        }
    }

    /**
     * Destroy: delete all skip rows for the same user and date as the given $skipShift.
     * URL: DELETE /skip-shifts/{skipShift}
     */
    public function destroy(SkipShift $skipShift)
    {
        $userId = auth()->id();
        if (!$userId) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        if ($skipShift->user_id !== $userId) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        try {
            $deleted = SkipShift::where('user_id', $userId)
                ->where('today_date', $skipShift->today_date)
                ->delete();

            return response()->json([
                'message' => 'All skips deleted for the date.',
                'deleted_count' => $deleted
            ], 200);
        } catch (\Throwable $e) {
            \Log::error('skip_shifts destroy error: '.$e->getMessage(), ['exception'=>$e]);
            return response()->json(['message' => 'Failed to delete skip shifts'], 500);
        }
    }



public function index(Request $request)
{
    // Use the authenticated user
    $userId = auth()->id();
    if (!$userId) {
        return response()->json(['message' => 'Unauthenticated'], 401);
    }

    // Default to today
    $today = now()->toDateString();

    // Query skips for this user + today
    $skips = SkipShift::where('user_id', $userId)
        ->where('today_date', $today)
        ->orderBy('schedule_id')
        ->get();

    return response()->json($skips);
}

    /**
     * Store — create one row per skipped shift.
     *
     * Expected payload:
     * {
     *   schedule_id: int,
     *   skipSelected: [0,1,2],    // array of shift indexes
     *   reason: 'personal'|'other'|...,
     *   other_reason: '...' (optional),
     *   today_date: 'YYYY-MM-DD' (optional)
     *   user_id: int (optional; defaults to auth user)
     * }
     */


    public function store(Request $request)
{
    // read raw input early (you were using $data before it existed)
    $input = $request->all();

    // If body is empty => treat as "remove all skips for today" (preserve previous behavior)
    $userId   = $input['user_id'] ?? auth()->id();
    $todayDate = $input['today_date'] ?? now()->toDateString();

    if (empty($input)) {
        SkipShift::where('user_id', $userId)
            ->where('today_date', $todayDate)
            ->delete();

        return response()->json([
            'message' => 'Skip shifts removed successfully'
        ], 201);
    }

    // Validate - allow either schedule_id (single) OR skipSelected (array)
    $validated = $request->validate([
        'schedule_id'     => ['required_without:skipSelected', 'integer'],
        'skipSelected'    => ['required_without:schedule_id', 'array', 'min:1'],
        'skipSelected.*'  => ['integer'],
        'reason'          => ['required', 'string', 'max:50'],
        'other_reason'    => ['nullable', 'string', 'max:255'],
        'today_date'      => ['nullable', 'date'],
        'user_id'         => ['nullable', 'integer'],
    ]);

    if (!$userId) {
        return response()->json(['message' => 'Unauthenticated'], 401);
    }

    // Normalize incoming schedule ids into an array
    $scheduleIds = [];
    if (!empty($validated['skipSelected']) && is_array($validated['skipSelected'])) {
        $scheduleIds = array_map('intval', $validated['skipSelected']);
    } elseif (!empty($validated['schedule_id'])) {
        $scheduleIds = [(int)$validated['schedule_id']];
    }

    if (empty($scheduleIds)) {
        return response()->json(['message' => 'No schedule id(s) provided'], 422);
    }

    // Reason handling (support case-insensitive 'other')
    $reasonRaw = $validated['reason'];
    $isOther = strcasecmp($reasonRaw, 'other') === 0;
    $otherText = $isOther ? ($validated['other_reason'] ?? null) : null;
    if ($isOther && empty(trim((string) $otherText))) {
        return response()->json(['message' => 'Please provide other_reason when reason is Other'], 422);
    }

    $todayDate = $validated['today_date'] ?? $todayDate;
    $now = now()->toDateTimeString();

    // Build rows for upsert
    $rows = [];
    foreach ($scheduleIds as $scheduleId) {
        $rows[] = [
            'user_id'      => $userId,
            'schedule_id'  => (int) $scheduleId,
            'today_date'   => $todayDate,
            'reason'       => $reasonRaw,
            'other_reason' => $isOther ? $otherText : null,
            'created_at'   => $now,
            'updated_at'   => $now,
        ];
    }

    DB::beginTransaction();
    try {
        // upsert by unique composite: user_id + schedule_id + today_date
        SkipShift::upsert(
            $rows,
            ['user_id', 'schedule_id', 'today_date'],
            ['reason', 'other_reason', 'updated_at']
        );

        // fetch saved skips for this user+date and these schedule_ids
        $saved = SkipShift::where('user_id', $userId)
            ->where('today_date', $todayDate)
            ->whereIn('schedule_id', $scheduleIds)
            ->get();

        DB::commit();

        return response()->json([
            'message' => 'Skip shifts saved successfully',
            'data'    => $saved,
        ], 201);
    } catch (\Throwable $e) {
        DB::rollBack();
        \Log::error('skip_shifts store error: '.$e->getMessage(), ['exception' => $e]);
        return response()->json(['message' => 'Failed to save skip shifts'], 500);
    }
}

//    public function store(Request $request)
//         {
            
//             $userId = $data['user_id'] ?? auth()->id();
//             $todayDate = $data['today_date'] ?? now()->toDateString();
//             if(empty($request->all())){
//                 SkipShift::where('user_id', $userId)
//                     ->where('today_date', $todayDate)
//                     ->delete();
//                 return response()->json([
//                     'message' => 'Skip shifts removed successfully'
                    
//                 ], 201);
//             }
//             SkipShift::where('user_id', $userId)
//                     ->where('today_date', $todayDate)
//                     ->delete();
//             $data = $request->validate([
//                 'skipSelected'   => ['required','array','min:1'],
//                 'skipSelected.*' => ['integer'],   // each value is a schedule_id
//                 'reason'         => ['required','string','max:50'],
//                 'other_reason'   => ['nullable','string','max:255'],
//                 'today_date'     => ['nullable','date'],
//                 'user_id'        => ['nullable','integer'],
//             ]);

//             if (!$userId) {
//                 return response()->json(['message' => 'Unauthenticated'], 401);
//             }

//             $now = now()->toDateTimeString();

//             $rows = [];
//             foreach ($data['skipSelected'] as $scheduleId) {
//                 $rows[] = [
//                     'user_id'      => $userId,
//                     'schedule_id'  => (int) $scheduleId,
//                     'today_date'   => $todayDate,
//                     'reason'       => $data['reason'],
//                     'other_reason' => $data['reason'] === 'other' ? ($data['other_reason'] ?? null) : null,
//                     'created_at'   => $now,
//                     'updated_at'   => $now,
//                 ];
//             }

//             DB::beginTransaction();
//             try {
//                 // insert or update if duplicate (unique: user_id + schedule_id + today_date)
//                 SkipShift::upsert(
//                     $rows,
//                     ['user_id','schedule_id','today_date'],
//                     ['reason','other_reason','updated_at']
//                 );

//                 // fetch all saved skips for this user+date
//                 $saved = SkipShift::where('user_id', $userId)
//                     ->where('today_date', $todayDate)
//                     ->whereIn('schedule_id', array_map('intval', $data['skipSelected']))
//                     ->get();

//                 DB::commit();

//                 return response()->json([
//                     'message' => 'Skip shifts saved successfully',
//                     'data'    => $saved,
//                 ], 201);

//             } catch (\Throwable $e) {
//                 DB::rollBack();
//                 \Log::error('skip_shifts store error: '.$e->getMessage(), ['exception' => $e]);
//                 return response()->json(['message' => 'Failed to save skip shifts'], 500);
//             }
//         }


    /**
     * Update — replace the group of skips for the schedule+date (identified by representative $skipShift).
     *
     * Expected payload similar to store:
     * {
     *   skipSelected: [0,2],
     *   reason: 'personal',
     *   other_reason: '...',
     *   primaryShiftIndex: 0 (optional)
     * }
     *
     * Behavior:
     * - find all rows with the same schedule_id + today_date + user_id as the $skipShift
     * - delete them (or update) and insert new rows based on payload (transactional)
     */
    
}
