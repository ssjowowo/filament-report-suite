<?php

namespace Ssjowowo\FilamentReportSuite\Tests\Fixtures\Resources;

use Filament\Resources\Resource;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\Author;

class AuthorResource extends Resource
{
    protected static ?string $model = Author::class;
}
