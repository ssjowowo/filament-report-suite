<?php

namespace Workbench\App\Filament\Resources;

use Filament\Resources\Resource;
use Workbench\App\Models\Order;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;
}
