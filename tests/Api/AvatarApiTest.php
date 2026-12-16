<?php

namespace App\Tests\Api;

use App\Tests\ApiTestCase;

class AvatarApiTest extends ApiTestCase
{
    private const AVATAR_KEY = '12345678-1234-1234-1234-123456789012';

    public function testListAvatarsReturnsEmptyArray(): void
    {
        $this->apiRequest('GET', '/api/avatars');

        $response = json_decode(self::$client->getResponse()->getContent(), true);
        $this->assertEquals(200, self::$client->getResponse()->getStatusCode());
        $this->assertIsArray($response);
        $this->assertEmpty($response);
    }

    public function testAddAvatarWithValidUuid(): void
    {
        $data = ['avatarKey' => '12345678-1234-1234-1234-123456789012'];
        $this->apiRequest('POST', '/api/avatars', json_encode($data));

        $response = json_decode(self::$client->getResponse()->getContent(), true);
        $this->assertEquals(201, self::$client->getResponse()->getStatusCode());
        $this->assertEquals('12345678-1234-1234-1234-123456789012', $response['avatarKey']);
        $this->assertTrue($response['trackingEnabled']);
    }

    public function testAddAvatarWithInvalidUuidReturns400(): void
    {
        $data = ['avatarKey' => 'not-a-uuid'];
        $this->apiRequest('POST', '/api/avatars', json_encode($data));
        $this->assertApiResponse(400);
    }

    public function testAddAvatarMissingKeyReturns400(): void
    {
        $data = [];
        $this->apiRequest('POST', '/api/avatars', json_encode($data));
        $this->assertApiResponse(400);
    }

    public function testAddAvatarDuplicateReturns409(): void
    {
        $data = ['avatarKey' => '12345678-1234-1234-1234-123456789012'];

        $this->apiRequest('POST', '/api/avatars', json_encode($data));
        $this->assertEquals(201, self::$client->getResponse()->getStatusCode());

        $this->apiRequest('POST', '/api/avatars', json_encode($data));
        $this->assertEquals(409, self::$client->getResponse()->getStatusCode());
    }

    public function testDeleteNonExistentAvatarReturns404(): void
    {
        $this->apiRequest('DELETE', '/api/avatars/00000000-0000-0000-0000-000000000000');
        $this->assertApiResponse(404);
    }

    public function testPatchNonExistentAvatarReturns404(): void
    {
        $data = ['trackingEnabled' => true];
        $this->apiRequest('PATCH', '/api/avatars/00000000-0000-0000-0000-000000000000', json_encode($data));
        $this->assertApiResponse(404);
    }

    public function testAvatarCanHaveSeveralChannels(): void
    {
        [$telegram, $discord, $matrix] = $this->createAvatarAndChannels();

        $this->patchChannels([$telegram, $discord]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['Discord', 'Telegram'], $this->listedChannelNames());

        $this->patchChannels([$discord, $matrix, $matrix]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['Discord', 'Matrix'], $this->listedChannelNames());

        $this->patchChannels([]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame([], $this->listedChannelNames());
    }

    public function testListedChannelsDoNotExposeTheirConfig(): void
    {
        [$telegram] = $this->createAvatarAndChannels();

        $this->patchChannels([$telegram]);

        $this->assertStringNotContainsString('secret-token', self::$client->getResponse()->getContent());
    }

    public function testInvalidChannelListIsRejectedAndChangesNothing(): void
    {
        [$telegram] = $this->createAvatarAndChannels();
        $this->patchChannels([$telegram]);

        foreach ([null, $telegram, ['1'], [$telegram, 99999]] as $invalid) {
            $this->patchChannels($invalid);
            $this->assertResponseStatusCodeSame(400);
        }

        $this->assertSame(['Telegram'], $this->listedChannelNames());
    }

    public function testAvatarPageSavesAndShowsSeveralChannels(): void
    {
        [$telegram, $discord] = $this->createAvatarAndChannels();
        $this->createAuthenticatedClient();

        $this->apiRequest('PATCH', '/avatars/' . self::AVATAR_KEY, json_encode(['notificationChannelIds' => [$telegram, $discord]]), withApiKey: false);
        $this->assertResponseStatusCodeSame(200);

        self::$client->request('GET', '/avatars');
        $this->assertSelectorTextContains('tbody', 'Telegram (telegram)');
        $this->assertSelectorTextContains('tbody', 'Discord (discord)');
    }

    public function testDeletingAChannelKeepsTheOthers(): void
    {
        [$telegram, $discord] = $this->createAvatarAndChannels();
        $this->patchChannels([$telegram, $discord]);

        $this->apiRequest('DELETE', "/api/notification-channels/$telegram");
        $this->assertResponseStatusCodeSame(204);

        $this->assertSame(['Discord'], $this->listedChannelNames());
    }

    /** @return int[] IDs of a Telegram, a Discord and a Matrix channel */
    private function createAvatarAndChannels(): array
    {
        $this->createTestAvatar(self::AVATAR_KEY);

        return [
            $this->createTestNotificationChannel('Telegram', 'telegram', ['bot_token' => 'secret-token', 'chat_id' => '1'])->getId(),
            $this->createTestNotificationChannel('Discord', 'discord', [])->getId(),
            $this->createTestNotificationChannel('Matrix', 'matrix', [])->getId(),
        ];
    }

    private function patchChannels(mixed $ids): void
    {
        $this->apiRequest('PATCH', '/api/avatars/' . self::AVATAR_KEY, json_encode(['notificationChannelIds' => $ids]));
    }

    private function listedChannelNames(): array
    {
        $this->apiRequest('GET', '/api/avatars');
        $avatars = json_decode(self::$client->getResponse()->getContent(), true);

        return array_column($avatars[0]['notificationChannels'], 'name');
    }
}
