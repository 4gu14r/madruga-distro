<?php

namespace App\Traits;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

trait ResolvesClientIp
{
    protected function resolveClientIp(Request $request): string
    {
        $ipAddresses = $this->getClientIpCandidates($request);

        if (empty($ipAddresses)) {
            $ipAddress = $request->ip() ?? '';
        } else {
            $ipAddress = $this->findBestIpCandidate($ipAddresses);
        }

        if ($this->isIpv6Address($ipAddress)) {
            $externalIpv4 = $this->fetchExternalIpv4();
            if (!empty($externalIpv4)) {
                return $externalIpv4;
            }
        }

        return $this->normalizeIpAddress($ipAddress);
    }

    protected function getClientIpCandidates(Request $request): array
    {
        $headers = [
            'X-Forwarded-For',
            'X-Real-IP',
            'Client-IP',
            'CF-Connecting-IP',
            'True-Client-IP',
            'X-Cluster-Client-IP',
            'Forwarded',
        ];

        $candidates = [];

        foreach ($headers as $header) {
            $value = $request->headers->get($header) ?: $request->server($this->serverKey($header));

            if (empty($value)) {
                continue;
            }

            foreach ($this->normalizeHeaderValueToIps($header, $value) as $ip) {
                if (!empty($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
                    $candidates[] = $ip;
                }
            }
        }

        return $candidates;
    }

    protected function findBestIpCandidate(array $ipAddresses): string
    {
        foreach ($ipAddresses as $ipAddress) {
            if (filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $ipAddress;
            }
        }

        return $ipAddresses[0];
    }

    protected function normalizeHeaderValueToIps(string $header, string $value): array
    {
        if (strtolower($header) === 'forwarded') {
            preg_match_all('/for=(?:\"?\[([^\]]+)\]\"?|\"?([^;,"]+)\"?)/i', $value, $matches, PREG_SET_ORDER);

            return array_map(function ($match) {
                return trim($match[1] ?: $match[2], ' \"');
            }, $matches);
        }

        return array_filter(array_map('trim', preg_split('/[,;]+/', $value)));
    }

    protected function serverKey(string $header): string
    {
        return 'HTTP_' . strtoupper(str_replace(['-', ' '], ['_', '_'], $header));
    }

    protected function isIpv6Address(string $ipAddress): bool
    {
        return filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    protected function fetchExternalIpv4(): string
    {
        $services = [
            'https://v4.ident.me',
            'https://api.ipify.org?format=json',
        ];

        foreach ($services as $service) {
            try {
                $response = Http::timeout(2)->get($service);
                if (!$response->successful()) {
                    continue;
                }

                $ip = $service === 'https://api.ipify.org?format=json'
                    ? $response->json('ip')
                    : trim($response->body());

                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    return $ip;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return '';
    }

    protected function normalizeIpAddress(string $ipAddress): string
    {
        $ipAddress = trim($ipAddress);

        if ($ipAddress === '::1' || $ipAddress === '' || !filter_var($ipAddress, FILTER_VALIDATE_IP)) {
            return '127.0.0.1';
        }

        if ($this->isIpv4MappedIpv6($ipAddress)) {
            return $this->unwrapIpv4MappedIpv6($ipAddress);
        }

        return $ipAddress;
    }

    protected function isIpv4MappedIpv6(string $ipAddress): bool
    {
        return str_contains($ipAddress, '::ffff:')
            && filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);
    }

    protected function unwrapIpv4MappedIpv6(string $ipAddress): string
    {
        $parts = explode('::ffff:', $ipAddress, 2);

        if (isset($parts[1]) && filter_var($parts[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $parts[1];
        }

        return $ipAddress;
    }
}
