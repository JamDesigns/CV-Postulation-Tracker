<?php

return [
    'model_label' => 'Test technique',
    'plural_model_label' => 'Tests techniques',

    'actions' => [
        'create' => 'Créer un test technique',
        'view' => 'Voir le test technique',
        'open_details' => 'Ouvrir la fiche complète',
        'lifecycle' => 'Cycle de vie',
        'registered' => 'Enregistrer le test',
        'rescheduled' => 'Reprogrammer le test',
        'deadline_changed' => 'Modifier la date limite',
        'started' => 'Démarrer le test',
        'completed' => 'Terminer le test',
        'waiting_feedback' => 'Attendre un retour',
        'result_received' => 'Enregistrer le résultat',
        'cancelled' => 'Annuler le test',
        'comment_added' => 'Ajouter un commentaire',
        'details_updated' => 'Modifier les détails',
        'cancel_description' => 'Souhaitez-vous annuler ce test technique ?',
    ],

    'empty' => [
        'heading' => 'Aucun test technique enregistré',
        'description' => 'Créez un test technique pour commencer.',
    ],

    'sections' => [
        'main' => 'Informations principales',
        'dates' => 'Dates',
        'documentation' => 'Documentation',
        'details' => 'Détails du test technique',
        'metadata' => 'Métadonnées',
        'form' => 'Formulaire du test technique',
        'lifecycle' => 'Cycle de vie',
        'history' => 'Historique',
    ],

    'fields' => [
        'job_application_id' => 'Candidature',
        'test_type' => 'Type de test',
        'modality' => 'Modalité',
        'direction' => 'Sens',
        'status' => 'Statut',
        'result' => 'Résultat',
        'received_at' => 'Date de réception',
        'scheduled_at' => 'Date prévue',
        'deadline_at' => 'Date limite de remise',
        'finished_at' => 'Date de fin',
        'result_communicated_at' => 'Date de communication du résultat',
        'source_url' => 'Lien vers le sujet',
        'delivery_url' => 'Lien vers la remise',
        'notes' => 'Notes',
        'created_at' => 'Créé le',
        'updated_at' => 'Mis à jour le',
        'started_at' => 'Date de début',
        'cancelled_at' => 'Date d’annulation',
        'occurred_at' => 'Date de l’événement',
    ],
    'validation' => [
        'finished_before_started' => 'La date de fin ne peut pas être antérieure à la date de début du test technique.',
        'action_not_allowed' => 'Cette action n’est pas autorisée.',
        'final_result_required' => 'Un résultat définitif est requis.',
        'comment_required' => 'Un commentaire est requis.',
        'modality_required' => 'La modalité est obligatoire.',
        'invalid_chronology' => 'Les dates ne respectent pas l’ordre chronologique autorisé.',
        'invalid_status_transition' => 'La transition de :from à :to n’est pas autorisée.',
        'application_change_with_activity_not_allowed' => 'La candidature ne peut pas être modifiée pour un test ayant une activité enregistrée.',
    ],

    'helpers' => [
        'received_at' => 'Si ce champ est vide, la date et l’heure actuelles seront utilisées.',
        'occurred_at' => 'Si ce champ est vide, la date et l’heure actuelles seront utilisées.',
    ],

    'filters' => [
        'from' => 'Du',
        'until' => 'Au',
    ],

    'history' => [
        'empty' => 'Aucun événement enregistré',
        'fields' => [
            'type' => 'Type d’événement',
            'status_from' => 'Statut précédent',
            'status_to' => 'Nouveau statut',
            'result_from' => 'Résultat précédent',
            'result_to' => 'Nouveau résultat',
            'changes' => 'Modifications',
        ],
    ],

    'notifications' => [
        'lifecycle_updated' => 'Cycle de vie mis à jour',
        'lifecycle_error' => 'Impossible de mettre à jour le test technique',
    ],
];
