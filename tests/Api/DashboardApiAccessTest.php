<?php

namespace App\Tests\Api;

use App\Tests\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class DashboardApiAccessTest extends ApiTestCase
{
    private const AVATAR_KEY = '12345678-1234-1234-1234-123456789012';

    public static function dashboardRoutes(): iterable
    {
        $paths = [
            '/api/live-visitors',
            '/api/recent-visitors',
            '/api/leaderboard',
            '/api/heatmap',
            '/api/hourly',
            '/api/daily',
            '/api/weekday',
            '/api/concurrent',
            '/api/duration-distribution',
            '/api/frequency-vs-duration',
            '/api/new-vs-returning',
            '/api/avatar/' . self::AVATAR_KEY,
            '/api/avatar/' . self::AVATAR_KEY . '/profile',
        ];

        foreach ($paths as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('dashboardRoutes')]
    public function testAnonymousRequestReturns401(string $path): void
    {
        $this->apiRequest('GET', $path, withApiKey: false);
        $this->assertApiResponse(401, ['error' => 'Authentication required']);
    }

    public function testApiKeyDoesNotReplaceLogin(): void
    {
        $this->apiRequest('GET', '/api/live-visitors');
        $this->assertApiResponse(401, ['error' => 'Authentication required']);
    }

    public function testLoggedInUserCanReadDashboardApi(): void
    {
        $this->createAuthenticatedClient();
        $this->apiRequest('GET', '/api/avatar/' . self::AVATAR_KEY . '/profile', withApiKey: false);
        $this->assertApiResponse(200);
    }

    public function testAnonymousPageRequestStillRedirectsToLogin(): void
    {
        self::$client->request('GET', '/avatars');
        $this->assertResponseRedirects('/login');
    }

    public function testApiRequestIsNotRememberedAsLoginTarget(): void
    {
        $this->apiRequest('GET', '/api/live-visitors', withApiKey: false);

        $session = self::$client->getRequest()->getSession();
        $this->assertNull($session->get('_security.main.target_path'));
    }
}
