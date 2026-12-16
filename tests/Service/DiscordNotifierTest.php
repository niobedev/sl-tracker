<?php

namespace App\Tests\Service;

use App\Entity\AvatarProfile;
use App\Entity\NotificationChannel;
use App\Entity\TrackedAvatar;
use App\Repository\AvatarProfileRepository;
use App\Service\DiscordNotifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class DiscordNotifierTest extends TestCase
{
    private const WEBHOOK = 'https://discord.com/api/webhooks/123456789/abc-DEF_ghi';

    public function testTestMessageIsPostedToTheWebhook(): void
    {
        $response = new MockResponse('{"id": "42"}');

        $this->assertTrue($this->notifier($response)->test($this->channel(self::WEBHOOK)));
        $this->assertSame('POST', $response->getRequestMethod());
        $this->assertSame(self::WEBHOOK . '?wait=true', $response->getRequestUrl());

        $body = json_decode($response->getRequestOptions()['body'], true);
        $this->assertStringContainsString('Test notification', $body['content']);
        $this->assertSame(['parse' => []], $body['allowed_mentions']);
    }

    public function testThreadIdIsKept(): void
    {
        $response = new MockResponse('{"id": "42"}');

        $this->assertTrue($this->notifier($response)->test($this->channel(self::WEBHOOK . '?thread_id=99')));
        $this->assertSame(self::WEBHOOK . '?thread_id=99&wait=true', $response->getRequestUrl());
    }

    public function testLoginAndLogoutUseTheEscapedAvatarName(): void
    {
        $login = new MockResponse('{"id": "1"}');
        $logout = new MockResponse('{"id": "2"}');
        $notifier = $this->notifier([$login, $logout], 'foo_bar *baz*');
        $avatar = $this->avatar($this->channel(self::WEBHOOK));

        $notifier->sendLogin($avatar, []);
        $notifier->sendLogout($avatar, []);

        $this->assertSame('🟢 foo\_bar \*baz\* has logged in.', json_decode($login->getRequestOptions()['body'], true)['content']);
        $this->assertSame('🔴 foo\_bar \*baz\* has logged out.', json_decode($logout->getRequestOptions()['body'], true)['content']);
    }

    public function testDisabledChannelSendsNothing(): void
    {
        $client = new MockHttpClient();
        $notifier = new DiscordNotifier($client, $this->createStub(AvatarProfileRepository::class), new NullLogger());

        $notifier->sendLogin($this->avatar($this->channel(self::WEBHOOK)->setEnabled(false)), []);

        $this->assertSame(0, $client->getRequestsCount());
    }

    public function testFailuresReturnFalse(): void
    {
        $notFound = new MockResponse('{"message": "Unknown Webhook", "code": 10015}', ['http_code' => 404]);
        $networkError = new MockResponse('', ['error' => 'Connection refused']);
        $notifier = $this->notifier([$notFound, $networkError]);

        $this->assertFalse($notifier->test($this->channel(self::WEBHOOK)));
        $this->assertFalse($notifier->test($this->channel(self::WEBHOOK)));
    }

    #[DataProvider('invalidWebhooks')]
    public function testInvalidWebhookIsNeverRequested(mixed $url): void
    {
        $client = new MockHttpClient();
        $notifier = new DiscordNotifier($client, $this->createStub(AvatarProfileRepository::class), new NullLogger());

        $this->assertFalse($notifier->test($this->channel($url)));
        $this->assertSame(0, $client->getRequestsCount());
    }

    public static function invalidWebhooks(): iterable
    {
        yield 'missing' => [null];
        yield 'not a string' => [['https://discord.com']];
        yield 'plain http' => ['http://discord.com/api/webhooks/123/abc'];
        yield 'other host' => ['https://example.com/api/webhooks/123/abc'];
        yield 'lookalike host' => ['https://discord.com.example.com/api/webhooks/123/abc'];
        yield 'user info trick' => ['https://discord.com@example.com/api/webhooks/123/abc'];
        yield 'no token' => ['https://discord.com/api/webhooks/123'];
        yield 'trailing newline' => [self::WEBHOOK . "\n"];
    }

    private function notifier(MockResponse|array $responses, ?string $name = null): DiscordNotifier
    {
        $profiles = $this->createStub(AvatarProfileRepository::class);
        if ($name !== null) {
            $profile = $this->createStub(AvatarProfile::class);
            $profile->method('getName')->willReturn($name);
            $profiles->method('find')->willReturn($profile);
        }

        return new DiscordNotifier(new MockHttpClient($responses), $profiles, new NullLogger());
    }

    private function channel(mixed $webhookUrl): NotificationChannel
    {
        return (new NotificationChannel())
            ->setName('Discord')
            ->setType(NotificationChannel::TYPE_DISCORD)
            ->setConfig(['webhook_url' => $webhookUrl]);
    }

    private function avatar(NotificationChannel $channel): TrackedAvatar
    {
        $avatar = new TrackedAvatar();
        $avatar->setAvatarKey('12345678-1234-1234-1234-123456789012');
        $avatar->setNotificationChannel($channel);

        return $avatar;
    }
}
