<?php

namespace Ssjowowo\FilamentReportSuite\Tests\Fixtures\SystemReports;

use Ssjowowo\FilamentReportSuite\SystemReports\SystemReport;

class PostsByStatus extends SystemReport
{
    public function name(): string
    {
        return app()->getLocale() === 'el' ? 'Άρθρα ανά κατάσταση' : 'Posts by status';
    }

    public function description(): ?string
    {
        return 'How many posts are in each status';
    }

    public function definition(): array
    {
        return [
            'type' => 'summary',
            'source' => 'post',
            'groups' => [['key' => 'status', 'field' => 'status']],
            'aggregates' => [['key' => 'posts', 'function' => 'count']],
            'sorts' => [['field' => 'status']],
            'chart' => ['type' => 'bar'],
        ];
    }
}
