<?php

namespace Ssjowowo\FilamentReportSuite\Filament\Actions;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;
use Ssjowowo\FilamentReportSuite\Models\Report;
use Ssjowowo\FilamentReportSuite\Models\Share;
use Ssjowowo\FilamentReportSuite\Sharing\ShareRecipients;

/**
 * Shares a report or dashboard with users and roles, or with everyone on the panel.
 */
class ShareAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'share';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-report-suite::reports.sharing.action'));
        $this->icon(Heroicon::OutlinedShare);
        $this->color('gray');
        $this->modalHeading(fn (Report|Dashboard $record): string => __('filament-report-suite::reports.sharing.heading', [
            'name' => $record instanceof Report ? $record->displayName() : $record->name,
        ]));
        $this->modalSubmitActionLabel(__('filament-report-suite::reports.sharing.save'));
        $this->visible(fn (Report|Dashboard $record): bool => Gate::allows('share', $record));

        $this->fillForm(fn (Report|Dashboard $record): array => [
            'is_global' => $record->is_global,
            'recipients' => $record->shares
                ->map(fn (Share $share): array => [
                    'type' => $share->recipient_type === static::userMorphClass() ? 'user' : 'role',
                    'recipient' => $share->recipient_id,
                    'can_edit' => $share->can_edit,
                ])
                ->all(),
        ]);

        $this->schema([
            Toggle::make('is_global')
                ->label(__('filament-report-suite::reports.sharing.is_global'))
                ->helperText(__('filament-report-suite::reports.sharing.is_global_help'))
                ->visible(fn (Report|Dashboard $record): bool => Gate::allows('manageGlobal', $record::class)),
            Repeater::make('recipients')
                ->label(__('filament-report-suite::reports.sharing.recipients'))
                ->schema([
                    ToggleButtons::make('type')
                        ->hiddenLabel()
                        ->options([
                            'user' => __('filament-report-suite::reports.sharing.user'),
                            'role' => __('filament-report-suite::reports.sharing.role'),
                        ])
                        ->default('user')
                        ->inline()
                        ->grouped()
                        ->live()
                        ->visible(fn (): bool => static::recipients()->supportsRoles()),
                    Select::make('recipient')
                        ->hiddenLabel()
                        ->placeholder(fn (Get $get): string => ($get('type') ?? 'user') === 'role'
                            ? __('filament-report-suite::reports.sharing.choose_role')
                            : __('filament-report-suite::reports.sharing.choose_user'))
                        ->searchable()
                        ->getSearchResultsUsing(fn (Get $get, string $search): array => ($get('type') ?? 'user') === 'role'
                            ? array_filter(static::recipients()->roleOptions(), fn (string $label): bool => str_contains(mb_strtolower($label), mb_strtolower($search)))
                            : static::recipients()->searchUsers($search, Filament::auth()->user()))
                        ->getOptionLabelUsing(fn (Get $get, mixed $value): ?string => ($get('type') ?? 'user') === 'role'
                            ? static::recipients()->roleOptions()[$value] ?? null
                            : static::recipients()->userLabels([$value])[$value] ?? null)
                        ->options(fn (Get $get): array => ($get('type') ?? 'user') === 'role' ? static::recipients()->roleOptions() : [])
                        ->required(),
                    Toggle::make('can_edit')
                        ->label(__('filament-report-suite::reports.sharing.can_edit'))
                        ->inline(false)
                        ->visible(fn (Report|Dashboard $record): bool => ! ($record instanceof Report && $record->isSystem())),
                ])
                ->columns(3)
                ->defaultItems(0)
                ->addActionLabel(__('filament-report-suite::reports.sharing.add_recipient')),
        ]);

        $this->action(function (Report|Dashboard $record, array $data): void {
            static::share($record, $data);

            Notification::make()
                ->title(__('filament-report-suite::reports.sharing.saved'))
                ->success()
                ->send();
        });
    }

    /**
     * Replaces the record's shares with the given recipients.
     *
     * @param  array{is_global?: bool, recipients?: array<array-key, array{type?: string|null, recipient?: mixed, can_edit?: bool}>}  $data
     */
    public static function share(Report|Dashboard $record, array $data): void
    {
        $user = Filament::auth()->user();
        $roleModel = static::recipients()->roleModel();
        $shares = [];

        foreach ($data['recipients'] ?? [] as $recipient) {
            if (blank($recipient['recipient'] ?? null)) {
                continue;
            }

            $isRole = ($recipient['type'] ?? 'user') === 'role' && $roleModel !== null;
            $type = $isRole ? (new $roleModel)->getMorphClass() : static::userMorphClass();

            if (! $isRole && $user instanceof Model && (string) $recipient['recipient'] === (string) $user->getKey()) {
                continue;
            }

            $key = $type.':'.$recipient['recipient'];
            $shares[$key] = [
                'recipient_type' => $type,
                'recipient_id' => $recipient['recipient'],
                'can_edit' => ($shares[$key]['can_edit'] ?? false) || (bool) ($recipient['can_edit'] ?? false),
            ];
        }

        DB::transaction(function () use ($record, $data, $shares): void {
            if (array_key_exists('is_global', $data) && $user = Filament::auth()->user()) {
                if (Gate::forUser($user)->allows('manageGlobal', $record::class)) {
                    $record->forceFill(['is_global' => (bool) $data['is_global']])->save();
                }
            }

            $record->shares()->delete();
            $record->shares()->createMany(array_values($shares));
        });

        $record->unsetRelation('shares');
    }

    protected static function userMorphClass(): string
    {
        $model = static::recipients()->userModel();

        return (new $model)->getMorphClass();
    }

    protected static function recipients(): ShareRecipients
    {
        return app(ShareRecipients::class);
    }
}
