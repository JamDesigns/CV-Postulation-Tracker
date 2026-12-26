<?php

namespace App\Enums;

enum TechnicalAssessmentEventType: string
{
    case Registered = 'registered';
    case Rescheduled = 'rescheduled';
    case DeadlineChanged = 'deadline_changed';
    case Started = 'started';
    case Completed = 'completed';
    case WaitingFeedback = 'waiting_feedback';
    case ResultReceived = 'result_received';
    case Cancelled = 'cancelled';
    case CommentAdded = 'comment_added';
    case DetailsUpdated = 'details_updated';

    public function label(): string
    {
        return __('enums.technical_assessment_event_type.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Registered,
            self::Rescheduled,
            self::DeadlineChanged => 'info',

            self::Started => 'primary',

            self::Completed => 'success',

            self::WaitingFeedback => 'warning',

            self::Cancelled => 'danger',

            self::ResultReceived,
            self::CommentAdded,
            self::DetailsUpdated => 'gray',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type): array => [
                $type->value => $type->label(),
            ])
            ->all();
    }
}
