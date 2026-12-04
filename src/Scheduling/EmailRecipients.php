<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Ssjowowo\FilamentReportSuite\Sharing\ShareRecipients;

/**
 * Who scheduled reports can be emailed to: registered users, and other addresses only at allowed domains.
 */
class EmailRecipients
{
    /**
     * @return list<string>
     */
    public function allowedDomains(): array
    {
        return array_values(array_map(
            fn (string $domain): string => Str::lower(ltrim(trim($domain), '@')),
            array_filter((array) config('filament-report-suite.scheduling.allowed_email_domains', []), is_string(...)),
        ));
    }

    public function allowsExternalEmails(): bool
    {
        return $this->allowedDomains() !== [];
    }

    /**
     * Whether an address that doesn't belong to a user may receive reports.
     */
    public function isAllowedEmail(string $email): bool
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $domain = Str::lower(Str::afterLast($email, '@'));

        foreach ($this->allowedDomains() as $allowed) {
            if ($domain === $allowed || (str_starts_with($allowed, '*.') && str_ends_with($domain, substr($allowed, 1)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int|string>  $keys
     * @return list<Model>
     */
    public function users(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $model = app(ShareRecipients::class)->userModel();

        return array_values($model::query()->whereKey($keys)->get()->all());
    }

    public function emailOf(Model $user): ?string
    {
        $email = $user->getAttribute((string) config('filament-report-suite.scheduling.user_email_attribute', 'email'));

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
