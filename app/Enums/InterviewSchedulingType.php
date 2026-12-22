<?php

namespace App\Enums;

enum InterviewSchedulingType: string
{
    case Scheduled = 'scheduled';
    case Asynchronous = 'asynchronous';

    public function label(): string
    {
        return __('enums.interview_scheduling_type.'.$this->value);
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $schedulingType): array => [
                $schedulingType->value => $schedulingType->label(),
            ])
            ->all();
    }
}
