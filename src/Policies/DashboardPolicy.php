<?php

namespace Ssjowowo\FilamentReportSuite\Policies;

use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;
use Ssjowowo\FilamentReportSuite\Models\Dashboard;

/**
 * Dashboards are private to the user who created them unless they're global or shared. Each
 * widget also checks that the viewer may see its report. Replace this policy with the
 * `policies.dashboard` config option to customise access.
 */
class DashboardPolicy
{
    public function viewAny(Model $user): bool
    {
        return true;
    }

    public function create(Model $user): bool
    {
        return true;
    }

    public function view(Model $user, Dashboard $dashboard): bool
    {
        return $dashboard->isVisibleTo($user);
    }

    public function update(Model $user, Dashboard $dashboard): bool
    {
        return $dashboard->isEditableBy($user);
    }

    public function delete(Model $user, Dashboard $dashboard): bool
    {
        return $dashboard->isOwnedBy($user);
    }

    public function deleteAny(Model $user): bool
    {
        return true;
    }

    public function share(Model $user, Dashboard $dashboard): bool
    {
        return $dashboard->isOwnedBy($user);
    }

    public function manageGlobal(Model $user): bool
    {
        return FilamentReportSuitePlugin::get()->canManageGlobalReports($user);
    }
}
