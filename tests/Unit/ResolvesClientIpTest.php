<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class ResolvesClientIpTest extends TestCase
{
    public function test_resolves_first_ipv4_from_x_forwarded_for(): void
    {
        $request = Request::create('/', 'GET', [], [], [], [
            'HTTP_X_FORWARDED_FOR' => '2804:d59:a409:f500:9ce9:bebb:57b:af32, 203.0.113.45',
        ]);

        $resolver = new class {
            use \App\Traits\ResolvesClientIp;

            public function resolve(Request $request): string
            {
                return $this->resolveClientIp($request);
            }
        };

        $this->assertSame('203.0.113.45', $resolver->resolve($request));
    }

    public function test_resolves_ipv4_from_x_real_ip(): void
    {
        $request = Request::create('/', 'GET', [], [], [], [
            'HTTP_X_REAL_IP' => '203.0.113.45',
        ]);

        $resolver = new class {
            use \App\Traits\ResolvesClientIp;

            public function resolve(Request $request): string
            {
                return $this->resolveClientIp($request);
            }
        };

        $this->assertSame('203.0.113.45', $resolver->resolve($request));
    }

    public function test_unwraps_ipv4_mapped_ipv6(): void
    {
        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '::ffff:203.0.113.45',
        ]);

        $resolver = new class {
            use \App\Traits\ResolvesClientIp;

            public function resolve(Request $request): string
            {
                return $this->resolveClientIp($request);
            }

            protected function fetchExternalIpv4(): string
            {
                return '';
            }
        };

        $this->assertSame('203.0.113.45', $resolver->resolve($request));
    }

    public function test_returns_ipv6_when_only_ipv6_is_available_and_external_fallback_fails(): void
    {
        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '2804:d59:a409:f500:9ce9:bebb:57b:af32',
        ]);

        $resolver = new class {
            use \App\Traits\ResolvesClientIp;

            public function resolve(Request $request): string
            {
                return $this->resolveClientIp($request);
            }

            protected function fetchExternalIpv4(): string
            {
                return '';
            }
        };

        $this->assertSame('2804:d59:a409:f500:9ce9:bebb:57b:af32', $resolver->resolve($request));
    }

    public function test_uses_external_ipv4_when_only_ipv6_is_available(): void
    {
        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '2804:d59:a409:f500:9ce9:bebb:57b:af32',
        ]);

        $resolver = new class {
            use \App\Traits\ResolvesClientIp;

            public function resolve(Request $request): string
            {
                return $this->resolveClientIp($request);
            }

            protected function fetchExternalIpv4(): string
            {
                return '203.0.113.45';
            }
        };

        $this->assertSame('203.0.113.45', $resolver->resolve($request));
    }

    public function test_parses_forwarded_header_with_ipv4(): void
    {
        $request = Request::create('/', 'GET', [], [], [], [
            'HTTP_FORWARDED' => 'for=2804:d59:a409:f500:9ce9:bebb:57b:af32, for=203.0.113.45',
        ]);

        $resolver = new class {
            use \App\Traits\ResolvesClientIp;

            public function resolve(Request $request): string
            {
                return $this->resolveClientIp($request);
            }
        };

        $this->assertSame('203.0.113.45', $resolver->resolve($request));
    }
}
