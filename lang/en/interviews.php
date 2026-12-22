<?php

return [
    'model_label' => 'Interview',
    'plural_model_label' => 'Interviews',

    'actions' => [
        'create' => 'Create interview',
        'view' => 'View interview',
        'lifecycle' => 'Lifecycle',
        'rescheduled' => 'Reschedule interview',
        'deadline_changed' => 'Change deadline',
        'started' => 'Start interview',
        'completed' => 'Record completion',
        'waiting_feedback' => 'Wait for feedback',
        'result_received' => 'Record result',
        'cancelled' => 'Cancel interview',
        'comment_added' => 'Add comment',
        'cancel_description' => 'The interview will be cancelled and its history will be preserved.',
    ],

    'empty' => [
        'heading' => 'No interviews registered',
        'description' => 'Create an interview to get started.',
    ],

    'sections' => [
        'main' => 'Main information',
        'preparation' => 'Preparation',
        'result' => 'Result',
        'details' => 'Interview details',
        'metadata' => 'Metadata',
        'form' => 'Interview form',
        'lifecycle' => 'Lifecycle',
        'history' => 'History',
        'notes' => 'Notes',
    ],

    'fields' => [
        'job_application_id' => 'Job application',
        'interview_at' => 'Scheduled date',
        'interview_type' => 'Type',
        'interview_modality' => 'Modality',
        'scheduling_type' => 'Scheduling type',
        'status' => 'Status',
        'received_at' => 'Received at',
        'deadline_at' => 'Deadline',
        'started_at' => 'Started at',
        'finished_at' => 'Completed at',
        'result_communicated_at' => 'Result communicated at',
        'cancelled_at' => 'Cancelled at',
        'occurred_at' => 'Event date',
        'platform' => 'Platform',
        'meeting_url' => 'Access link',
        'people' => 'People',
        'expected_questions' => 'Expected questions',
        'strengths_to_defend' => 'Strengths to defend',
        'risks_to_clarify' => 'Risks to clarify',
        'result' => 'Result',
        'notes' => 'Notes',
        'created_at' => 'Created',
        'updated_at' => 'Updated',
        'interview_from' => 'From',
        'interview_until' => 'Until',
        'deadline_from' => 'Deadline from',
        'deadline_until' => 'Deadline until',
    ],

    'helpers' => [
        'received_at' => 'Date on which the interview invitation was received.',
        'occurred_at' => 'If left empty, the current date and time will be used.',
    ],

    'history' => [
        'empty' => 'No events recorded.',
        'fields' => [
            'type' => 'Event',
            'status_from' => 'Previous status',
            'status_to' => 'New status',
            'result_from' => 'Previous result',
            'result_to' => 'New result',
            'changes' => 'Changes',
        ],
    ],

    'notifications' => [
        'lifecycle_updated' => 'Interview updated successfully.',
        'lifecycle_error' => 'The interview operation could not be saved.',
    ],

    'validation' => [
        'duplicate' => 'An interview already exists for this application with the same date and type.',
        'application_change_with_events_not_allowed' => 'The application cannot be changed for an interview with associated events.',
        'invalid_status_transition' => 'The status cannot be changed from :from to :to.',
        'action_not_allowed' => 'This action is not allowed for the current status or scheduling type.',
        'final_result_required' => 'A final result must be selected.',
        'comment_required' => 'A comment must be entered.',
        'invalid_chronology' => 'The specified date does not respect the chronology of the interview or job application.',
    ],
];
