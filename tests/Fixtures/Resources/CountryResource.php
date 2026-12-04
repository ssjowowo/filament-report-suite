<?php

namespace Ssjowowo\FilamentReportSuite\Tests\Fixtures\Resources;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\Country;

class CountryResource extends Resource
{
    protected static ?string $model = Country::class;

    /**
     * Countries with the code "XX" are hidden from users, to test that joins respect resource scoping.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('code', '!=', 'XX');
    }
}
