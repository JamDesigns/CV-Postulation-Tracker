<?php

namespace App\Models;

use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\Concerns\HasTransactionalPersistence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class TechnicalAssessment extends Model
{
    use HasTransactionalPersistence;

    protected $fillable = [
        'job_application_id',
        'test_type',
        'modality',
        'direction',
        'status',
        'result',
        'received_at',
        'scheduled_at',
        'deadline_at',
        'started_at',
        'finished_at',
        'result_communicated_at',
        'cancelled_at',
        'source_url',
        'delivery_url',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'test_type' => TechnicalAssessmentType::class,
            'modality' => TechnicalAssessmentModality::class,
            'direction' => TechnicalAssessmentDirection::class,
            'status' => TechnicalAssessmentStatus::class,
            'result' => TechnicalAssessmentResult::class,
            'received_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'deadline_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'result_communicated_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (TechnicalAssessment $assessment): void {
            if (! $assessment->isDirty('job_application_id')) {
                return;
            }

            if (
                $assessment->events()->exists()
                || $assessment->history()->exists()
                || $assessment->attachments()->exists()
            ) {
                throw ValidationException::withMessages([
                    'job_application_id' => __(
                        'technical-assessments.validation.application_change_with_activity_not_allowed'
                    ),
                ]);
            }
        });
    }

    public function jobApplication(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(JobApplicationEvent::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(TechnicalAssessmentEvent::class);
    }

    public function getPlanningDate(): ?Carbon
    {
        return match ($this->test_type) {
            TechnicalAssessmentType::Live => $this->scheduled_at,
            TechnicalAssessmentType::AtHome => $this->deadline_at,
            default => null,
        };
    }

    public function isPendingCompletion(): bool
    {
        return $this->status?->isPendingCompletion() ?? false;
    }

    public function scopePendingCompletion(Builder $query): Builder
    {
        return $query->whereIn('status', [
            TechnicalAssessmentStatus::Pending->value,
            TechnicalAssessmentStatus::InProgress->value,
        ]);
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query
            ->pendingCompletion()
            ->where(function (Builder $query): void {
                $query
                    ->where(function (Builder $query): void {
                        $query
                            ->where(
                                'test_type',
                                TechnicalAssessmentType::Live->value,
                            )
                            ->where('scheduled_at', '>=', now());
                    })
                    ->orWhere(function (Builder $query): void {
                        $query
                            ->where(
                                'test_type',
                                TechnicalAssessmentType::AtHome->value,
                            )
                            ->where('deadline_at', '>=', now());
                    });
            });
    }
}
