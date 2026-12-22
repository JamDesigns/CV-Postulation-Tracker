<?php

namespace App\Models;

use App\Enums\InterviewModality;
use App\Enums\InterviewResult;
use App\Enums\InterviewSchedulingType;
use App\Enums\InterviewStatus;
use App\Enums\InterviewType;
use App\Models\Concerns\HasTransactionalPersistence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class Interview extends Model
{
    use HasTransactionalPersistence;

    protected $attributes = [
        'status' => 'confirmed',
        'result' => 'pending',
    ];

    protected $fillable = [
        'job_application_id',
        'scheduling_type',
        'status',
        'interview_at',
        'interview_type',
        'interview_modality',
        'received_at',
        'deadline_at',
        'started_at',
        'finished_at',
        'result_communicated_at',
        'cancelled_at',
        'platform',
        'meeting_url',
        'people',
        'expected_questions',
        'strengths_to_defend',
        'risks_to_clarify',
        'result',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'scheduling_type' => InterviewSchedulingType::class,
            'status' => InterviewStatus::class,
            'interview_at' => 'datetime',
            'interview_type' => InterviewType::class,
            'interview_modality' => InterviewModality::class,
            'received_at' => 'datetime',
            'deadline_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'result_communicated_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'result' => InterviewResult::class,
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Interview $interview): void {
            if (! $interview->isDirty('job_application_id')) {
                return;
            }

            if (
                $interview->events()->exists()
                || $interview->history()->exists()
            ) {
                throw ValidationException::withMessages([
                    'job_application_id' => __('interviews.validation.application_change_with_events_not_allowed'),
                ]);
            }
        });
    }

    public function jobApplication(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(JobApplicationEvent::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(InterviewEvent::class);
    }

    public function getPlanningDate(): ?Carbon
    {
        return match ($this->scheduling_type) {
            InterviewSchedulingType::Scheduled => $this->interview_at,
            InterviewSchedulingType::Asynchronous => $this->deadline_at,
            default => $this->interview_at,
        };
    }

    public function isPendingCompletion(): bool
    {
        return $this->status->isPendingCompletion();
    }

    public function scopePendingCompletion(Builder $query): Builder
    {
        return $query->whereIn('status', [
            InterviewStatus::Confirmed->value,
            InterviewStatus::InProgress->value,
        ]);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        $now = now();

        return $this->scopePendingCompletion($query)
            ->where(function (Builder $query) use ($now): void {
                $query
                    ->where(function (Builder $query) use ($now): void {
                        $query
                            ->where('scheduling_type', InterviewSchedulingType::Scheduled->value)
                            ->where('interview_at', '>=', $now);
                    })
                    ->orWhere(function (Builder $query) use ($now): void {
                        $query
                            ->where('scheduling_type', InterviewSchedulingType::Asynchronous->value)
                            ->where('deadline_at', '>=', $now);
                    });
            });
    }
}
