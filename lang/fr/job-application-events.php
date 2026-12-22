<?php

return [
    'navigation' => [
        'label' => 'Chronologie',
    ],

    'model' => [
        'label' => 'événement',
        'plural_label' => 'événements',
    ],

    'fields' => [
        'type' => 'Type',
        'communication_channel' => 'Canal de communication',
        'occurred_at' => 'Date de l’événement',
        'title' => 'Titre',
        'body' => 'Détails',
        'status_from' => 'Statut précédent',
        'status_to' => 'Nouveau statut',
        'next_action_at' => 'Date de la prochaine action',
        'created_at' => 'Créé le',
        'updated_at' => 'Mis à jour le',
    ],

    'types' => [
        'status_changed' => 'Statut modifié',
        'application_sent' => 'Candidature envoyée',
        'communication_sent' => 'Communication envoyée',
        'communication_received' => 'Communication reçue',
        'inquiry_sent' => 'Demande d’information envoyée',
        'response_received' => 'Réponse reçue',
        'technical_test' => 'Test technique',
        'interview_completed' => 'Entretien réalisé',
        'interview_scheduled' => 'Entretien programmé',
        'interview_registered' => 'Entretien enregistré',
        'interview_rescheduled' => 'Entretien reprogrammé',
        'interview_deadline_changed' => 'Date limite de l’entretien modifiée',
        'interview_result_received' => 'Résultat de l’entretien reçu',
        'interview_cancelled' => 'Entretien annulé',
        'follow_up_sent' => 'Relance envoyée',
        'paused' => 'Candidature mise en pause',
        'rejected' => 'Candidature rejetée',
        'reopened' => 'Candidature rouverte',
        'hired' => 'Embauché',
        'manual_note' => 'Note manuelle',
    ],

    'actions' => [
        'create' => 'Créer un événement',
        'view' => 'Voir l’événement',
    ],

    'validation' => [
        'occurred_at_min_date' => 'La date de l’événement ne peut pas être antérieure à la date de création de la candidature.',
        'legacy_status_not_allowed' => 'Il est interdit d’attribuer un statut de destination obsolète à un événement.',
        'interview_not_attached_to_application' => 'L’entretien sélectionné n’appartient pas à cette candidature.',
        'communication_channel_required' => 'Le canal de communication est obligatoire pour ce type d’événement.',
        'interview_event_managed_automatically' => 'Les événements du cycle de vie des entretiens sont gérés automatiquement et ne peuvent pas être créés, modifiés ou supprimés manuellement.',
    ],

    'empty' => 'Aucun événement n’est encore enregistré.',
];
