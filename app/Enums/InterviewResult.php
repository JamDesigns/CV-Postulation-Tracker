<?php

namespace App\Enums;

enum InterviewResult: string
{
    case Pending = 'pending';
    case Passed = 'passed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return __('enums.interview_result.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Passed => 'success',
            self::Rejected => 'danger',
            self::Pending => 'info',
        };
    }

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $interviewResult) => [$interviewResult->value => $interviewResult->label()])
            ->all();
    }
}
