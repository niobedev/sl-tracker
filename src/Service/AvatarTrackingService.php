<?php

namespace App\Service;

use App\Entity\AvatarProfile;
use App\Entity\TrackedAvatar;
use App\Repository\AvatarProfileRepository;
use App\Repository\NotificationChannelRepository;
use App\Repository\TrackedAvatarRepository;
use Doctrine\ORM\EntityManagerInterface;

class AvatarTrackingService
{
    public function __construct(
        private readonly SecondLifeProfileService $secondLifeProfileService,
        private readonly TrackedAvatarRepository $trackedAvatarRepository,
        private readonly AvatarProfileRepository $avatarProfileRepository,
        private readonly NotificationChannelRepository $notificationChannelRepository,
        private readonly EntityManagerInterface $em,
        private readonly TrackingConfigService $trackingConfigService,
    ) {}

    public function addAvatar(string $avatarKey): TrackedAvatar
    {
        $avatarKey = strtolower($avatarKey);

        $existing = $this->trackedAvatarRepository->findOneByAvatarKey($avatarKey);

        if ($existing) {
            throw new \RuntimeException("Avatar {$avatarKey} is already being tracked");
        }

        $this->validateUuid($avatarKey);

        $profile = $this->secondLifeProfileService->fetchProfile($avatarKey, forceRefresh: true);
        if (!$profile) {
            throw new \RuntimeException("Could not fetch profile for avatar {$avatarKey}");
        }

        $avatar = new TrackedAvatar();
        $avatar->setAvatarKey($avatarKey);
        $this->em->persist($avatar);
        $this->em->flush();

        $this->trackingConfigService->incrementVersion();

        return $avatar;
    }

    public function removeAvatar(string $avatarKey): void
    {
        $avatar = $this->trackedAvatarRepository->findOneByAvatarKey(strtolower($avatarKey));
        if (!$avatar) {
            throw new \RuntimeException("Avatar {$avatarKey} is not being tracked");
        }

        $this->em->remove($avatar);
        $this->em->flush();

        $this->trackingConfigService->incrementVersion();
    }

    public function toggleTracking(string $avatarKey, bool $enabled): void
    {
        $avatar = $this->trackedAvatarRepository->findOneByAvatarKey($avatarKey);
        if (!$avatar) {
            throw new \RuntimeException("Avatar {$avatarKey} not found");
        }

        $wasEnabled = $avatar->isTrackingEnabled();
        $avatar->setTrackingEnabled($enabled);
        $this->em->flush();

        if ($wasEnabled !== $enabled) {
            $this->trackingConfigService->incrementVersion();
        }
    }

    /**
     * Replaces the avatar's channels. An empty list turns its notifications off.
     *
     * @throws \InvalidArgumentException if the list is malformed or names an unknown channel
     */
    public function setNotificationChannels(string $avatarKey, mixed $channelIds): void
    {
        if (!is_array($channelIds) || array_filter($channelIds, is_int(...)) !== $channelIds) {
            throw new \InvalidArgumentException('notificationChannelIds must be a list of channel IDs');
        }

        $avatar = $this->trackedAvatarRepository->findOneByAvatarKey($avatarKey);
        if (!$avatar) {
            throw new \RuntimeException("Avatar {$avatarKey} not found");
        }

        $channelIds = array_unique($channelIds);
        $channels = $this->notificationChannelRepository->findBy(['id' => $channelIds]);
        if (count($channels) !== count($channelIds)) {
            throw new \InvalidArgumentException('Notification channel not found');
        }

        $avatar->setNotificationChannels($channels);
        $this->em->flush();
    }

    public function getAvatarWithProfile(string $avatarKey): ?array
    {
        $avatar = $this->trackedAvatarRepository->findOneWithProfile($avatarKey);
        if (!$avatar) {
            return null;
        }

        $profile = $this->avatarProfileRepository->find($avatar->getAvatarKey());

        return [
            'avatar' => $avatar,
            'profile' => $profile,
        ];
    }

    public function getAvatarsWithProfiles(): array
    {
        $avatars = $this->trackedAvatarRepository->findAllWithProfile();
        $result = [];

        foreach ($avatars as $avatar) {
            $profile = $this->avatarProfileRepository->find($avatar->getAvatarKey());
            $result[] = [
                'avatar' => $avatar,
                'profile' => $profile,
            ];
        }

        return $result;
    }

    private function validateUuid(string $uuid): void
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid)) {
            throw new \InvalidArgumentException("Invalid UUID format: {$uuid}");
        }
    }
}
