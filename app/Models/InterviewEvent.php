<?php

namespace App\Models;

use App\Enums\InterviewEventType;
use App\Enums\InterviewResult;
use App\Enums\InterviewStatus;
use App\Models\Concerns\HasTransactionalPersistence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InterviewEvent extends Model
{
    use HasTransactionalPersistence;

    protected $fillable = [
        'interview_id',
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
            'type' => InterviewEventType::class,
            'occurred_at' => 'datetime',
            'status_from' => InterviewStatus::class,
            'status_to' => InterviewStatus::class,
            'result_from' => InterviewResult::class,
            'result_to' => InterviewResult::class,
            'changes' => 'array',
        ];
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }
}
