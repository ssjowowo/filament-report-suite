<?php

namespace Ssjowowo\FilamentReportSuite\Scheduling;

/**
 * Checks webhook URLs so that schedules can't be used to reach internal services.
 */
class UrlGuard
{
    public function isAllowed(?string $url): bool
    {
        return $this->requestOptions($url) !== null;
    }

    /**
     * HTTP client options that pin the URL's host to the addresses that were checked, so that DNS
     * can't change between the check and the request. Null when the URL isn't allowed.
     *
     * @return array<string, mixed>|null
     */
    public function requestOptions(?string $url): ?array
    {
        if (blank($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url((string) $url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? null;

        if ($host === null || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if ($scheme !== 'https' && ! ($scheme === 'http' && config('filament-report-suite.scheduling.webhooks.allow_http', false))) {
            return null;
        }

        $options = ['allow_redirects' => false, 'timeout' => 10, 'connect_timeout' => 5];

        if (config('filament-report-suite.scheduling.webhooks.allow_private_hosts', false)) {
            return $options;
        }

        $host = trim($host, '[]');
        $addresses = $this->resolve($host);

        if ($addresses === []) {
            return null;
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }
        }

        if (filter_var($host, FILTER_VALIDATE_IP) || ! defined('CURLOPT_RESOLVE')) {
            return $options;
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return [...$options, 'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$addresses[0]}"]]];
    }

    /**
     * @return list<string>
     */
    protected function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null, $records)));
    }
}
