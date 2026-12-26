<?php

return [
    'application_status' => [
        'pending' => 'Pending',
        'sent' => 'Sent',
        'responded' => 'Responded',
        'interview' => 'Interview',
        'technical_test' => 'Technical test',
        'waiting_feedback' => 'Awaiting feedback',
        'follow_up_sent' => 'Follow-up sent',
        'rejected' => 'Rejected',
        'paused' => 'Paused',
        'hired' => 'Hired',
    ],

    'application_rejection_reason' => [
        'salary' => 'Salary',
        'work_mode' => 'Work mode',
        'language' => 'Language',
        'experience' => 'Experience',
        'technical_fit' => 'Technical fit',
        'position_closed' => 'Position closed',
        'company_rejection' => 'Rejected by the company',
        'no_response' => 'No response',
        'other' => 'Other',
    ],

    'work_mode' => [
        'remote' => 'Remote',
        'hybrid' => 'Hybrid',
        'onsite' => 'On-site',
        'not_specified' => 'Not specified',
    ],

    'source_type' => [
        'linkedin' => 'LinkedIn',
        'infojobs' => 'InfoJobs',
        'indeed' => 'Indeed',
        'agency' => 'Agency',
        'recruiter' => 'Recruiter',
        'email' => 'Email',
        'company_website' => 'Company website',
        'other' => 'Other',
    ],

    'cv_language' => [
        'spanish' => 'Spanish',
        'english' => 'English',
    ],

    'base_profile' => [
        'full_stack' => 'Full Stack',
        'frontend_angular' => 'Frontend Angular',
        'backend_php' => 'Backend PHP',
        'backend_node' => 'Backend Node.js',
        'custom' => 'Custom',
    ],

    'interview_type' => [
        'hr' => 'HR',
        'technical' => 'Technical',
        'client' => 'Client',
        'culture_fit' => 'Culture fit',
        'final' => 'Final',
        'other' => 'Other',
    ],

    'interview_modality' => [
        'phone' => 'Phone',
        'video_call' => 'Video call',
        'in_person' => 'In person',
        'digital' => 'Digital',
    ],

    'interview_scheduling_type' => [
        'scheduled' => 'Scheduled',
        'asynchronous' => 'Asynchronous',
    ],

    'interview_status' => [
        'confirmed' => 'Confirmed',
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        'waiting_feedback' => 'Awaiting feedback',
        'finished' => 'Finished',
        'cancelled' => 'Cancelled',
    ],

    'interview_result' => [
        'pending' => 'Pending',
        'passed' => 'Passed',
        'rejected' => 'Rejected',
    ],

    'interview_event_type' => [
        'registered' => 'Interview registered',
        'rescheduled' => 'Interview rescheduled',
        'deadline_changed' => 'Deadline changed',
        'started' => 'Interview started',
        'completed' => 'Interview completed',
        'waiting_feedback' => 'Awaiting feedback',
        'result_received' => 'Result received',
        'cancelled' => 'Interview cancelled',
        'comment_added' => 'Comment added',
        'details_updated' => 'Details updated',
    ],

    'technical_assessment_type' => [
        'at_home' => 'Take-home',
        'live' => 'Live',
    ],

    'technical_assessment_modality' => [
        'phone' => 'Phone',
        'video_call' => 'Video call',
        'in_person' => 'In person',
    ],

    'technical_assessment_direction' => [
        'received' => 'Received',
        'sent' => 'Sent',
    ],

    'technical_assessment_status' => [
        'pending' => 'Pending',
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        'waiting_feedback' => 'Awaiting feedback',
        'finished' => 'Finished',
        'cancelled' => 'Cancelled',
    ],

    'technical_assessment_result' => [
        'pending' => 'Pending evaluation',
        'passed' => 'Passed',
        'not_passed' => 'Not passed',
    ],

    'technical_assessment_event_type' => [
        'registered' => 'Technical assessment registered',
        'rescheduled' => 'Technical assessment rescheduled',
        'deadline_changed' => 'Deadline changed',
        'started' => 'Technical assessment started',
        'completed' => 'Technical assessment completed',
        'waiting_feedback' => 'Awaiting feedback',
        'result_received' => 'Result received',
        'cancelled' => 'Technical assessment cancelled',
        'comment_added' => 'Comment added',
        'details_updated' => 'Details updated',
    ],

    'application_contact_role' => [
        'recruiter' => 'Recruiter',
        'hiring_manager' => 'Hiring manager',
        'hr' => 'HR',
        'technical_interviewer' => 'Technical interviewer',
        'other' => 'Other',
    ],

    'application_contact_source' => [
        'linkedin' => 'LinkedIn',
        'email' => 'Email',
        'job_offer' => 'Job offer',
        'company_website' => 'Company website',
        'referral' => 'Referral',
        'other' => 'Other',
    ],

    'communication_channel' => [
        'email' => 'Email',
        'linkedin' => 'LinkedIn',
        'phone' => 'Phone',
        'whatsapp' => 'WhatsApp',
        'other' => 'Other',
    ],

    'attachment_category' => [
        'job_posting' => 'Job posting',
        'application' => 'Application documentation',
        'technical_test' => 'Technical test',
        'interview' => 'Interview documentation',
        'company_documentation' => 'Company documentation',
        'employment_offer' => 'Employment offer',
        'contract' => 'Contract or pre-contract',
        'communication' => 'Communication',
        'other' => 'Other',
    ],

    'attachment_direction' => [
        'received' => 'Received',
        'sent' => 'Sent',
        'internal' => 'Internal',
        'not_specified' => 'Not specified',
    ],
];
