<?php

return [
    'application_status' => [
        'pending' => 'Pendiente',
        'sent' => 'Enviado',
        'responded' => 'Respondido',
        'interview' => 'Entrevista',
        'technical_test' => 'Prueba técnica',
        'waiting_feedback' => 'Esperando feedback',
        'follow_up_sent' => 'Seguimiento enviado',
        'rejected' => 'Descartado',
        'paused' => 'En pausa',
        'hired' => 'Contratado',
    ],

    'application_rejection_reason' => [
        'salary' => 'Salario',
        'work_mode' => 'Modalidad de trabajo',
        'language' => 'Idioma',
        'experience' => 'Experiencia',
        'technical_fit' => 'Encaje técnico',
        'position_closed' => 'Vacante cerrada',
        'company_rejection' => 'Descarte por la empresa',
        'no_response' => 'Sin respuesta',
        'other' => 'Otro',
    ],

    'work_mode' => [
        'remote' => 'Remoto',
        'hybrid' => 'Híbrido',
        'onsite' => 'Presencial',
        'not_specified' => 'No especificado',
    ],

    'source_type' => [
        'linkedin' => 'LinkedIn',
        'infojobs' => 'InfoJobs',
        'indeed' => 'Indeed',
        'agency' => 'Agencia',
        'recruiter' => 'Recruiter',
        'email' => 'Email',
        'company_website' => 'Web de empresa',
        'other' => 'Otro',
    ],

    'cv_language' => [
        'spanish' => 'Español',
        'english' => 'Inglés',
    ],

    'base_profile' => [
        'full_stack' => 'Full Stack',
        'frontend_angular' => 'Frontend Angular',
        'backend_php' => 'Backend PHP',
        'backend_node' => 'Backend Node.js',
        'custom' => 'Personalizado',
    ],

    'interview_type' => [
        'hr' => 'RRHH',
        'technical' => 'Técnica',
        'client' => 'Cliente',
        'culture_fit' => 'Cultural',
        'final' => 'Final',
        'other' => 'Otra',
    ],

    'interview_modality' => [
        'phone' => 'Telefónica',
        'video_call' => 'Videollamada',
        'in_person' => 'Presencial',
        'digital' => 'Digital',
    ],

    'interview_scheduling_type' => [
        'scheduled' => 'Programada',
        'asynchronous' => 'Asíncrona',
    ],

    'interview_status' => [
        'confirmed' => 'Confirmada',
        'in_progress' => 'En curso',
        'completed' => 'Realizada',
        'waiting_feedback' => 'Esperando feedback',
        'finished' => 'Finalizada',
        'cancelled' => 'Cancelada',
    ],

    'interview_result' => [
        'pending' => 'Pendiente',
        'passed' => 'Superada',
        'rejected' => 'Descartada',
    ],

    'interview_event_type' => [
        'registered' => 'Entrevista registrada',
        'rescheduled' => 'Entrevista reprogramada',
        'deadline_changed' => 'Fecha límite modificada',
        'started' => 'Entrevista iniciada',
        'completed' => 'Entrevista realizada',
        'waiting_feedback' => 'Esperando feedback',
        'result_received' => 'Resultado recibido',
        'cancelled' => 'Entrevista cancelada',
        'comment_added' => 'Comentario añadido',
        'details_updated' => 'Detalles actualizados',
    ],

    'technical_assessment_type' => [
        'at_home' => 'Para realizar en casa',
        'live' => 'En directo',
    ],

    'technical_assessment_modality' => [
        'phone' => 'Telefónica',
        'video_call' => 'Videollamada',
        'in_person' => 'Presencial',
    ],

    'technical_assessment_direction' => [
        'received' => 'Recibida',
        'sent' => 'Enviada',
    ],

    'technical_assessment_status' => [
        'pending' => 'Pendiente',
        'in_progress' => 'En curso',
        'completed' => 'Realizada',
        'waiting_feedback' => 'Esperando feedback',
        'finished' => 'Finalizada',
        'cancelled' => 'Cancelada',
    ],

    'technical_assessment_result' => [
        'pending' => 'Pendiente de evaluación',
        'passed' => 'Superada',
        'not_passed' => 'No superada',
    ],

    'technical_assessment_event_type' => [
        'registered' => 'Prueba técnica registrada',
        'rescheduled' => 'Prueba técnica reprogramada',
        'deadline_changed' => 'Fecha límite modificada',
        'started' => 'Prueba técnica iniciada',
        'completed' => 'Prueba técnica realizada',
        'waiting_feedback' => 'Esperando feedback',
        'result_received' => 'Resultado recibido',
        'cancelled' => 'Prueba técnica cancelada',
        'comment_added' => 'Comentario añadido',
        'details_updated' => 'Detalles actualizados',
    ],

    'application_contact_role' => [
        'recruiter' => 'Recruiter',
        'hiring_manager' => 'Responsable de contratación',
        'hr' => 'RRHH',
        'technical_interviewer' => 'Entrevistador técnico',
        'other' => 'Otro',
    ],

    'application_contact_source' => [
        'linkedin' => 'LinkedIn',
        'email' => 'Email',
        'job_offer' => 'Oferta de empleo',
        'company_website' => 'Web de empresa',
        'referral' => 'Referencia',
        'other' => 'Otro',
    ],

    'communication_channel' => [
        'email' => 'Email',
        'linkedin' => 'LinkedIn',
        'phone' => 'Teléfono',
        'whatsapp' => 'WhatsApp',
        'other' => 'Otro',
    ],

    'attachment_category' => [
        'job_posting' => 'Oferta de empleo',
        'application' => 'Documentación de candidatura',
        'technical_test' => 'Prueba técnica',
        'interview' => 'Documentación de entrevista',
        'company_documentation' => 'Documentación de la empresa',
        'employment_offer' => 'Propuesta de contratación',
        'contract' => 'Contrato o precontrato',
        'communication' => 'Comunicación',
        'other' => 'Otro',
    ],

    'attachment_direction' => [
        'received' => 'Recibido',
        'sent' => 'Enviado',
        'internal' => 'Interno',
        'not_specified' => 'Sin especificar',
    ],
];
