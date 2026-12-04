<?php

namespace Ssjowowo\FilamentReportSuite\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Access to a report or dashboard given to a user or role.
 *
 * @property int $id
 * @property string $shareable_type
 * @property int|string $shareable_id
 * @property string $recipient_type
 * @property int|string $recipient_id
 * @property bool $can_edit
 */
class Share extends Model
{
    protected $fillable = [
        'recipient_type',
        'recipient_id',
        'can_edit',
    ];

    public function getTable(): string
    {
        return config('filament-report-suite.table_prefix').'shares';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'can_edit' => 'boolean',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function shareable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function recipient(): MorphTo
    {
        return $this->morphTo();
    }
}
