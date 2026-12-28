<?php

namespace App\Services;

class UpstreamUrlValidator
{
    private const BLOCKED_HOSTS = [
        'metadata.google.internal',
        'metadata.goog',
        'metadata',
        '169.254.169.254',
        '169.254.170.2',
    ];

    /**
     * Validate that an upstream target URL uses HTTP(S) without embedded credentials or metadata targets.
     */
    public function validate(string $url, bool $allowPrivate = true): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_URL) === false) {
            return 'The target URL must be a valid URL.';
        }

        $parts = parse_url($trimmed);
        if ($parts === false) {
            return 'The target URL could not be parsed.';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return 'Only http and https schemes are supported for upstream targets.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'Embedded credentials in upstream URLs are not permitted.';
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = trim($host, '[]');
        if ($host === '') {
            return 'The target URL must include a valid host.';
        }

        if (in_array($host, self::BLOCKED_HOSTS, true)) {
            return 'Cloud metadata hosts are forbidden for upstream targets.';
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if ($this->isAlwaysBlockedIp($host)) {
                return 'The target IP address is forbidden.';
            }
            if (! $allowPrivate && $this->isPrivateOrLoopbackIp($host)) {
                return 'Private and loopback IP addresses are not permitted.';
            }
        } elseif (! $allowPrivate && ($host === 'localhost' || str_ends_with($host, '.localhost'))) {
            return 'Localhost targets are not permitted.';
        }

        return null;
    }

    private function isAlwaysBlockedIp(string $ip): bool
    {
        return in_array($ip, ['0.0.0.0', '::', '169.254.169.254', '169.254.170.2', 'fd00:ec2::254'], true);
    }

    private function isPrivateOrLoopbackIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }
}
