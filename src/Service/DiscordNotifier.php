<?php

namespace App\Service;

use App\Entity\NotificationChannel;

class DiscordNotifier extends AbstractNotifier
{
    /** Keep in sync with the pattern on the webhook inputs in templates/notification-channels/index.html.twig */
    private const WEBHOOK_PATTERN = '~^https://(?:(?:ptb|canary)\.)?discord(?:app)?\.com/api/(?:v\d+/)?webhooks/(\d+)/[\w-]+(?:\?thread_id=\d+)?$~D';

    protected function parseConfig(array $config): array
    {
        $webhookUrl = $config['webhook_url'] ?? null;
        $valid = is_string($webhookUrl) && preg_match(self::WEBHOOK_PATTERN, $webhookUrl, $matches) === 1;

        return [
            'valid' => $valid,
            'webhook_url' => $webhookUrl,
            'webhook_id' => $valid ? $matches[1] : null,
        ];
    }

    protected function send(string $avatarKey, string $action, string $message, array $event, array $parsedConfig): bool
    {
        // The webhook URL contains its secret token, so only the ID goes into the log context.
        $context = [
            'channel_type' => 'discord',
            'webhook_id' => $parsedConfig['webhook_id'],
            'avatar_key' => $avatarKey,
            'action' => $action,
            'event' => $event,
            'message_body' => $message,
        ];

        try {
            $response = $this->httpClient->request('POST', $parsedConfig['webhook_url'], [
                // Without wait, Discord does not report messages it failed to save.
                'query' => ['wait' => 'true'],
                'json' => [
                    'content' => $this->escapeMarkdown($message),
                    'allowed_mentions' => ['parse' => []],
                ],
                'timeout' => 5,
            ]);

            $statusCode = $response->getStatusCode();
            $responseData = $response->toArray(false);

            if ($statusCode === 200) {
                $this->logger->info('Discord notification sent successfully', array_merge($context, [
                    'status' => 'success',
                    'discord_message_id' => $responseData['id'] ?? null,
                ]));
                return true;
            }

            $this->logger->error('Discord notification failed', array_merge($context, [
                'status' => 'failed',
                'status_code' => $statusCode,
                'response' => $responseData,
            ]));
            return false;
        } catch (\Throwable $e) {
            $this->logger->error('Discord notification exception', array_merge($context, [
                'status' => 'failed',
                'exception' => $e->getMessage(),
            ]));
            return false;
        }
    }

    public function test(NotificationChannel $channel): bool
    {
        $parsedConfig = $this->parseConfig($channel->getConfig());

        if (!$parsedConfig['valid']) {
            return false;
        }

        $message = "✅ Test notification from Avatar Tracking System";
        return $this->send($channel->getName(), 'test', $message, [], $parsedConfig);
    }

    /** Avatar names may contain characters Discord would render as formatting. */
    private function escapeMarkdown(string $text): string
    {
        return addcslashes($text, '\\*_~`|[]<');
    }
}
