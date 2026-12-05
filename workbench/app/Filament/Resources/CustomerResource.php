<?php

namespace Workbench\App\Filament\Resources;

use Filament\Resources\Resource;
use Workbench\App\Models\Customer;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;
}
