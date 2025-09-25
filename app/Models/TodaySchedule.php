<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class TodaySchedule extends Model
{
    // Table config
    protected $table = 'today_schedules';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = true; // created_at, updated_at exist

    // Mode constants
    public const MODE_OVERRIDE = 'override';
    public const MODE_AD_HOC  = 'ad_hoc';

    // Mass assignable
    protected $fillable = [
        'user_id',
        'schedule_id',
        'today_date',
        'from_time',
        'to_time',
        'mode',
        'note',
    ];

    // Casts
    protected $casts = [
        'id' => 'integer',
        'user_id' => 'integer',
        'schedule_id' => 'integer',
        'today_date' => 'date:Y-m-d',
        // keep times as strings in DB; provide helper accessors for Carbon below
        'from_time' => 'string',
        'to_time'   => 'string',
        'mode' => 'string',
        'note' => 'string',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /* ---------------------------
       Relationships
       --------------------------- */

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Schedule::class, 'schedule_id');
    }

    /* ---------------------------
       Accessors / Helpers
       --------------------------- */

    /**
     * Returns a Carbon instance for from_time (on the date of today_date).
     */
    public function getFromDateTimeAttribute(): ?Carbon
    {
        if (empty($this->from_time) || empty($this->today_date)) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d H:i:s', $this->today_date->format('Y-m-d') . ' ' . $this->normalizeTime($this->from_time));
    }

    /**
     * Returns a Carbon instance for to_time (on the date of today_date).
     */
    public function getToDateTimeAttribute(): ?Carbon
    {
        if (empty($this->to_time) || empty($this->today_date)) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d H:i:s', $this->today_date->format('Y-m-d') . ' ' . $this->normalizeTime($this->to_time));
    }

    protected function normalizeTime(string $time): string
    {
        // Accepts H:i or H:i:s, returns H:i:s
        if (preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            return $time . ':00';
        }
        return $time;
    }

    /* ---------------------------
       Scopes
       --------------------------- */

    public function scopeForUser(Builder $q, int $userId): Builder
    {
        return $q->where('user_id', $userId);
    }

    public function scopeOnDate(Builder $q, $date): Builder
    {
        $d = $date instanceof Carbon ? $date->format('Y-m-d') : date('Y-m-d', strtotime($date));
        return $q->whereDate('today_date', $d);
    }

    /**
     * Orders by from_time (useful when selecting a user's schedules for a date)
     */
    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('from_time');
    }

    /**
     * Find schedules overlapping a given time window (useful to check conflicts)
     * $start and $end can be strings ('09:10') or Carbon
     */
    public function scopeOverlapping(Builder $q, $start, $end): Builder
    {
        // normalize to H:i:s
        $s = $start instanceof Carbon ? $start->format('H:i:s') : $this->normalizeTime($start);
        $e = $end instanceof Carbon ? $end->format('H:i:s') : $this->normalizeTime($end);

        // overlap if NOT (existing.to_time <= start OR existing.from_time >= end)
        return $q->whereRaw("NOT (to_time <= ? OR from_time >= ?)", [$s, $e]);
    }

    /* ---------------------------
       Validation rules helper
       --------------------------- */

    /**
     * Use in FormRequest or controller validation
     */
    public static function validationRules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'schedule_id' => ['nullable', 'integer', 'exists:schedules,id'],
            'today_date' => ['required', 'date'],
            'from_time' => ['required', 'date_format:H:i'], // you may accept H:i or H:i:s depending on your client
            'to_time' => ['required', 'date_format:H:i', 'after:from_time'],
            'mode' => ['required', 'in:' . self::MODE_OVERRIDE . ',' . self::MODE_AD_HOC],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /* ---------------------------
       Model Boot & Integrity checks
       --------------------------- */

    protected static function booted()
    {
        // validate from_time < to_time on saving
        static::saving(function (TodaySchedule $model) {
            if (!empty($model->from_time) && !empty($model->to_time)) {
                $from = strtotime($model->from_time);
                $to = strtotime($model->to_time);
                if ($from >= $to) {
                    throw ValidationException::withMessages([
                        'from_time' => ['from_time must be less than to_time.'],
                    ]);
                }
            }
        });
    }
}
