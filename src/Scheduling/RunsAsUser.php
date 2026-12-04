<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Ssjowowo\FilamentReportSuite\Sharing\ShareRecipients;
use Ssjowowo\FilamentReportSuite\Sources\SourceRegistry;

/**
 * Runs code as a user on a panel, outside a request: with their access and in their language.
 */
class RunsAsUser
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function run(string $panelId, Model $user, Closure $callback): mixed
    {
        if (! $user instanceof Authenticatable) {
            throw new InvalidArgumentException('Reports can only be run as users that can sign in.');
        }

        $panel = Filament::getPanel($panelId);
        $previousPanel = Filament::getCurrentPanel();
        $guardName = $panel->getAuthGuard();
        $previousGuardName = Auth::getDefaultDriver();
        $guard = Auth::guard($guardName);
        $previousUser = $guard->hasUser() ? $guard->user() : null;
        $previousLocale = app()->getLocale();

        Filament::setCurrentPanel($panel);
        Auth::shouldUse($guardName);
        $guard->setUser($user);
        app()->setLocale($this->localeOf($user) ?? $previousLocale);
        $this->flush();

        try {
            return $callback();
        } finally {
            if ($previousUser !== null) {
                $guard->setUser($previousUser);
            } elseif (method_exists($guard, 'forgetUser')) {
                $guard->forgetUser();
            }

            Auth::shouldUse($previousGuardName);
            Filament::setCurrentPanel($previousPanel);
            app()->setLocale($previousLocale);
            $this->flush();
        }
    }

    public function localeOf(Model $user): ?string
    {
        if ($user instanceof HasLocalePreference) {
            return $user->preferredLocale();
        }

        $locale = $user->getAttribute((string) config('filament-report-suite.scheduling.user_locale_attribute', 'locale'));

        return is_string($locale) && $locale !== '' ? $locale : null;
    }

    protected function flush(): void
    {
        app(SourceRegistry::class)->flush();
        app(ShareRecipients::class)->flush();
    }
}
