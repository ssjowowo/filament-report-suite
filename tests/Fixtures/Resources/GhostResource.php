<?php

namespace Ssjowowo\FilamentReportSuite\Tests\Fixtures\Resources;

use Filament\Resources\Resource;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\Ghost;

class GhostResource extends Resource
{
    protected static ?string $model = Ghost::class;
}
