<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Actions;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Ssjowowo\FilamentReportSuite\Filament\Resources\Reports\ReportResource;
use Ssjowowo\FilamentReportSuite\Models\Report;

/**
 * Saves a copy of a report (e.g. a system or shared report) as the user's own, to change it.
 */
class ReplicateReportAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'replicate';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-report-suite::reports.actions.replicate'));
        $this->icon(Heroicon::OutlinedDocumentDuplicate);
        $this->color('gray');
        $this->visible(fn (Report $record): bool => Gate::allows('replicate', $record) && Gate::allows('create', Report::class));
        $this->fillForm(fn (Report $record): array => [
            'name' => __('filament-report-suite::reports.actions.copy_name', ['name' => $record->displayName()]),
        ]);
        $this->schema([
            TextInput::make('name')
                ->label(__('filament-report-suite::reports.fields.name'))
                ->required()
                ->maxLength(255),
        ]);
        $this->modalSubmitActionLabel(__('filament-report-suite::reports.actions.replicate'));

        $this->action(function (Report $record, array $data): void {
            $copy = new Report([
                'panel' => Filament::getCurrentOrDefaultPanel()->getId(),
                'name' => $data['name'],
                'description' => $record->displayDescription(),
                'source' => $record->source,
                'definition' => $record->reportDefinition()->toArray(),
            ]);
            $copy->owner()->associate(Filament::auth()->user());
            $copy->save();

            $this->redirect(ReportResource::getUrl('edit', ['record' => $copy]));
        });
    }
}
