<?php

return [
    'stats' => [
        'active_applications' => 'Active processes',
        'active_applications_description' => 'Open or moving processes',

        'sent_without_response' => 'Sent without response',
        'sent_without_response_description' => 'Sent applications or follow-ups',

        'in_process' => 'Interviews and technical tests',
        'in_process_description' => 'Interview or technical test',

        'upcoming_interviews' => 'Upcoming interviews',
        'upcoming_interviews_description' => 'Interviews awaiting completion with an upcoming scheduled date or deadline',

        'adapted_cvs' => 'CV versions',
        'adapted_cvs_description' => 'Available CV versions',

        'rejected_applications' => 'Rejected',
        'rejected_applications_description' => 'Rejected applications',
    ],
    'widgets' => [
        'pending_next_steps' => [
            'heading' => 'Pending next steps',
            'empty' => 'There are no pending next steps.',
            'company' => 'Company',
            'position' => 'Position',
            'status' => 'Status',
            'next_step' => 'Next step',
            'sent_at' => 'Sent',
            'next_action_at' => 'Next action',
            'urgency' => 'Urgency',
        ],
        'upcoming_interviews' => [
            'heading' => 'Upcoming interviews',
            'empty' => 'There are no upcoming interviews.',
            'application' => 'Application',
            'company' => 'Company',
            'date' => 'Date',
            'planning_date' => 'Planning date',
            'type' => 'Type',
            'result' => 'Result',
            'people' => 'People',
        ],
        'recent_applications' => [
            'heading' => 'Recent applications',
            'empty' => 'There are no registered applications.',
            'company' => 'Company',
            'position' => 'Position',
            'status' => 'Status',
            'source' => 'Source',
            'work_mode' => 'Work mode',
            'sent_at' => 'Sent',
        ],
    ],
    'charts' => [
        'applications_by_status' => [
            'heading' => 'Processes by status | last 5 years',
            'current_year' => ':year (to date)',
        ],
    ],
];
