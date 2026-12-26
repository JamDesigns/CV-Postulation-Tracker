<?php

return [
    'application_status' => [
        'pending' => 'En attente',
        'sent' => 'Envoyée',
        'responded' => 'Réponse reçue',
        'interview' => 'Entretien',
        'technical_test' => 'Test technique',
        'waiting_feedback' => 'En attente de retour',
        'follow_up_sent' => 'Relance envoyée',
        'rejected' => 'Rejetée',
        'paused' => 'En pause',
        'hired' => 'Embauché',
    ],

    'application_rejection_reason' => [
        'salary' => 'Salaire',
        'work_mode' => 'Mode de travail',
        'language' => 'Langue',
        'experience' => 'Expérience',
        'technical_fit' => 'Adéquation technique',
        'position_closed' => 'Poste clôturé',
        'company_rejection' => 'Rejet par l’entreprise',
        'no_response' => 'Aucune réponse',
        'other' => 'Autre',
    ],

    'work_mode' => [
        'remote' => 'À distance',
        'hybrid' => 'Hybride',
        'onsite' => 'Sur site',
        'not_specified' => 'Non précisé',
    ],

    'source_type' => [
        'linkedin' => 'LinkedIn',
        'infojobs' => 'InfoJobs',
        'indeed' => 'Indeed',
        'agency' => 'Agence',
        'recruiter' => 'Recruteur',
        'email' => 'E-mail',
        'company_website' => 'Site de l’entreprise',
        'other' => 'Autre',
    ],

    'cv_language' => [
        'spanish' => 'Espagnol',
        'english' => 'Anglais',
    ],

    'base_profile' => [
        'full_stack' => 'Full Stack',
        'frontend_angular' => 'Frontend Angular',
        'backend_php' => 'Backend PHP',
        'backend_node' => 'Backend Node.js',
        'custom' => 'Personnalisé',
    ],

    'interview_type' => [
        'hr' => 'RH',
        'technical' => 'Technique',
        'client' => 'Client',
        'culture_fit' => 'Adéquation culturelle',
        'final' => 'Final',
        'other' => 'Autre',
    ],

    'interview_modality' => [
        'phone' => 'Téléphonique',
        'video_call' => 'Visioconférence',
        'in_person' => 'En présentiel',
        'digital' => 'Numérique',
    ],

    'interview_scheduling_type' => [
        'scheduled' => 'Planifié',
        'asynchronous' => 'Asynchrone',
    ],

    'interview_status' => [
        'confirmed' => 'Confirmé',
        'in_progress' => 'En cours',
        'completed' => 'Réalisé',
        'waiting_feedback' => 'En attente de retour',
        'finished' => 'Terminé',
        'cancelled' => 'Annulé',
    ],

    'interview_result' => [
        'pending' => 'En attente',
        'passed' => 'Réussi',
        'rejected' => 'Rejeté',
    ],

    'interview_event_type' => [
        'registered' => 'Entretien enregistré',
        'rescheduled' => 'Entretien reprogrammé',
        'deadline_changed' => 'Date limite modifiée',
        'started' => 'Entretien commencé',
        'completed' => 'Entretien réalisé',
        'waiting_feedback' => 'En attente de retour',
        'result_received' => 'Résultat reçu',
        'cancelled' => 'Entretien annulé',
        'comment_added' => 'Commentaire ajouté',
        'details_updated' => 'Détails mis à jour',
    ],

    'technical_assessment_type' => [
        'at_home' => 'À réaliser chez soi',
        'live' => 'En direct',
    ],

    'technical_assessment_modality' => [
        'phone' => 'Téléphonique',
        'video_call' => 'Visioconférence',
        'in_person' => 'En présentiel',
    ],

    'technical_assessment_direction' => [
        'received' => 'Reçue',
        'sent' => 'Envoyée',
    ],

    'technical_assessment_status' => [
        'pending' => 'En attente',
        'in_progress' => 'En cours',
        'completed' => 'Réalisée',
        'waiting_feedback' => 'En attente de retour',
        'finished' => 'Terminée',
        'cancelled' => 'Annulée',
    ],

    'technical_assessment_result' => [
        'pending' => 'En attente d’évaluation',
        'passed' => 'Réussie',
        'not_passed' => 'Non réussie',
    ],

    'technical_assessment_event_type' => [
        'registered' => 'Test technique enregistré',
        'rescheduled' => 'Test technique reprogrammé',
        'deadline_changed' => 'Date limite modifiée',
        'started' => 'Test technique commencé',
        'completed' => 'Test technique réalisé',
        'waiting_feedback' => 'En attente de retour',
        'result_received' => 'Résultat reçu',
        'cancelled' => 'Test technique annulé',
        'comment_added' => 'Commentaire ajouté',
        'details_updated' => 'Détails mis à jour',
    ],

    'application_contact_role' => [
        'recruiter' => 'Recruteur',
        'hiring_manager' => 'Responsable du recrutement',
        'hr' => 'RH',
        'technical_interviewer' => 'Interviewer technique',
        'other' => 'Autre',
    ],

    'application_contact_source' => [
        'linkedin' => 'LinkedIn',
        'email' => 'E-mail',
        'job_offer' => 'Offre d’emploi',
        'company_website' => 'Site de l’entreprise',
        'referral' => 'Recommandation',
        'other' => 'Autre',
    ],

    'communication_channel' => [
        'email' => 'E-mail',
        'linkedin' => 'LinkedIn',
        'phone' => 'Téléphone',
        'whatsapp' => 'WhatsApp',
        'other' => 'Autre',
    ],

    'attachment_category' => [
        'job_posting' => 'Offre d’emploi',
        'application' => 'Documents de candidature',
        'technical_test' => 'Test technique',
        'interview' => 'Documents d’entretien',
        'company_documentation' => 'Documents de l’entreprise',
        'employment_offer' => 'Proposition d’embauche',
        'contract' => 'Contrat ou précontrat',
        'communication' => 'Communication',
        'other' => 'Autre',
    ],

    'attachment_direction' => [
        'received' => 'Reçu',
        'sent' => 'Envoyé',
        'internal' => 'Interne',
        'not_specified' => 'Non précisé',
    ],
];
