<?php

namespace App\Filament\Resources\TechnicalAssessments\Pages;

use App\Filament\Resources\TechnicalAssessments\TechnicalAssessmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTechnicalAssessment extends CreateRecord
{
    protected static string $resource = TechnicalAssessmentResource::class;

    protected ?bool $hasDatabaseTransactions = true;
}
