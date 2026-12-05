<?php

namespace Workbench\App\Filament\Resources;

use Filament\Resources\Resource;
use Workbench\App\Models\Country;

class CountryResource extends Resource
{
    protected static ?string $model = Country::class;
}
