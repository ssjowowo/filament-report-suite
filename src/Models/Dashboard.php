<?php

namespace Ssjowowo\FilamentReportSuite\Models;

use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\Dashboards\DashboardWidget;
use Ssjowowo\FilamentReportSuite\Models\Concerns\IsShareable;

/**
 * @property int $id
 * @property string $panel
 * @property string $name
 * @property string|null $description
 * @property list<array<string, mixed>> $widgets
 */
class Dashboard extends Model
{
    use IsShareable;

    protected $fillable = [
        'panel',
        'name',
        'description',
        'widgets',
    ];

    public function getTable(): string
    {
        return config('filament-report-suite.table_prefix').'dashboards';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'widgets' => 'array',
            'is_global' => 'boolean',
        ];
    }

    /**
     * @return list<DashboardWidget>
     */
    public function dashboardWidgets(): array
    {
        return array_values(array_map(DashboardWidget::fromArray(...), array_filter($this->widgets ?? [], is_array(...))));
    }
}
