<?php

return [
    'model_label' => 'Entrevista',
    'plural_model_label' => 'Entrevistas',

    'actions' => [
        'create' => 'Crear entrevista',
        'view' => 'Vista de la entrevista',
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
    ],

    'fields' => [
        'job_application_id' => 'Postulación',
        'interview_at' => 'Fecha',
        'interview_type' => 'Tipo',
        'interview_modality' => 'Modalidad',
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
    ],

    'validation' => [
        'duplicate' => 'Ya existe una entrevista para esta postulación con la misma fecha y tipo.',
        'application_change_with_events_not_allowed' => 'No se puede cambiar la postulación de una entrevista que tiene eventos asociados.',
    ],
];
