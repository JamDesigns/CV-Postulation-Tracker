<?php

return [
    'model_label' => 'Entrevista',
    'plural_model_label' => 'Entrevistas',

    'actions' => [
        'create' => 'Crear entrevista',
        'view' => 'Vista de la entrevista',
        'lifecycle' => 'Ciclo de vida',
        'rescheduled' => 'Reprogramar entrevista',
        'deadline_changed' => 'Modificar fecha límite',
        'started' => 'Iniciar entrevista',
        'completed' => 'Registrar realización',
        'waiting_feedback' => 'Esperar respuesta',
        'result_received' => 'Registrar resultado',
        'cancelled' => 'Cancelar entrevista',
        'comment_added' => 'Añadir comentario',
        'cancel_description' => 'La entrevista quedará cancelada y se conservará su historial.',
    ],

    'empty' => [
        'heading' => 'No hay entrevistas registradas',
        'description' => 'Crea una entrevista para empezar.',
    ],

    'sections' => [
        'main' => 'Información principal',
        'preparation' => 'Preparación',
        'result' => 'Resultado',
        'details' => 'Detalles de la entrevista',
        'metadata' => 'Metadatos',
        'form' => 'Formulario de entrevista',
        'lifecycle' => 'Ciclo de vida',
        'history' => 'Historial',
        'notes' => 'Notas',
    ],

    'fields' => [
        'job_application_id' => 'Postulación',
        'interview_at' => 'Fecha programada',
        'interview_type' => 'Tipo',
        'interview_modality' => 'Modalidad',
        'scheduling_type' => 'Tipo de planificación',
        'status' => 'Estado',
        'received_at' => 'Fecha de recepción',
        'deadline_at' => 'Fecha límite',
        'started_at' => 'Fecha de inicio',
        'finished_at' => 'Fecha de realización',
        'result_communicated_at' => 'Fecha de comunicación del resultado',
        'cancelled_at' => 'Fecha de cancelación',
        'occurred_at' => 'Fecha del acontecimiento',
        'platform' => 'Plataforma',
        'meeting_url' => 'Enlace de acceso',
        'people' => 'Personas',
        'expected_questions' => 'Preguntas esperadas',
        'strengths_to_defend' => 'Fortalezas a defender',
        'risks_to_clarify' => 'Riesgos a aclarar',
        'result' => 'Resultado',
        'notes' => 'Notas',
        'created_at' => 'Creado',
        'updated_at' => 'Actualizado',
        'interview_from' => 'Desde',
        'interview_until' => 'Hasta',
        'deadline_from' => 'Fecha límite desde',
        'deadline_until' => 'Fecha límite hasta',
    ],

    'helpers' => [
        'received_at' => 'Fecha en la que se recibió la convocatoria o invitación.',
        'occurred_at' => 'Si se deja vacío, se utilizará la fecha y hora actuales.',
    ],

    'history' => [
        'empty' => 'No hay acontecimientos registrados.',
        'fields' => [
            'type' => 'Acontecimiento',
            'status_from' => 'Estado anterior',
            'status_to' => 'Estado posterior',
            'result_from' => 'Resultado anterior',
            'result_to' => 'Resultado posterior',
            'changes' => 'Cambios',
        ],
    ],

    'notifications' => [
        'lifecycle_updated' => 'Entrevista actualizada correctamente.',
        'lifecycle_error' => 'No se ha podido guardar la operación de la entrevista.',
    ],

    'validation' => [
        'duplicate' => 'Ya existe una entrevista para esta postulación con la misma fecha y tipo.',
        'application_change_with_events_not_allowed' => 'No se puede cambiar la postulación de una entrevista que tiene eventos asociados.',
        'invalid_status_transition' => 'No se puede cambiar el estado de :from a :to.',
        'action_not_allowed' => 'Esta acción no está permitida en el estado o tipo de planificación actual.',
        'final_result_required' => 'Debe seleccionar un resultado definitivo.',
        'comment_required' => 'Debe introducir un comentario.',
        'invalid_chronology' => 'La fecha indicada no respeta la cronología de la entrevista o de la postulación.',
    ],
];
