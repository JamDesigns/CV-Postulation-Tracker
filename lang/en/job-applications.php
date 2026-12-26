<?php

return [
    'model_label' => 'Job application',
    'plural_model_label' => 'Job applications',

    'sections' => [
        'main' => 'Main information',
        'offer' => 'Job offer',
        'candidate_materials' => 'Submitted materials',
        'follow_up' => 'Follow-up',
        'form' => 'Job application form',
        'details' => 'Job application details',
        'metadata' => 'Metadata',
        'snapshot' => 'Application snapshot',
        'offer_snapshot' => 'Archived job offer',
        'application_form_snapshot' => 'Submitted form',
    ],

    'fields' => [
        'job_title' => 'Job',
        'job_url' => 'Job URL',
        'source' => 'Source',
        'status' => 'Status',
        'rejection_reason' => 'Rejection reason',
        'sent_at' => 'Sent date',
        'location' => 'Location',
        'work_mode' => 'Work mode',
        'salary' => 'Salary',
        'salary_min' => 'Minimum salary',
        'salary_max' => 'Maximum salary',
        'salary_expectation' => 'Salary expectation',
        'minimum' => 'Minimum',
        'maximum' => 'Maximum',
        'currency' => 'Currency',
        'language' => 'Language',
        'main_stack' => 'Main stack',
        'cv_version_id' => 'Submitted CV',
        'dossier_sent' => 'Dossier',
        'technical_dossier_version_preview' => 'Assigned dossier',
        'no_active_dossier_for_cv_language' => 'There is no active dossier for the selected CV language.',
        'adaptation_summary' => 'Adaptation summary',
        'next_step' => 'Next step',
        'next_action_at' => 'Next action date',
        'technical_dossier_version_id' => 'Sent dossier version',
        'next_action_urgency' => 'Urgency',
        'created_at' => 'Created',
        'updated_at' => 'Updated',
        'salary_conversion' => 'Conversion',
        'offer_snapshot' => 'Full job offer content',
        'offer_snapshot_at' => 'Job offer archived at',
        'application_form_import' => 'Import form from JSON',
        'application_form_snapshot' => 'Questions and answers',
        'application_form_question' => 'Question',
        'application_form_answer' => 'Answer',
    ],

    'salary_conversion' => [
        'equivalent' => 'Approximate equivalent: :amount',
        'rate_unavailable' => 'No saved exchange rate is available for this currency.',
    ],

    'validation' => [
        'duplicate' => 'A job application already exists for this company, job and URL.',
        'cv_version_unique' => 'This CV is already associated with another application.',
        'salary_max_requires_min' => 'You cannot enter a maximum salary without a minimum salary.',
        'salary_max_gte_min' => 'The maximum salary must be greater than or equal to the minimum salary.',
        'salary_expectation_max_requires_min' => 'You cannot enter a maximum salary expectation without a minimum salary expectation.',
        'salary_expectation_max_gte_min' => 'The maximum salary expectation must be greater than or equal to the minimum salary expectation.',
        'invalid_status_transition' => 'Changing the status from ":from" to ":to" is not allowed.',
        'legacy_status_not_allowed' => 'A legacy status cannot be assigned to an application.',
        'follow_up_not_allowed' => 'A follow-up cannot be recorded when the application is in the ":status" status.',
        'stale_follow_up' => 'The follow-up details have changed since you opened the form. Close and reopen it before continuing.',
        'communication_status_change_not_allowed' => 'This communication cannot change the current application status.',
        'communication_occurred_at_max_date' => 'The communication date and time cannot be in the future.',
        'multiple_follow_up_owners_not_allowed' => 'Automatic follow-up cannot be associated with both an interview and a technical assessment.',
    ],

    'actions' => [
        'mark_as_sent' => 'Mark as sent',
        'mark_as_responded' => 'Mark as responded',
        'mark_as_technical_test' => 'Mark as technical test',
        'mark_follow_up_sent' => 'Follow-up sent',
        'pause_application' => 'Pause application',
        'reject_application' => 'Reject application',
        'mark_as_hired' => 'Mark as hired',
        'reopen_application' => 'Reopen application',
        'view' => 'View',
        'import_application_form' => 'Import JSON',
        'add_application_form_item' => 'Add question and answer',
        'inquiry_sent' => 'Inquiry sent',
        'register_communication' => 'Register communication',
    ],

    'quick_actions' => [
        'fields' => [
            'next_step' => 'Next step',
            'next_action_at' => 'Next action date',
            'notes_to_append' => 'Notes to append',
            'status_to' => 'New status',
            'inquiry_message' => 'Inquiry content',
            'communication_direction' => 'Direction',
            'communication_type' => 'Communication type',
            'communication_channel' => 'Channel',
            'communication_detail' => 'Communication content',
        ],

        'sections' => [
            'communication_follow_up' => 'Status and follow-up',
        ],

        'helpers' => [
            'communication_occurred_at' => 'If left blank, the registration date and time will be used.',
            'communication_no_status_change' => 'No status change',
        ],

        'next_steps' => [
            'send_application' => 'Submit application',
            'send_follow_up' => 'Send follow-up',
            'review_response' => 'Review response / prepare next step',
            'prepare_interview' => 'Prepare for interview',
            'complete_technical_test' => 'Complete technical test',
            'wait_for_feedback' => 'Wait for feedback',
            'wait_after_follow_up' => 'Wait for response after follow-up',
            'review_paused_application' => 'Review paused application',
            'reopened_application' => 'Resume application follow-up',
            'wait_for_inquiry_response' => 'Wait for a response to the inquiry',
        ],
    ],

    'application_form_import' => [
        'helper' => 'Paste the JSON generated by the agent here to convert it into editable questions and answers.',
        'success' => 'Form imported successfully.',
        'invalid_json' => 'The pasted content is not valid JSON.',
        'invalid_structure' => 'The JSON must be a list of objects containing "question" and "answer" fields.',
    ],

    'reminders' => [
        'next_action' => [
            'title' => ':company · :job',
            'view' => 'View application',
        ],
    ],
];
