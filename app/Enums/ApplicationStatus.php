<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Responded = 'responded';
    case Interview = 'interview';
    case TechnicalTest = 'technical_test';
    case WaitingFeedback = 'waiting_feedback';
    case FollowUpSent = 'follow_up_sent';
    case Rejected = 'rejected';
    case Paused = 'paused';
    case Hired = 'hired';

    public function label(): string
    {
        return __('enums.application_status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Sent => 'success',
            self::WaitingFeedback => 'warning',
            self::Rejected => 'danger',
            default => 'info',
        };
    }

    public function isLegacy(): bool
    {
        return $this === self::FollowUpSent;
    }

    public function nextStep(?string $locale = null): ?string
    {
        return match ($this) {
            self::Pending => __('job-applications.quick_actions.next_steps.send_application', [], $locale),
            self::Sent => __('job-applications.quick_actions.next_steps.send_follow_up', [], $locale),
            self::Responded => __('job-applications.quick_actions.next_steps.review_response', [], $locale),
            self::Interview => __('job-applications.quick_actions.next_steps.prepare_interview', [], $locale),
            self::TechnicalTest => __('job-applications.quick_actions.next_steps.complete_technical_test', [], $locale),
            self::WaitingFeedback => __('job-applications.quick_actions.next_steps.wait_for_feedback', [], $locale),
            self::FollowUpSent => __('job-applications.quick_actions.next_steps.wait_after_follow_up', [], $locale),
            self::Paused => __('job-applications.quick_actions.next_steps.review_paused_application', [], $locale),
            self::Rejected, self::Hired => null,
        };
    }

    public static function activeCases(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $status): bool => ! $status->isLegacy(),
        ));
    }

    public static function activeOptions(): array
    {
        return collect(self::activeCases())
            ->mapWithKeys(fn (self $status) => [$status->value => $status->label()])
            ->all();
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status) => [$status->value => $status->label()])
            ->all();
    }
}
