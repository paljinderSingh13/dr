<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\TodaySchedule; // Eloquent model for today_schedules
use Illuminate\Validation\Rule;

class TodayScheduleController extends Controller
{
    /**
     * Return today meta (overrides, skips, ad_hocs) for a user + date.
     */
    public function index(Request $request)
    {
        $userId = $request->query('user_id') ?? auth()->id();
        $date   = $request->query('date') ?? now()->format('Y-m-d');

        $rows = TodaySchedule::where('user_id', $userId)
            ->whereDate('today_date', $date)
            ->get();

        return response()->json(['today_schedules' => $rows], 200);
    }

    /**
     * Store (create/upsert) rows for today.
     * Accepts single schedule_id OR schedule_ids[].
     * mode: 'override'|'skip'|'ad_hoc'
     */
    public function store(Request $request)
{
    $input = $request->all();
    $userId = $input['user_id'] ?? auth()->id();
    $todayDate = $input['today_date'] ?? now()->toDateString();

    // If request body empty -> delete all for this user+date (existing behavior)
    if (empty($input)) {
        TodaySchedule::where('user_id', $userId)
            ->where('today_date', $todayDate)
            ->delete();

        return response()->json(['message' => 'Today schedules removed successfully'], 200);
    }

    // Relaxed validation: do not force schedule_id presence here because ad_hoc uses schedule_id = null
    $validated = $request->validate([
        // allow schedule_id to be present and nullable (integer when not null)
        'schedule_id'     => ['sometimes','nullable','integer'],
        // allow schedule_ids array when provided
        'schedule_ids'    => ['sometimes','nullable','array','min:1'],
        'schedule_ids.*'  => ['integer'],
        'mode'            => ['sometimes', Rule::in(['override','ad_hoc','skip'])],
        'from_time'       => ['sometimes','nullable','date_format:H:i'],
        'to_time'         => ['sometimes','nullable','date_format:H:i'],
        'reason'          => ['sometimes','nullable','string','max:50'],
        'other_reason'    => ['sometimes','nullable','string','max:255'],
        'note'            => ['sometimes','nullable','string','max:255'],
        'today_date'      => ['sometimes','nullable','date'],
        'user_id'         => ['sometimes','nullable','integer'],
    ]);

    if (!$userId) {
        return response()->json(['message' => 'Unauthenticated'], 401);
    }

    // Normalize schedule ids
    $scheduleIds = [];

    // If schedule_ids provided and non-empty, use them
    if (!empty($validated['schedule_ids']) && is_array($validated['schedule_ids'])) {
        $scheduleIds = array_map('intval', $validated['schedule_ids']);
    } elseif (array_key_exists('schedule_id', $validated)) {
        // schedule_id may be null intentionally for ad_hoc
        // keep as-is (null allowed)
        $scheduleIds = [$validated['schedule_id']]; // could be [null]
    } else {
        // not provided at all
        $scheduleIds = [];
    }

    // If no schedule ids provided, ensure mode === 'ad_hoc' so we know it's an ad-hoc create
    $mode = $validated['mode'] ?? null;
    $hasScheduleIds = count($scheduleIds) > 0;

    if (!$hasScheduleIds) {
        // If no ids and mode not explicitly ad_hoc, error
        if ($mode !== 'ad_hoc') {
            return response()->json([
                'message' => 'Either provide schedule_id / schedule_ids, or set mode to "ad_hoc".'
            ], 422);
        }
        // for ad_hoc, represent it as a single null schedule_id entry
        $scheduleIds = [null];
    }

    // Determine mode if not provided
    if (!$mode) {
        if (!empty($validated['from_time']) || !empty($validated['to_time'])) {
            // if times present with schedule ids -> override, otherwise ad_hoc already handled above
            $mode = in_array(null, $scheduleIds, true) ? 'ad_hoc' : 'override';
        } else {
            // fallback
            $mode = in_array(null, $scheduleIds, true) ? 'ad_hoc' : 'skip';
        }
    }

    // Validate other_reason presence if reason is 'Other' (case-insensitive)
    $reasonRaw = $validated['reason'] ?? null;
    $isOther = $reasonRaw && strcasecmp($reasonRaw, 'other') === 0;
    $otherText = $isOther ? ($validated['other_reason'] ?? null) : null;
    if ($isOther && empty(trim((string)$otherText))) {
        return response()->json(['message' => 'Please provide other_reason when reason is Other'], 422);
    }

    $todayDate = $validated['today_date'] ?? $todayDate;
    $now = now()->toDateTimeString();

    // Build rows for upsert. For ad_hoc with schedule_id==null keep schedule_id null.
    $rows = [];
    foreach ($scheduleIds as $sid) {
        $rows[] = [
            'user_id'      => $userId,
            'schedule_id'  => $sid,                 // can be NULL for ad_hoc
            'today_date'   => $todayDate,
            'from_time'    => $validated['from_time'] ?? null,
            'to_time'      => $validated['to_time'] ?? null,
            'mode'         => $mode,
            'note'         => $validated['note'] ?? null,
            'reason'       => $mode === 'skip' ? $reasonRaw : null,
            'other_reason' => $mode === 'skip' ? $otherText : null,
            'created_at'   => $now,
            'updated_at'   => $now,
        ];
    }

    DB::beginTransaction();
    try {
        // Upsert by unique composite (need unique index on these columns)
        TodaySchedule::upsert(
            $rows,
            ['user_id', 'schedule_id', 'today_date'],
            ['from_time','to_time','mode','note','reason','other_reason','updated_at']
        );

        // Fetch saved rows for returning to client. For schedule_id === null (ad_hoc) return the rows for this user/date and mode ad_hoc
        $query = TodaySchedule::where('user_id', $userId)
            ->where('today_date', $todayDate);

        // if we created specific scheduleIds, filter; if ad_hoc and schedule_id null, return ad_hoc rows
        if (!empty($scheduleIds) && !(count($scheduleIds) === 1 && is_null($scheduleIds[0]))) {
            $filteredIds = array_values(array_filter($scheduleIds, fn($x) => !is_null($x)));
            if (!empty($filteredIds)) {
                $query->whereIn('schedule_id', $filteredIds);
            }
        } elseif (count($scheduleIds) === 1 && is_null($scheduleIds[0])) {
            $query->whereNull('schedule_id')->where('mode', 'ad_hoc');
        }

        $saved = $query->get();

        DB::commit();

        return response()->json(['message' => 'Saved', 'data' => $saved], 201);
    } catch (\Throwable $e) {
        DB::rollBack();
        \Log::error('today_schedules store error: '.$e->getMessage(), ['exception' => $e]);
        return response()->json(['message' => 'Failed to save today schedule'], 500);
    }
}


