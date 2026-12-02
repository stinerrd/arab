<?php

declare(strict_types=1);

namespace Arab\Tests;

use Arab\Auth;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase
{
    private const TRAEFIK = '172.18.0.2';

    public function testHeaderFromTrustedProxyIsAccepted(): void
    {
        $server = ['ARAB_PROXY_ADDR' => self::TRAEFIK, 'HTTP_REMOTE_USER' => 'dimi'];

        self::assertSame('dimi', Auth::resolve($server, [self::TRAEFIK], null));
    }

    public function testHeaderFromUnknownAddressIsIgnored(): void
    {
        $server = ['ARAB_PROXY_ADDR' => '172.18.0.9', 'HTTP_REMOTE_USER' => 'dimi'];

        self::assertNull(Auth::resolve($server, [self::TRAEFIK], null));
    }

    public function testVisitorAddressAfterRealIpIsNotTheProxy(): void
    {
        $server = [
            'ARAB_PROXY_ADDR' => '203.0.113.7',
            'REMOTE_ADDR' => self::TRAEFIK,
            'HTTP_REMOTE_USER' => 'dimi',
        ];

        self::assertNull(Auth::resolve($server, [self::TRAEFIK], null));
    }

    public function testRemoteAddrIsFallbackWithoutNginx(): void
    {
        $server = ['REMOTE_ADDR' => self::TRAEFIK, 'HTTP_REMOTE_USER' => 'dimi'];

        self::assertSame('dimi', Auth::resolve($server, [self::TRAEFIK], null));
    }

    public function testBlankHeaderMeansNobody(): void
    {
        $server = ['ARAB_PROXY_ADDR' => self::TRAEFIK, 'HTTP_REMOTE_USER' => '  '];

        self::assertNull(Auth::resolve($server, [self::TRAEFIK], null));
    }

    public function testEmptyProxyListDisablesHeaderLogin(): void
    {
        $server = ['REMOTE_ADDR' => self::TRAEFIK, 'HTTP_REMOTE_USER' => 'dimi'];

        self::assertNull(Auth::resolve($server, [], null));
    }

    public function testDevUserWorksOnlyWithoutProxyList(): void
    {
        $server = ['REMOTE_ADDR' => '127.0.0.1'];

        self::assertSame('dev', Auth::resolve($server, [], 'dev'));
        self::assertNull(Auth::resolve($server, [self::TRAEFIK], 'dev'));
    }

    public function testDevUserDoesNotOverrideRealHeaderOnServer(): void
    {
        $server = ['ARAB_PROXY_ADDR' => self::TRAEFIK, 'HTTP_REMOTE_USER' => 'dimi'];

        self::assertSame('dimi', Auth::resolve($server, [self::TRAEFIK], 'dev'));
    }
}
