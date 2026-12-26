<?php

return [
    'model_label' => 'Postulación',
    'plural_model_label' => 'Postulaciones',

    'sections' => [
        'main' => 'Información principal',
        'offer' => 'Oferta',
        'candidate_materials' => 'Material enviado',
        'follow_up' => 'Seguimiento',
        'form' => 'Formulario de postulación',
        'details' => 'Detalles de la postulación',
        'metadata' => 'Metadatos',
        'snapshot' => 'Snapshot de la candidatura',
        'offer_snapshot' => 'Oferta archivada',
        'application_form_snapshot' => 'Formulario enviado',
    ],

    'fields' => [
        'job_title' => 'Oferta',
        'job_url' => 'URL de la oferta',
        'source' => 'Fuente',
        'status' => 'Estado',
        'rejection_reason' => 'Motivo de descarte',
        'sent_at' => 'Fecha de envío',
        'location' => 'Ubicación',
        'work_mode' => 'Modalidad',
        'salary' => 'Salario',
        'salary_min' => 'Salario mínimo',
        'salary_max' => 'Salario máximo',
        'salary_expectation' => 'Expectativa salarial',
        'minimum' => 'Mínimo',
        'maximum' => 'Máximo',
        'currency' => 'Moneda',
        'language' => 'Idioma',
        'main_stack' => 'Stack principal',
        'cv_version_id' => 'CV enviado',
        'dossier_sent' => 'Dosier',
        'technical_dossier_version_preview' => 'Dosier asignado',
        'no_active_dossier_for_cv_language' => 'No hay dosier activo para el idioma del CV seleccionado.',
        'adaptation_summary' => 'Resumen de adaptación',
        'next_step' => 'Próximo paso',
        'next_action_at' => 'Fecha próxima acción',
        'technical_dossier_version_id' => 'Versión de dosier enviada',
        'next_action_urgency' => 'Urgencia',
        'created_at' => 'Creado',
        'updated_at' => 'Actualizado',
        'salary_conversion' => 'Conversión',
        'offer_snapshot' => 'Contenido completo de la oferta',
        'offer_snapshot_at' => 'Oferta archivada el',
        'application_form_import' => 'Importar formulario desde JSON',
        'application_form_snapshot' => 'Preguntas y respuestas',
        'application_form_question' => 'Pregunta',
        'application_form_answer' => 'Respuesta',
    ],

    'salary_conversion' => [
        'equivalent' => 'Equivalente aproximado: :amount',
        'rate_unavailable' => 'No hay un tipo de cambio guardado para esta moneda.',
    ],

    'validation' => [
        'duplicate' => 'Ya existe una postulación para esta empresa, oferta y URL.',
        'cv_version_unique' => 'Este CV ya está asociado a otra postulación.',
        'salary_max_requires_min' => 'No puedes indicar un salario máximo sin indicar un salario mínimo.',
        'salary_max_gte_min' => 'El salario máximo debe ser igual o superior al salario mínimo.',
        'salary_expectation_max_requires_min' => 'No puedes indicar una expectativa salarial máxima sin indicar una mínima.',
        'salary_expectation_max_gte_min' => 'La expectativa salarial máxima debe ser igual o superior a la mínima.',
        'invalid_status_transition' => 'No se permite cambiar el estado de «:from» a «:to».',
        'legacy_status_not_allowed' => 'No se permite asignar un estado obsoleto a una postulación.',
        'follow_up_not_allowed' => 'No se permite registrar un seguimiento cuando la postulación está en estado «:status».',
        'stale_follow_up' => 'Los datos de seguimiento han cambiado desde que abriste el formulario. Cierra la ventana y vuelve a abrirla antes de continuar.',
        'communication_status_change_not_allowed' => 'Esta comunicación no permite modificar el estado actual de la postulación.',
        'communication_occurred_at_max_date' => 'La fecha y hora de la comunicación no pueden ser posteriores al momento actual.',
        'multiple_follow_up_owners_not_allowed' => 'El seguimiento automático no puede estar asociado simultáneamente a una entrevista y a una prueba técnica.',
    ],

    'actions' => [
        'mark_as_sent' => 'Marcar como enviada',
        'mark_as_responded' => 'Marcar como respondida',
        'mark_as_technical_test' => 'Marcar prueba técnica',
        'mark_follow_up_sent' => 'Seguimiento enviado',
        'pause_application' => 'Pausar candidatura',
        'reject_application' => 'Descartar candidatura',
        'mark_as_hired' => 'Marcar como contratada',
        'reopen_application' => 'Reabrir candidatura',
        'view' => 'Ver',
        'import_application_form' => 'Importar JSON',
        'add_application_form_item' => 'Añadir pregunta y respuesta',
        'inquiry_sent' => 'Consulta enviada',
        'register_communication' => 'Registrar comunicación',
    ],

    'quick_actions' => [
        'fields' => [
            'next_step' => 'Próximo paso',
            'next_action_at' => 'Fecha próxima acción',
            'notes_to_append' => 'Notas a añadir',
            'status_to' => 'Nuevo estado',
            'inquiry_message' => 'Contenido de la consulta',
            'communication_direction' => 'Dirección',
            'communication_type' => 'Tipo de comunicación',
            'communication_channel' => 'Canal',
            'communication_detail' => 'Contenido de la comunicación',
        ],

        'sections' => [
            'communication_follow_up' => 'Estado y seguimiento',
        ],

        'helpers' => [
            'communication_occurred_at' => 'Si se deja vacío, se utilizarán la fecha y hora del registro.',
            'communication_no_status_change' => 'Sin cambio de estado',
        ],

        'next_steps' => [
            'send_application' => 'Enviar candidatura',
            'send_follow_up' => 'Enviar seguimiento',
            'review_response' => 'Revisar respuesta / preparar siguiente paso',
            'prepare_interview' => 'Preparar entrevista',
            'complete_technical_test' => 'Realizar prueba técnica',
            'wait_for_feedback' => 'Esperar feedback',
            'wait_after_follow_up' => 'Esperar respuesta tras seguimiento',
            'review_paused_application' => 'Revisar candidatura pausada',
            'reopened_application' => 'Retomar seguimiento de la candidatura',
            'wait_for_inquiry_response' => 'Esperar respuesta a la consulta',
        ],
    ],

    'application_form_import' => [
        'helper' => 'Pega aquí el JSON generado por el agente para convertirlo en preguntas y respuestas editables.',
        'success' => 'Formulario importado correctamente.',
        'invalid_json' => 'El contenido pegado no es un JSON válido.',
        'invalid_structure' => 'El JSON debe ser una lista de objetos con los campos "question" y "answer".',
    ],

    'reminders' => [
        'next_action' => [
            'title' => ':company · :job',
            'view' => 'Ver candidatura',
        ],
    ],
];
