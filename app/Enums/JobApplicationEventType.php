<?php

namespace App\Enums;

enum JobApplicationEventType: string
{
    case ManualNote = 'manual_note';
    case StatusChanged = 'status_changed';
    case ApplicationSent = 'application_sent';
    case CommunicationSent = 'communication_sent';
    case CommunicationReceived = 'communication_received';
    case InquirySent = 'inquiry_sent';
    case ResponseReceived = 'response_received';
    case TechnicalTest = 'technical_test';
    case TechnicalAssessmentRegistered = 'technical_assessment_registered';
    case TechnicalAssessmentRescheduled = 'technical_assessment_rescheduled';
    case TechnicalAssessmentDeadlineChanged = 'technical_assessment_deadline_changed';
    case TechnicalAssessmentCompleted = 'technical_assessment_completed';
    case TechnicalAssessmentResultReceived = 'technical_assessment_result_received';
    case TechnicalAssessmentCancelled = 'technical_assessment_cancelled';
    case InterviewRegistered = 'interview_registered';
    case InterviewScheduled = 'interview_scheduled';
    case InterviewRescheduled = 'interview_rescheduled';
    case InterviewDeadlineChanged = 'interview_deadline_changed';
    case InterviewCompleted = 'interview_completed';
    case InterviewResultReceived = 'interview_result_received';
    case InterviewCancelled = 'interview_cancelled';
    case FollowUpSent = 'follow_up_sent';
    case Paused = 'paused';
    case Rejected = 'rejected';
    case Reopened = 'reopened';
    case Hired = 'hired';

    public function label(): string
    {
        return match ($this) {
            self::ManualNote => __('job-application-events.types.manual_note'),
            self::StatusChanged => __('job-application-events.types.status_changed'),
            self::ApplicationSent => __('job-application-events.types.application_sent'),
            self::CommunicationSent => __('job-application-events.types.communication_sent'),
            self::CommunicationReceived => __('job-application-events.types.communication_received'),
            self::InquirySent => __('job-application-events.types.inquiry_sent'),
            self::ResponseReceived => __('job-application-events.types.response_received'),
            self::TechnicalTest => __('job-application-events.types.technical_test'),
            self::TechnicalAssessmentRegistered => __('job-application-events.types.technical_assessment_registered'),
            self::TechnicalAssessmentRescheduled => __('job-application-events.types.technical_assessment_rescheduled'),
            self::TechnicalAssessmentDeadlineChanged => __('job-application-events.types.technical_assessment_deadline_changed'),
            self::TechnicalAssessmentCompleted => __('job-application-events.types.technical_assessment_completed'),
            self::TechnicalAssessmentResultReceived => __('job-application-events.types.technical_assessment_result_received'),
            self::TechnicalAssessmentCancelled => __('job-application-events.types.technical_assessment_cancelled'),
            self::InterviewRegistered => __('job-application-events.types.interview_registered'),
            self::InterviewScheduled => __('job-application-events.types.interview_scheduled'),
            self::InterviewRescheduled => __('job-application-events.types.interview_rescheduled'),
            self::InterviewDeadlineChanged => __('job-application-events.types.interview_deadline_changed'),
            self::InterviewCompleted => __('job-application-events.types.interview_completed'),
            self::InterviewResultReceived => __('job-application-events.types.interview_result_received'),
            self::InterviewCancelled => __('job-application-events.types.interview_cancelled'),
            self::FollowUpSent => __('job-application-events.types.follow_up_sent'),
            self::Paused => __('job-application-events.types.paused'),
            self::Rejected => __('job-application-events.types.rejected'),
            self::Reopened => __('job-application-events.types.reopened'),
            self::Hired => __('job-application-events.types.hired'),
        };
    }

    public function supportsCommunicationChannel(): bool
    {
        return $this->requiresCommunicationChannel()
            || $this === self::TechnicalTest;
    }

    public function requiresCommunicationChannel(): bool
    {
        return match ($this) {
            self::CommunicationSent,
            self::CommunicationReceived,
            self::InquirySent,
            self::ResponseReceived,
            self::FollowUpSent => true,
            default => false,
        };
    }

    public function isInterviewEvent(): bool
    {
        return in_array($this, [
            self::InterviewRegistered,
            self::InterviewScheduled,
            self::InterviewRescheduled,
            self::InterviewDeadlineChanged,
            self::InterviewCompleted,
            self::InterviewResultReceived,
            self::InterviewCancelled,
        ], true);
    }

    public function isTechnicalAssessmentEvent(): bool
    {
        return in_array($this, [
            self::TechnicalAssessmentRegistered,
            self::TechnicalAssessmentRescheduled,
            self::TechnicalAssessmentDeadlineChanged,
            self::TechnicalAssessmentCompleted,
            self::TechnicalAssessmentResultReceived,
            self::TechnicalAssessmentCancelled,
        ], true);
    }

    public function isAutomaticallyManagedEvent(): bool
    {
        return $this->isInterviewEvent()
            || $this->isTechnicalAssessmentEvent();
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type): array => [$type->value => $type->label()])
            ->toArray();
    }
}
