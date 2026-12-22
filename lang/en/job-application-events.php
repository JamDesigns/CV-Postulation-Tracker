<?php

return [
    'navigation' => [
        'label' => 'Timeline',
    ],

    'model' => [
        'label' => 'event',
        'plural_label' => 'events',
    ],

    'fields' => [
        'type' => 'Type',
        'communication_channel' => 'Communication channel',
        'occurred_at' => 'Event date',
        'title' => 'Title',
        'body' => 'Details',
        'status_from' => 'Previous status',
        'status_to' => 'New status',
        'next_action_at' => 'Next action date',
        'created_at' => 'Created',
        'updated_at' => 'Updated',
    ],

    'types' => [
        'status_changed' => 'Status changed',
        'application_sent' => 'Application sent',
        'communication_sent' => 'Communication sent',
        'communication_received' => 'Communication received',
        'inquiry_sent' => 'Inquiry sent',
        'response_received' => 'Response received',
        'technical_test' => 'Technical test',
        'interview_completed' => 'Interview completed',
        'interview_scheduled' => 'Interview scheduled',
        'interview_registered' => 'Interview registered',
        'interview_rescheduled' => 'Interview rescheduled',
        'interview_deadline_changed' => 'Interview deadline changed',
        'interview_result_received' => 'Interview result received',
        'interview_cancelled' => 'Interview cancelled',
        'follow_up_sent' => 'Follow-up sent',
        'paused' => 'Application paused',
        'rejected' => 'Application rejected',
        'reopened' => 'Application reopened',
        'hired' => 'Hired',
        'manual_note' => 'Manual note',
    ],

    'actions' => [
        'create' => 'Create event',
        'view' => 'View event',
    ],

    'validation' => [
        'occurred_at_min_date' => 'The event date cannot be earlier than the application creation date.',
        'legacy_status_not_allowed' => 'A legacy status cannot be assigned as the destination status of an event.',
        'interview_not_attached_to_application' => 'The selected interview does not belong to this application.',
        'communication_channel_required' => 'The communication channel is required for this event type.',
        'interview_event_managed_automatically' => 'Interview lifecycle events are managed automatically and cannot be created, modified or deleted manually.',
    ],

    'empty' => 'There are no events registered yet.',
];