    /**
     * Update a specific today_schedules row by ID.
     * Useful for editing times, notes, reason.
     */
    public function update(Request $request, $id)
    {
        $row = TodaySchedule::find($id);
        if (!$row) return response()->json(['message' => 'Not found'], 404);

        $validated = $request->validate([
            'from_time'     => ['nullable','date_format:H:i'],
            'to_time'       => ['nullable','date_format:H:i'],
            'mode'          => ['nullable', Rule::in(['override','ad_hoc','skip'])],
            'reason'        => ['nullable','string','max:50'],
            'other_reason'  => ['nullable','string','max:255'],
            'note'          => ['nullable','string','max:255'],
        ]);

        // if reason == Other require other_reason
        if (isset($validated['reason']) && strcasecmp($validated['reason'],'other') === 0) {
            if (empty(trim((string)($validated['other_reason'] ?? '')))) {
                return response()->json(['message' => 'Please provide other_reason when reason is Other'], 422);
            }
        }

        $row->fill([
            'from_time'    => $validated['from_time'] ?? $row->from_time,
            'to_time'      => $validated['to_time'] ?? $row->to_time,
            'mode'         => $validated['mode'] ?? $row->mode,
            'reason'       => $validated['reason'] ?? $row->reason,
            'other_reason' => $validated['other_reason'] ?? $row->other_reason,
            'note'         => $validated['note'] ?? $row->note,
        ]);
        $row->save();

        return response()->json(['message' => 'Updated', 'data' => $row], 200);
    }

    /**
     * Delete a row by ID (undo skip or delete override/ad_hoc).
     */
    public function destroy(Request $request, $id = null)
    {
        // If id provided, delete the single row
        if ($id !== null) {
            $row = TodaySchedule::find($id);
            if (!$row) return response()->json(['message' => 'Not found'], 404);
            $row->delete();
            return response()->json(['message' => 'Deleted'], 200);
        }

        // otherwise if no id and request body empty, delete all for user+date
        $input = $request->all();
        $userId = $input['user_id'] ?? auth()->id();
        $todayDate = $input['today_date'] ?? now()->toDateString();

        TodaySchedule::where('user_id', $userId)
            ->where('today_date', $todayDate)
            ->delete();

        return response()->json(['message' => 'Deleted all today schedules for user/date'], 200);
    }

    /**
     * Convenience wrapper: destroyAll route uses delete/ without id
     */
    public function destroyAll(Request $request)
    {
        return $this->destroy($request, null);
    }
}
