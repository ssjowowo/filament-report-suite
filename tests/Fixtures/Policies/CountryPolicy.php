<?php

namespace Ssjowowo\FilamentReportSuite\Tests\Fixtures\Policies;

use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\User;

class CountryPolicy
{
    public static bool $canViewAny = true;

    public function viewAny(User $user): bool
    {
        return static::$canViewAny;
    }
}
