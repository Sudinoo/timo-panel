<?php
declare(strict_types=1);

final class TimoSupabase
{
    private string $baseUrl;
    private string $serviceKey;

    public function __construct(string $supabaseUrl, string $serviceKey)
    {
        $trimmedUrl = rtrim(trim($supabaseUrl), '/');
        if (!preg_match('#^https://[a-zA-Z0-9.-]+#', $trimmedUrl)) {
            throw new InvalidArgumentException('Supabase URL must start with https://');
        }
        $trimmedKey = trim($serviceKey);
        if ($trimmedKey === '') {
            throw new InvalidArgumentException('Supabase Service Key is required.');
        }
        $this->baseUrl = $trimmedUrl;
        $this->serviceKey = $trimmedKey;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            (string)($config['supabase_url'] ?? ''),
            (string)($config['supabase_service_key'] ?? '')
        );
    }

    /**
     * @param array<int, string> $extraHeaders
     * @return array{status: int, data: mixed, headers: array<string, string>}
     */
    private function request(
        string $method,
        string $pathWithQuery,
        ?array $jsonBody = null,
        array $extraHeaders = []
    ): array {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is required.');
        }

        $url = $this->baseUrl . '/rest/v1/' . ltrim($pathWithQuery, '/');
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        $responseHeaders = [];
        $headers = array_merge([
            'apikey: ' . $this->serviceKey,
            'Authorization: Bearer ' . $this->serviceKey,
            'Accept: application/json',
        ], $extraHeaders);

        if ($jsonBody !== null) {
            $encoded = json_encode($jsonBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                curl_close($ch);
                throw new RuntimeException('Failed to encode request payload.');
            }
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, $encoded);
        }

        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$responseHeaders): int {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ]);

        $raw = curl_exec($ch);
        $curlError = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Supabase connection failed: ' . ($curlError !== '' ? $curlError : 'Unknown error'));
        }

        $decoded = null;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
        }

        if ($status < 200 || $status >= 300) {
            $msg = is_array($decoded) && isset($decoded['message'])
                ? (string)$decoded['message']
                : ('HTTP ' . $status);
            throw new RuntimeException('Supabase API error: ' . $msg);
        }

        return [
            'status' => $status,
            'data' => $decoded,
            'headers' => $responseHeaders,
        ];
    }

    /**
     * @param array<string, string> $headers
     */
    private function extractCountFromHeaders(array $headers): int
    {
        $contentRange = $headers['content-range'] ?? '';
        if (preg_match('#/(\d+)$#', $contentRange, $m)) {
            return (int)$m[1];
        }
        return 0;
    }

    public function testConnection(): int
    {
        $res = $this->request(
            'GET',
            'users?select=telegram_id&limit=1',
            null,
            ['Prefer: count=exact', 'Range-Unit: items', 'Range: 0-0']
        );
        return $this->extractCountFromHeaders($res['headers']);
    }

    /**
     * @return array{total_users: int, last_24h: int, last_7d: int, total_replies: int, active_replies: int}
     */
    public function getStats(): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $iso24h = rawurlencode($now->modify('-24 hours')->format('Y-m-d\TH:i:s\Z'));
        $iso7d = rawurlencode($now->modify('-7 days')->format('Y-m-d\TH:i:s\Z'));

        $totalRes = $this->request('GET', 'users?select=telegram_id&limit=1', null, ['Prefer: count=exact', 'Range: 0-0']);
        $dayRes = $this->request('GET', 'users?select=telegram_id&verified_at=gte.' . $iso24h . '&limit=1', null, ['Prefer: count=exact', 'Range: 0-0']);
        $weekRes = $this->request('GET', 'users?select=telegram_id&verified_at=gte.' . $iso7d . '&limit=1', null, ['Prefer: count=exact', 'Range: 0-0']);

        $totalReplies = 0;
        $activeReplies = 0;
        try {
            $repTotal = $this->request('GET', 'auto_replies?select=id&limit=1', null, ['Prefer: count=exact', 'Range: 0-0']);
            $repActive = $this->request('GET', 'auto_replies?select=id&is_active=eq.true&limit=1', null, ['Prefer: count=exact', 'Range: 0-0']);
            $totalReplies = $this->extractCountFromHeaders($repTotal['headers']);
            $activeReplies = $this->extractCountFromHeaders($repActive['headers']);
        } catch (Throwable) {
            // auto_replies table may not be created yet on older setups
        }

        return [
            'total_users' => $this->extractCountFromHeaders($totalRes['headers']),
            'last_24h' => $this->extractCountFromHeaders($dayRes['headers']),
            'last_7d' => $this->extractCountFromHeaders($weekRes['headers']),
            'total_replies' => $totalReplies,
            'active_replies' => $activeReplies,
        ];
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function listUsers(string $search = '', int $page = 1, int $perPage = 25, string $sort = 'verified_at.desc'): array
    {
        $allowedSorts = [
            'verified_at.desc',
            'verified_at.asc',
            'created_at.desc',
            'telegram_id.desc',
        ];
        $safeSort = in_array($sort, $allowedSorts, true) ? $sort : 'verified_at.desc';
        $safePage = max(1, $page);
        $safePerPage = max(5, min($perPage, 100));
        $offset = ($safePage - 1) * $safePerPage;

        $query = 'users?select=telegram_id,username,first_name,last_name,phone_number,verified_at,created_at,updated_at'
            . '&order=' . rawurlencode($safeSort)
            . '&limit=' . $safePerPage
            . '&offset=' . $offset;

        $trimmed = trim($search);
        if ($trimmed !== '') {
            // Strip PostgREST expression delimiters so search input cannot alter filter grammar.
            $sanitized = str_replace(['(', ')', ',', '*', '"', "'"], '', $trimmed);
            $encodedLike = rawurlencode('*' . $sanitized . '*');
            $clauses = [
                'username.ilike.' . $encodedLike,
                'first_name.ilike.' . $encodedLike,
                'last_name.ilike.' . $encodedLike,
                'phone_number.ilike.' . $encodedLike,
            ];
            if (preg_match('/^\d{3,20}$/', $sanitized)) {
                $clauses[] = 'telegram_id.eq.' . $sanitized;
            }
            $query .= '&or=(' . implode(',', $clauses) . ')';
        }

        $res = $this->request('GET', $query, null, ['Prefer: count=exact']);
        $rows = is_array($res['data']) ? $res['data'] : [];
        return [
            'rows' => $rows,
            'total' => $this->extractCountFromHeaders($res['headers']),
            'page' => $safePage,
            'per_page' => $safePerPage,
        ];
    }

    /**
     * Fetch users in batches for CSV export or throttled broadcast.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchUsersBatch(int $offset = 0, int $limit = 100): array
    {
        $safeOffset = max(0, $offset);
        $safeLimit = max(1, min($limit, 500));
        $query = 'users?select=telegram_id,username,first_name,last_name,phone_number,verified_at,created_at'
            . '&order=verified_at.desc'
            . '&limit=' . $safeLimit
            . '&offset=' . $safeOffset;
        $res = $this->request('GET', $query);
        return is_array($res['data']) ? $res['data'] : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getUserByTelegramId(int $telegramId): ?array
    {
        $res = $this->request(
            'GET',
            'users?select=telegram_id,username,first_name,last_name,phone_number,verified_at&telegram_id=eq.' . $telegramId . '&limit=1'
        );
        $rows = is_array($res['data']) ? $res['data'] : [];
        return isset($rows[0]) && is_array($rows[0]) ? $rows[0] : null;
    }

    public function deleteUser(int $telegramId): void
    {
        $this->request('DELETE', 'users?telegram_id=eq.' . $telegramId);
    }

    public static function normalizeKeyword(string $text): string
    {
        $value = str_replace(
            ['ي', 'ى', 'ك', 'ة', "\u{200C}", "\u{200F}", "\u{200E}", "\u{0640}"],
            ['ی', 'ی', 'ک', 'ه', ' ', '', '', ''],
            $text
        );
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        return mb_strtolower($value, 'UTF-8');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAutoReplies(): array
    {
        $res = $this->request(
            'GET',
            'auto_replies?select=id,keyword,keyword_normalized,match_type,reply_type,reply_text,source_chat,source_message_id,is_active,created_at,updated_at&order=updated_at.desc'
        );
        return is_array($res['data']) ? $res['data'] : [];
    }

    public function upsertAutoReply(
        string $keyword,
        string $matchType,
        string $replyType,
        ?string $replyText,
        ?string $sourceChat = null,
        ?int $sourceMessageId = null
    ): void {
        $trimmedKeyword = trim($keyword);
        $normalized = self::normalizeKeyword($trimmedKeyword);
        if ($normalized === '') {
            throw new InvalidArgumentException('Keyword cannot be empty.');
        }

        $nowIso = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $payload = [
            'keyword' => $trimmedKeyword,
            'keyword_normalized' => $normalized,
            'match_type' => $matchType === 'contains' ? 'contains' : 'exact',
            'reply_type' => $replyType === 'channel_post' ? 'channel_post' : 'text',
            'reply_text' => $replyText !== null && trim($replyText) !== '' ? trim($replyText) : null,
            'source_chat' => $sourceChat,
            'source_message_id' => $sourceMessageId,
            'is_active' => true,
            'updated_at' => $nowIso,
        ];

        $this->request(
            'POST',
            'auto_replies?on_conflict=keyword_normalized',
            $payload,
            ['Prefer: resolution=merge-duplicates,return=minimal']
        );
    }

    public function setAutoReplyActive(int $id, bool $isActive): void
    {
        $nowIso = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $this->request(
            'PATCH',
            'auto_replies?id=eq.' . $id,
            ['is_active' => $isActive, 'updated_at' => $nowIso],
            ['Prefer: return=minimal']
        );
    }

    public function deleteAutoReply(int $id): void
    {
        $this->request('DELETE', 'auto_replies?id=eq.' . $id);
    }
}
