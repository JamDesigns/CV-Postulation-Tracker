<?php

namespace App\Models;

use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Models\Concerns\HasTransactionalPersistence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechnicalAssessmentEvent extends Model
{
    use HasTransactionalPersistence;

    protected $fillable = [
        'technical_assessment_id',
        'type',
        'occurred_at',
        'status_from',
        'status_to',
        'result_from',
        'result_to',
        'changes',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => TechnicalAssessmentEventType::class,
            'occurred_at' => 'datetime',
            'status_from' => TechnicalAssessmentStatus::class,
            'status_to' => TechnicalAssessmentStatus::class,
            'result_from' => TechnicalAssessmentResult::class,
            'result_to' => TechnicalAssessmentResult::class,
            'changes' => 'array',
        ];
    }

    public function technicalAssessment(): BelongsTo
    {
        return $this->belongsTo(TechnicalAssessment::class);
    }
}
