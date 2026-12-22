<?php

return [
    'model_label' => 'Entretien',
    'plural_model_label' => 'Entretiens',

    'actions' => [
        'create' => 'Créer un entretien',
        'view' => 'Voir l’entretien',
        'lifecycle' => 'Cycle de vie',
        'rescheduled' => 'Reprogrammer l’entretien',
        'deadline_changed' => 'Modifier la date limite',
        'started' => 'Commencer l’entretien',
        'completed' => 'Enregistrer la réalisation',
        'waiting_feedback' => 'Attendre un retour',
        'result_received' => 'Enregistrer le résultat',
        'cancelled' => 'Annuler l’entretien',
        'comment_added' => 'Ajouter un commentaire',
        'cancel_description' => 'L’entretien sera annulé et son historique sera conservé.',
    ],

    'empty' => [
        'heading' => 'Aucun entretien enregistré',
        'description' => 'Créez un entretien pour commencer.',
    ],

    'sections' => [
        'main' => 'Informations principales',
        'preparation' => 'Préparation',
        'result' => 'Résultat',
        'details' => 'Détails de l’entretien',
        'metadata' => 'Métadonnées',
        'form' => 'Formulaire de l’entretien',
        'lifecycle' => 'Cycle de vie',
        'history' => 'Historique',
        'notes' => 'Notes',
    ],

    'fields' => [
        'job_application_id' => 'Candidature',
        'interview_at' => 'Date prévue',
        'interview_type' => 'Type',
        'interview_modality' => 'Modalité',
        'scheduling_type' => 'Type de planification',
        'status' => 'Statut',
        'received_at' => 'Date de réception',
        'deadline_at' => 'Date limite',
        'started_at' => 'Date de début',
        'finished_at' => 'Date de réalisation',
        'result_communicated_at' => 'Date de communication du résultat',
        'cancelled_at' => 'Date d’annulation',
        'occurred_at' => 'Date de l’événement',
        'platform' => 'Plateforme',
        'meeting_url' => 'Lien d’accès',
        'people' => 'Participants',
        'expected_questions' => 'Questions attendues',
        'strengths_to_defend' => 'Points forts à défendre',
        'risks_to_clarify' => 'Risques à clarifier',
        'result' => 'Résultat',
        'notes' => 'Notes',
        'created_at' => 'Créé le',
        'updated_at' => 'Mis à jour le',
        'interview_from' => 'Du',
        'interview_until' => 'Au',
        'deadline_from' => 'Date limite à partir du',
        'deadline_until' => 'Date limite jusqu’au',
    ],

    'helpers' => [
        'received_at' => 'Date à laquelle la convocation ou l’invitation à l’entretien a été reçue.',
        'occurred_at' => 'Si ce champ est laissé vide, la date et l’heure actuelles seront utilisées.',
    ],

    'history' => [
        'empty' => 'Aucun événement enregistré.',
        'fields' => [
            'type' => 'Événement',
            'status_from' => 'Statut précédent',
            'status_to' => 'Nouveau statut',
            'result_from' => 'Résultat précédent',
            'result_to' => 'Nouveau résultat',
            'changes' => 'Modifications',
        ],
    ],

    'notifications' => [
        'lifecycle_updated' => 'Entretien mis à jour avec succès.',
        'lifecycle_error' => 'L’opération concernant l’entretien n’a pas pu être enregistrée.',
    ],

    'validation' => [
        'duplicate' => 'Un entretien existe déjà pour cette candidature avec la même date et le même type.',
        'application_change_with_events_not_allowed' => 'La candidature ne peut pas être modifiée pour un entretien auquel des événements sont associés.',
        'invalid_status_transition' => 'Le statut ne peut pas passer de :from à :to.',
        'action_not_allowed' => 'Cette action n’est pas autorisée pour le statut ou le type de planification actuel.',
        'final_result_required' => 'Un résultat définitif doit être sélectionné.',
        'comment_required' => 'Un commentaire doit être saisi.',
        'invalid_chronology' => 'La date indiquée ne respecte pas la chronologie de l’entretien ou de la candidature.',
    ],
];
