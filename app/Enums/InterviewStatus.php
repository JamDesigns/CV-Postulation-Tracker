<?php

namespace App\Enums;

enum InterviewStatus: string
{
    case Confirmed = 'confirmed';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case WaitingFeedback = 'waiting_feedback';
    case Finished = 'finished';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('enums.interview_status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Confirmed => 'info',
            self::InProgress => 'primary',
            self::Completed => 'info',
            self::WaitingFeedback => 'warning',
            self::Finished => 'success',
            self::Cancelled => 'gray',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Finished,
            self::Cancelled,
        ], true);
    }

    public function isPendingCompletion(): bool
    {
        return in_array($this, [
            self::Confirmed,
            self::InProgress,
        ], true);
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status): array => [
                $status->value => $status->label(),
            ])
            ->all();
    }
}
