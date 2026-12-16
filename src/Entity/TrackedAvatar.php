<?php

namespace App\Entity;

use App\Repository\TrackedAvatarRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TrackedAvatarRepository::class)]
#[ORM\Table(name: 'tracked_avatar')]
#[ORM\Index(columns: ['tracking_enabled'], name: 'idx_tracked_avatar_enabled')]
#[ORM\HasLifecycleCallbacks]
class TrackedAvatar
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'avatar_key', length: 36, unique: true)]
    private string $avatarKey;

    #[ORM\Column(name: 'tracking_enabled', type: 'boolean')]
    private bool $trackingEnabled = true;

    /** @var Collection<int, NotificationChannel> */
    #[ORM\ManyToMany(targetEntity: NotificationChannel::class)]
    #[ORM\JoinTable(name: 'tracked_avatar_notification_channel')]
    #[ORM\JoinColumn(name: 'tracked_avatar_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'notification_channel_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private Collection $notificationChannels;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->notificationChannels = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function preUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAvatarKey(): string
    {
        return $this->avatarKey;
    }

    public function setAvatarKey(string $avatarKey): static
    {
        $this->avatarKey = strtolower($avatarKey);
        return $this;
    }

    public function isTrackingEnabled(): bool
    {
        return $this->trackingEnabled;
    }

    public function setTrackingEnabled(bool $trackingEnabled): static
    {
        $this->trackingEnabled = $trackingEnabled;
        return $this;
    }

    /** @return Collection<int, NotificationChannel> */
    public function getNotificationChannels(): Collection
    {
        return $this->notificationChannels;
    }

    /** @param NotificationChannel[] $channels */
    public function setNotificationChannels(array $channels): static
    {
        foreach ($this->notificationChannels as $current) {
            if (!in_array($current, $channels, true)) {
                $this->notificationChannels->removeElement($current);
            }
        }

        foreach ($channels as $channel) {
            if (!$this->notificationChannels->contains($channel)) {
                $this->notificationChannels->add($channel);
            }
        }

        // Doctrine does not run PreUpdate when only a collection changed.
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
