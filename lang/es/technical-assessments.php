<?php

return [
    'model_label' => 'Prueba técnica',
    'plural_model_label' => 'Pruebas técnicas',

    'actions' => [
        'create' => 'Crear prueba técnica',
        'view' => 'Ver prueba técnica',
        'open_details' => 'Abrir detalle completo',
        'lifecycle' => 'Ciclo de vida',
        'registered' => 'Registrar prueba',
        'rescheduled' => 'Reprogramar prueba',
        'deadline_changed' => 'Cambiar fecha límite',
        'started' => 'Iniciar prueba',
        'completed' => 'Completar prueba',
        'waiting_feedback' => 'Esperar respuesta',
        'result_received' => 'Registrar resultado',
        'cancelled' => 'Cancelar prueba',
        'comment_added' => 'Añadir comentario',
        'details_updated' => 'Actualizar detalles',
        'cancel_description' => '¿Deseas cancelar esta prueba técnica?',
    ],

    'empty' => [
        'heading' => 'No hay pruebas técnicas registradas',
        'description' => 'Crea una prueba técnica para empezar.',
    ],

    'sections' => [
        'main' => 'Información principal',
        'dates' => 'Fechas',
        'documentation' => 'Documentación',
        'details' => 'Detalles de la prueba técnica',
        'metadata' => 'Metadatos',
        'form' => 'Formulario de prueba técnica',
        'lifecycle' => 'Ciclo de vida',
        'history' => 'Historial',
    ],

    'fields' => [
        'job_application_id' => 'Postulación',
        'test_type' => 'Tipo de prueba',
        'modality' => 'Modalidad',
        'direction' => 'Dirección',
        'status' => 'Estado',
        'result' => 'Resultado',
        'received_at' => 'Fecha de recepción',
        'scheduled_at' => 'Fecha programada',
        'deadline_at' => 'Fecha límite de entrega',
        'finished_at' => 'Fecha de finalización',
        'result_communicated_at' => 'Fecha de comunicación del resultado',
        'source_url' => 'Enlace al enunciado',
        'delivery_url' => 'Enlace a la entrega',
        'notes' => 'Notas',
        'created_at' => 'Creado',
        'updated_at' => 'Actualizado',
        'started_at' => 'Fecha de inicio',
        'cancelled_at' => 'Fecha de cancelación',
        'occurred_at' => 'Fecha del evento',
    ],
    'validation' => [
        'finished_before_started' => 'La fecha de finalización no puede ser anterior a la fecha de inicio de la prueba técnica.',
        'action_not_allowed' => 'Esta acción no está permitida.',
        'final_result_required' => 'Debes seleccionar un resultado definitivo.',
        'comment_required' => 'Debes introducir un comentario.',
        'modality_required' => 'La modalidad es obligatoria.',
        'invalid_chronology' => 'Las fechas no respetan el orden cronológico permitido.',
        'invalid_status_transition' => 'No se permite la transición de :from a :to.',
        'application_change_with_activity_not_allowed' => 'No se puede cambiar la postulación de una prueba con actividad registrada.',
    ],

    'helpers' => [
        'received_at' => 'Si se deja vacía, se utilizará la fecha y hora actuales.',
        'occurred_at' => 'Si se deja vacía, se utilizará la fecha y hora actuales.',
    ],

    'filters' => [
        'from' => 'Desde',
        'until' => 'Hasta',
    ],

    'history' => [
        'empty' => 'No hay eventos registrados',
        'fields' => [
            'type' => 'Tipo de evento',
            'status_from' => 'Estado anterior',
            'status_to' => 'Estado nuevo',
            'result_from' => 'Resultado anterior',
            'result_to' => 'Resultado nuevo',
            'changes' => 'Cambios',
        ],
    ],

    'notifications' => [
        'lifecycle_updated' => 'Ciclo de vida actualizado',
        'lifecycle_error' => 'No se pudo actualizar la prueba técnica',
    ],
];
