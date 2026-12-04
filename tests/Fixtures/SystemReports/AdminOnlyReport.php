<?php

namespace Ssjowowo\FilamentReportSuite\Tests\Fixtures\SystemReports;

use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\SystemReports\SystemReport;

class AdminOnlyReport extends SystemReport
{
    public function name(): string
    {
        return 'Admin only';
    }

    public function definition(): array
    {
        return [
            'source' => 'author',
            'columns' => [['field' => 'name']],
        ];
    }

    public function canView(Model $user): bool
    {
        return (bool) $user->getAttribute('is_admin');
    }
}
