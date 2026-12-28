<?php

return [
    'navigation' => [
        'label' => 'Histórico',
    ],

    'model' => [
        'label' => 'evento',
        'plural_label' => 'eventos',
    ],

    'fields' => [
        'type' => 'Tipo',
        'communication_channel' => 'Canal de comunicación',
        'occurred_at' => 'Fecha del evento',
        'title' => 'Título',
        'body' => 'Detalle',
        'status_from' => 'Estado anterior',
        'status_to' => 'Estado nuevo',
        'next_action_at' => 'Fecha próxima acción',
        'created_at' => 'Creado',
        'updated_at' => 'Actualizado',
    ],

    'types' => [
        'status_changed' => 'Cambio de estado',
        'application_sent' => 'Candidatura enviada',
        'communication_sent' => 'Comunicación enviada',
        'communication_received' => 'Comunicación recibida',
        'inquiry_sent' => 'Consulta enviada',
        'response_received' => 'Respuesta recibida',
        'technical_test' => 'Prueba técnica',
        'interview_completed' => 'Entrevista realizada',
        'interview_scheduled' => 'Entrevista programada',
        'interview_registered' => 'Entrevista registrada',
        'interview_rescheduled' => 'Entrevista reprogramada',
        'interview_deadline_changed' => 'Fecha límite de entrevista modificada',
        'interview_result_received' => 'Resultado de entrevista recibido',
        'interview_cancelled' => 'Entrevista cancelada',
        'technical_assessment_registered' => 'Prueba técnica registrada',
        'technical_assessment_rescheduled' => 'Prueba técnica reprogramada',
        'technical_assessment_deadline_changed' => 'Fecha límite de prueba técnica modificada',
        'technical_assessment_completed' => 'Prueba técnica realizada',
        'technical_assessment_result_received' => 'Resultado de prueba técnica recibido',
        'technical_assessment_cancelled' => 'Prueba técnica cancelada',
        'follow_up_sent' => 'Seguimiento enviado',
        'paused' => 'Candidatura pausada',
        'rejected' => 'Candidatura descartada',
        'reopened' => 'Candidatura reabierta',
        'hired' => 'Contratado',
        'manual_note' => 'Nota manual',
    ],

    'actions' => [
        'create' => 'Crear evento',
        'view' => 'Vista del evento',
    ],

    'validation' => [
        'occurred_at_min_date' => 'No se puede ejecutar esta acción porque la fecha actual es anterior a la fecha de creación de la postulación.',
        'legacy_status_not_allowed' => 'No se permite asignar un estado de destino obsoleto a un evento.',
        'interview_not_attached_to_application' => 'La entrevista seleccionada no pertenece a esta postulación.',
        'communication_channel_required' => 'El canal de comunicación es obligatorio para este tipo de evento.',
        'interview_event_managed_automatically' => 'Los eventos del ciclo de vida de las entrevistas se gestionan automáticamente y no pueden crearse, modificarse ni eliminarse manualmente.',
        'technical_assessment_not_attached_to_application' => 'La prueba técnica seleccionada no pertenece a esta postulación.',
        'multiple_resource_associations_not_allowed' => 'Un evento no puede asociarse simultáneamente a una entrevista y a una prueba técnica.',
        'event_managed_automatically' => 'Los eventos gestionados automáticamente no pueden crearse, modificarse ni eliminarse manualmente.',
    ],

    'empty' => 'Todavía no hay eventos registrados.',
];
