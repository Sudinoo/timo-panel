<?php
declare(strict_types=1);

final class TimoTelegram
{
    private string $botToken;

    public function __construct(string $botToken)
    {
        $trimmed = trim($botToken);
        if ($trimmed === '' || !preg_match('/^\d{5,}:[A-Za-z0-9_-]{20,}$/', $trimmed)) {
            throw new InvalidArgumentException('Invalid Telegram Bot Token format.');
        }
        $this->botToken = $trimmed;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        return new self((string)($config['telegram_bot_token'] ?? ''));
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function call(string $method, array $payload = []): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is required.');
        }

        $url = 'https://api.telegram.org/bot' . $this->botToken . '/' . $method;
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            curl_close($ch);
            throw new RuntimeException('Failed to encode Telegram request.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $encoded,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $raw = curl_exec($ch);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Telegram API error: ' . ($curlErr !== '' ? $curlErr : 'Request failed'));
        }

        $decoded = json_decode((string)$raw, true);
        if (!is_array($decoded) || empty($decoded['ok'])) {
            $desc = is_array($decoded) && isset($decoded['description'])
                ? (string)$decoded['description']
                : 'Unknown Telegram API error';
            throw new RuntimeException($desc);
        }

        return is_array($decoded['result'] ?? null) ? $decoded['result'] : ['result' => $decoded['result'] ?? true];
    }

    /**
     * @return array<string, mixed>
     */
    public function getMe(): array
    {
        return $this->call('getMe');
    }

    /**
     * @return array<string, mixed>
     */
    public function sendMessage(int|string $chatId, string $text): array
    {
        return $this->call('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function copyMessage(
        int|string $chatId,
        int|string $fromChatId,
        int $messageId,
        ?string $caption = null
    ): array {
        $payload = [
            'chat_id' => $chatId,
            'from_chat_id' => $fromChatId,
            'message_id' => $messageId,
        ];
        if ($caption !== null && trim($caption) !== '') {
            $payload['caption'] = trim($caption);
        }
        return $this->call('copyMessage', $payload);
    }

    /**
     * @return array{source_chat: string, source_message_id: int}|null
     */
    public static function parseChannelPostLink(string $raw): ?array
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        if (preg_match('#^(?:https?://)?(?:t\.me|telegram\.me)/([A-Za-z0-9_]{3,})/(\d+)(?:\?.*)?$#i', $trimmed, $m)) {
            return [
                'source_chat' => '@' . $m[1],
                'source_message_id' => (int)$m[2],
            ];
        }
        if (preg_match('#^@([A-Za-z0-9_]{3,})/(\d+)$#', $trimmed, $m)) {
            return [
                'source_chat' => '@' . $m[1],
                'source_message_id' => (int)$m[2],
            ];
        }
        if (preg_match('#^@?([A-Za-z0-9_]{3,})\|(\d+)$#', $trimmed, $m)) {
            return [
                'source_chat' => '@' . $m[1],
                'source_message_id' => (int)$m[2],
            ];
        }
        return null;
    }
}
