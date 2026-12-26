<?php

namespace App\Filament\Resources\TechnicalAssessments\RelationManagers;

use App\Enums\TechnicalAssessmentDirection;
use App\Enums\TechnicalAssessmentEventType;
use App\Enums\TechnicalAssessmentModality;
use App\Enums\TechnicalAssessmentResult;
use App\Enums\TechnicalAssessmentStatus;
use App\Enums\TechnicalAssessmentType;
use App\Models\TechnicalAssessmentEvent;
use Carbon\Exceptions\InvalidFormatException;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class TechnicalAssessmentEventsRelationManager extends RelationManager
{
    protected static string $relationship = 'history';

    public static function getTitle(
        Model $ownerRecord,
        string $pageClass,
    ): string {
        return __('technical-assessments.sections.history');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('occurred_at')
                    ->label(__('technical-assessments.fields.occurred_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->wrapHeader(),

                TextColumn::make('type')
                    ->label(__('technical-assessments.history.fields.type'))
                    ->formatStateUsing(
                        fn (TechnicalAssessmentEventType|string|null $state): ?string => $state instanceof TechnicalAssessmentEventType
                            ? $state->label()
                            : TechnicalAssessmentEventType::tryFrom($state ?? '')?->label() ?? $state,
                    )
                    ->badge()
                    ->color(
                        fn (TechnicalAssessmentEventType|string|null $state): string => $state instanceof TechnicalAssessmentEventType
                            ? $state->color()
                            : TechnicalAssessmentEventType::tryFrom($state ?? '')?->color() ?? 'gray',
                    )
                    ->sortable(),

                TextColumn::make('status_from')
                    ->label(__('technical-assessments.history.fields.status_from'))
                    ->formatStateUsing(
                        fn (TechnicalAssessmentStatus|string|null $state): ?string => $state instanceof TechnicalAssessmentStatus
                            ? $state->label()
                            : TechnicalAssessmentStatus::tryFrom($state ?? '')?->label() ?? $state,
                    )
                    ->badge()
                    ->color(
                        fn (TechnicalAssessmentStatus|string|null $state): string => $state instanceof TechnicalAssessmentStatus
                            ? $state->color()
                            : TechnicalAssessmentStatus::tryFrom($state ?? '')?->color() ?? 'gray',
                    )
                    ->placeholder('-')
                    ->wrapHeader(),

                TextColumn::make('status_to')
                    ->label(__('technical-assessments.history.fields.status_to'))
                    ->formatStateUsing(
                        fn (TechnicalAssessmentStatus|string|null $state): ?string => $state instanceof TechnicalAssessmentStatus
                            ? $state->label()
                            : TechnicalAssessmentStatus::tryFrom($state ?? '')?->label() ?? $state,
                    )
                    ->badge()
                    ->color(
                        fn (TechnicalAssessmentStatus|string|null $state): string => $state instanceof TechnicalAssessmentStatus
                            ? $state->color()
                            : TechnicalAssessmentStatus::tryFrom($state ?? '')?->color() ?? 'gray',
                    )
                    ->placeholder('-')
                    ->wrapHeader(),

                TextColumn::make('result_from')
                    ->label(__('technical-assessments.history.fields.result_from'))
                    ->formatStateUsing(
                        fn (TechnicalAssessmentResult|string|null $state): ?string => $state instanceof TechnicalAssessmentResult
                            ? $state->label()
                            : TechnicalAssessmentResult::tryFrom($state ?? '')?->label() ?? $state,
                    )
                    ->badge()
                    ->color(
                        fn (TechnicalAssessmentResult|string|null $state): string => $state instanceof TechnicalAssessmentResult
                            ? $state->color()
                            : TechnicalAssessmentResult::tryFrom($state ?? '')?->color() ?? 'info',
                    )
                    ->placeholder('-')
                    ->wrapHeader()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('result_to')
                    ->label(__('technical-assessments.history.fields.result_to'))
                    ->formatStateUsing(
                        fn (TechnicalAssessmentResult|string|null $state): ?string => $state instanceof TechnicalAssessmentResult
                            ? $state->label()
                            : TechnicalAssessmentResult::tryFrom($state ?? '')?->label() ?? $state,
                    )
                    ->badge()
                    ->color(
                        fn (TechnicalAssessmentResult|string|null $state): string => $state instanceof TechnicalAssessmentResult
                            ? $state->color()
                            : TechnicalAssessmentResult::tryFrom($state ?? '')?->color() ?? 'info',
                    )
                    ->placeholder('-')
                    ->wrapHeader(),

                TextColumn::make('changes')
                    ->label(__('technical-assessments.history.fields.changes'))
                    ->state(
                        fn (TechnicalAssessmentEvent $record): array => self::formatChanges($record->changes),
                    )
                    ->listWithLineBreaks()
                    ->wrap()
                    ->placeholder('-'),

                TextColumn::make('notes')
                    ->label(__('technical-assessments.fields.notes'))
                    ->wrap()
                    ->placeholder('-'),

                TextColumn::make('created_at')
                    ->label(__('technical-assessments.fields.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('technical-assessments.history.fields.type'))
                    ->options(TechnicalAssessmentEventType::options()),

                SelectFilter::make('status_to')
                    ->label(__('technical-assessments.history.fields.status_to'))
                    ->options(TechnicalAssessmentStatus::options()),

                SelectFilter::make('result_to')
                    ->label(__('technical-assessments.history.fields.result_to'))
                    ->options(TechnicalAssessmentResult::options()),
            ])
            ->defaultSort(
                fn (Builder $query): Builder => $query
                    ->orderBy('occurred_at', 'desc')
                    ->orderBy('id', 'desc'),
            )
            ->emptyStateHeading(
                __('technical-assessments.history.empty'),
            )
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }

    private static function formatChanges(?array $changes): array
    {
        if (empty($changes)) {
            return [];
        }

        $formatted = [];

        foreach ($changes as $field => $change) {
            if (in_array($field, ['status', 'result'], true)) {
                continue;
            }

            if (! is_array($change)) {
                continue;
            }

            $labelKey = "technical-assessments.fields.{$field}";
            $label = __($labelKey);

            if ($label === $labelKey) {
                $label = $field;
            }

            $previous = self::formatValue(
                $field,
                $change['old'] ?? null,
            );

            $current = self::formatValue(
                $field,
                $change['new'] ?? null,
            );

            $formatted[] = "{$label}: {$previous} → {$current}";
        }

        return $formatted;
    }

    private static function formatValue(
        string $field,
        mixed $value,
    ): string {
        if ($value === null || $value === '') {
            return '-';
        }

        if (! is_scalar($value)) {
            return json_encode(
                $value,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ) ?: '-';
        }

        $value = (string) $value;

        return match ($field) {
            'test_type' => TechnicalAssessmentType::tryFrom($value)?->label() ?? $value,

            'modality' => TechnicalAssessmentModality::tryFrom($value)?->label() ?? $value,

            'direction' => TechnicalAssessmentDirection::tryFrom($value)?->label() ?? $value,

            'received_at',
            'scheduled_at',
            'deadline_at',
            'started_at',
            'finished_at',
            'result_communicated_at',
            'cancelled_at' => self::formatDate($value),

            default => $value,
        };
    }

    private static function formatDate(string $value): string
    {
        try {
            return Carbon::parse($value)->format('d/m/Y H:i');
        } catch (InvalidFormatException) {
            return $value;
        }
    }
}
