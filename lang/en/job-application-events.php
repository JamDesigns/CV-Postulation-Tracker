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
        'technical_assessment_registered' => 'Technical assessment registered',
        'technical_assessment_rescheduled' => 'Technical assessment rescheduled',
        'technical_assessment_deadline_changed' => 'Technical assessment deadline changed',
        'technical_assessment_completed' => 'Technical assessment completed',
        'technical_assessment_result_received' => 'Technical assessment result received',
        'technical_assessment_cancelled' => 'Technical assessment cancelled',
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
        'occurred_at_min_date' => 'This action cannot be performed because the current date is earlier than the application creation date.',
        'legacy_status_not_allowed' => 'A legacy status cannot be assigned as the destination status of an event.',
        'interview_not_attached_to_application' => 'The selected interview does not belong to this application.',
        'communication_channel_required' => 'The communication channel is required for this event type.',
        'interview_event_managed_automatically' => 'Interview lifecycle events are managed automatically and cannot be created, modified or deleted manually.',
        'technical_assessment_not_attached_to_application' => 'The selected technical assessment does not belong to this application.',
        'multiple_resource_associations_not_allowed' => 'An event cannot be associated with both an interview and a technical assessment.',
        'event_managed_automatically' => 'Automatically managed events cannot be created, modified or deleted manually.',
    ],

    'empty' => 'There are no events registered yet.',
];
