<?php

return [
    'model_label' => 'Technical assessment',
    'plural_model_label' => 'Technical assessments',

    'actions' => [
        'create' => 'Create technical assessment',
        'view' => 'View technical assessment',
        'open_details' => 'Open full details',
        'lifecycle' => 'Lifecycle',
        'registered' => 'Register assessment',
        'rescheduled' => 'Reschedule assessment',
        'deadline_changed' => 'Change deadline',
        'started' => 'Start assessment',
        'completed' => 'Complete assessment',
        'waiting_feedback' => 'Wait for feedback',
        'result_received' => 'Register result',
        'cancelled' => 'Cancel assessment',
        'comment_added' => 'Add comment',
        'details_updated' => 'Update details',
        'cancel_description' => 'Do you want to cancel this technical assessment?',
    ],

    'empty' => [
        'heading' => 'No technical assessments registered',
        'description' => 'Create a technical assessment to get started.',
    ],

    'sections' => [
        'main' => 'Main information',
        'dates' => 'Dates',
        'documentation' => 'Documentation',
        'details' => 'Technical assessment details',
        'metadata' => 'Metadata',
        'form' => 'Technical assessment form',
        'lifecycle' => 'Lifecycle',
        'history' => 'History',
    ],

    'fields' => [
        'job_application_id' => 'Job application',
        'test_type' => 'Assessment type',
        'modality' => 'Modality',
        'direction' => 'Direction',
        'status' => 'Status',
        'result' => 'Result',
        'received_at' => 'Received at',
        'scheduled_at' => 'Scheduled at',
        'deadline_at' => 'Submission deadline',
        'finished_at' => 'Completed at',
        'result_communicated_at' => 'Result communicated at',
        'source_url' => 'Assignment URL',
        'delivery_url' => 'Submission URL',
        'notes' => 'Notes',
        'created_at' => 'Created',
        'updated_at' => 'Updated',
        'started_at' => 'Started at',
        'cancelled_at' => 'Cancelled at',
        'occurred_at' => 'Event date',
    ],
    'validation' => [
        'finished_before_started' => 'The completion date cannot be earlier than the technical assessment start date.',
        'action_not_allowed' => 'This action is not allowed.',
        'final_result_required' => 'A final result is required.',
        'comment_required' => 'A comment is required.',
        'modality_required' => 'Modality is required.',
        'invalid_chronology' => 'The dates do not follow the permitted chronological order.',
        'invalid_status_transition' => 'The transition from :from to :to is not allowed.',
        'application_change_with_activity_not_allowed' => 'The application cannot be changed for an assessment with recorded activity.',
    ],

    'helpers' => [
        'received_at' => 'If left blank, the current date and time will be used.',
        'occurred_at' => 'If left blank, the current date and time will be used.',
    ],

    'filters' => [
        'from' => 'From',
        'until' => 'Until',
    ],

    'history' => [
        'empty' => 'No events registered',
        'fields' => [
            'type' => 'Event type',
            'status_from' => 'Previous status',
            'status_to' => 'New status',
            'result_from' => 'Previous result',
            'result_to' => 'New result',
            'changes' => 'Changes',
        ],
    ],

    'notifications' => [
        'lifecycle_updated' => 'Lifecycle updated',
        'lifecycle_error' => 'Could not update the technical assessment',
    ],
];
