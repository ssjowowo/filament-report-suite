<?php

namespace Ssjowowo\FilamentReportSuite\Policies;

use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;
use Ssjowowo\FilamentReportSuite\Models\Report;

/**
 * Reports are private to the user who created them unless they're global or shared. Replace this
 * policy with the `policies.report` config option (or `Gate::policy()` in your app) to customise access.
 */
class ReportPolicy
{
    public function viewAny(Model $user): bool
    {
        return true;
    }

    public function create(Model $user): bool
    {
        return true;
    }

    public function view(Model $user, Report $report): bool
    {
        return $report->isVisibleTo($user);
    }

    public function update(Model $user, Report $report): bool
    {
        return $report->isEditableBy($user);
    }

    public function delete(Model $user, Report $report): bool
    {
        return ! $report->isSystem() && $report->isOwnedBy($user);
    }

    public function deleteAny(Model $user): bool
    {
        return true;
    }

    /**
     * Saving a copy of the report as the user's own.
     */
    public function replicate(Model $user, Report $report): bool
    {
        return $this->view($user, $report);
    }

    /**
     * Sharing the report with users and roles.
     */
    public function share(Model $user, Report $report): bool
    {
        return ! $report->isSystem() && $report->isOwnedBy($user);
    }

    /**
     * Making reports and dashboards visible to everyone on the panel.
     */
    public function manageGlobal(Model $user): bool
    {
        return FilamentReportSuitePlugin::get()->canManageGlobalReports($user);
    }
}
