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
     * Execute multiple GET requests concurrently via curl_multi for faster dashboard loads.
     *
     * @param array<string, array{path: string, headers?: array<int, string>}> $requests
     * @return array<string, array{ok: bool, status: int, data: mixed, headers: array<string, string>, error: string|null}>
     */
    private function requestBatch(array $requests): array
    {
        if (empty($requests)) {
            return [];
        }
        if (!function_exists('curl_multi_init')) {
            $results = [];
            foreach ($requests as $key => $spec) {
                try {
                    $res = $this->request('GET', $spec['path'], null, $spec['headers'] ?? []);
                    $results[$key] = [
                        'ok' => true,
                        'status' => $res['status'],
                        'data' => $res['data'],
                        'headers' => $res['headers'],
                        'error' => null,
                    ];
                } catch (Throwable $ex) {
                    $results[$key] = [
                        'ok' => false,
                        'status' => 0,
                        'data' => null,
                        'headers' => [],
                        'error' => $ex->getMessage(),
                    ];
                }
            }
            return $results;
        }

        $mh = curl_multi_init();
        $handles = [];
        $headersMap = [];

        foreach ($requests as $key => $spec) {
            $url = $this->baseUrl . '/rest/v1/' . ltrim($spec['path'], '/');
            $ch = curl_init($url);
            if ($ch === false) {
                continue;
            }
            $headersMap[$key] = [];
            $headers = array_merge([
                'apikey: ' . $this->serviceKey,
                'Authorization: Bearer ' . $this->serviceKey,
                'Accept: application/json',
            ], $spec['headers'] ?? []);

            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => 'GET',
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$headersMap, $key): int {
                    $len = strlen($headerLine);
                    $parts = explode(':', $headerLine, 2);
                    if (count($parts) === 2) {
                        $headersMap[$key][strtolower(trim($parts[0]))] = trim($parts[1]);
                    }
                    return $len;
                },
            ]);

            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }

        do {
            $status = curl_multi_exec($mh, $active);
            if ($active) {
                curl_multi_select($mh, 0.25);
            }
        } while ($active && $status === CURLM_OK);

        $results = [];
        foreach ($handles as $key => $ch) {
            $raw = curl_multi_getcontent($ch);
            $curlErr = curl_error($ch);
            $httpStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            if ($raw === false || $curlErr !== '') {
                $results[$key] = [
                    'ok' => false,
                    'status' => $httpStatus,
                    'data' => null,
                    'headers' => $headersMap[$key] ?? [],
                    'error' => $curlErr !== '' ? $curlErr : 'Supabase connection failed',
                ];
                continue;
            }

            $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if ($httpStatus < 200 || $httpStatus >= 300) {
                $msg = is_array($decoded) && isset($decoded['message'])
                    ? (string)$decoded['message']
                    : ('HTTP ' . $httpStatus);
                $results[$key] = [
                    'ok' => false,
                    'status' => $httpStatus,
                    'data' => $decoded,
                    'headers' => $headersMap[$key] ?? [],
                    'error' => 'Supabase API error: ' . $msg,
                ];
                continue;
            }

            $results[$key] = [
                'ok' => true,
                'status' => $httpStatus,
                'data' => $decoded,
                'headers' => $headersMap[$key] ?? [],
                'error' => null,
            ];
        }
        curl_multi_close($mh);
        return $results;
    }

    /**
     * @return array{total_users: int, last_24h: int, last_7d: int, total_replies: int, active_replies: int, daily_7d: array<string, int>}
     */
    public function getStats(string $timezone = 'Asia/Tehran'): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $iso24h = rawurlencode($now->modify('-24 hours')->format('Y-m-d\TH:i:s\Z'));
        $iso7d = rawurlencode($now->modify('-6 days')->setTime(0, 0, 0)->format('Y-m-d\TH:i:s\Z'));

        $batch = $this->requestBatch([
            'total' => ['path' => 'users?select=telegram_id&limit=1', 'headers' => ['Prefer: count=exact', 'Range: 0-0']],
            'day' => ['path' => 'users?select=telegram_id&verified_at=gte.' . $iso24h . '&limit=1', 'headers' => ['Prefer: count=exact', 'Range: 0-0']],
            'week' => ['path' => 'users?select=verified_at&verified_at=gte.' . $iso7d . '&order=verified_at.desc&limit=1000', 'headers' => ['Prefer: count=exact']],
            'rep_total' => ['path' => 'auto_replies?select=id&limit=1', 'headers' => ['Prefer: count=exact', 'Range: 0-0']],
            'rep_active' => ['path' => 'auto_replies?select=id&is_active=eq.true&limit=1', 'headers' => ['Prefer: count=exact', 'Range: 0-0']],
        ]);

        if (isset($batch['total']) && !$batch['total']['ok']) {
            throw new RuntimeException((string)($batch['total']['error'] ?? 'Failed to query Supabase stats'));
        }

        try {
            $tz = new DateTimeZone($timezone !== '' ? $timezone : 'UTC');
        } catch (Throwable) {
            $tz = new DateTimeZone('UTC');
        }
        $localNow = new DateTimeImmutable('now', $tz);
        $daily = [];
        for ($i = 6; $i >= 0; $i--) {
            $dayKey = $localNow->modify("-{$i} days")->format('Y-m-d');
            $daily[$dayKey] = 0;
        }

        $weekRows = ($batch['week']['ok'] ?? false) && is_array($batch['week']['data']) ? $batch['week']['data'] : [];
        foreach ($weekRows as $r) {
            $iso = (string)($r['verified_at'] ?? '');
            if ($iso === '') {
                continue;
            }
            try {
                $dKey = (new DateTimeImmutable($iso))->setTimezone($tz)->format('Y-m-d');
                if (array_key_exists($dKey, $daily)) {
                    $daily[$dKey]++;
                }
            } catch (Throwable) {
            }
        }

        $totalReplies = ($batch['rep_total']['ok'] ?? false) ? $this->extractCountFromHeaders($batch['rep_total']['headers']) : 0;
        $activeReplies = ($batch['rep_active']['ok'] ?? false) ? $this->extractCountFromHeaders($batch['rep_active']['headers']) : 0;

        return [
            'total_users' => $this->extractCountFromHeaders($batch['total']['headers'] ?? []),
            'last_24h' => $this->extractCountFromHeaders($batch['day']['headers'] ?? []),
            'last_7d' => $this->extractCountFromHeaders($batch['week']['headers'] ?? []),
            'total_replies' => $totalReplies,
            'active_replies' => $activeReplies,
            'daily_7d' => $daily,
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
     * Fetch users in batches for Excel/CSV export or throttled broadcast.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchUsersBatch(int $offset = 0, int $limit = 100, string $search = ''): array
    {
        $safeOffset = max(0, $offset);
        $safeLimit = max(1, min($limit, 500));
        $query = 'users?select=telegram_id,username,first_name,last_name,phone_number,verified_at,created_at'
            . '&order=verified_at.desc'
            . '&limit=' . $safeLimit
            . '&offset=' . $safeOffset;

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $sanitized = str_replace(['(', ')', ',', '*', '"', "'"], '', $trimmed);
            if ($sanitized !== '') {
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
        }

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

    public static function normalizeDigits(string $input): string
    {
        return str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $input
        );
    }

    public static function normalizePhone(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $ascii = self::normalizeDigits(trim($raw));
        if ($ascii === '') {
            return null;
        }
        $hasPlus = str_starts_with($ascii, '+');
        $digits = preg_replace('/\D+/', '', $ascii) ?? '';
        if ($digits === '' || strlen($digits) < 7 || strlen($digits) > 16) {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $hasPlus = true;
        }
        if (preg_match('/^0(9\d{9})$/', $digits, $m)) {
            return '+98' . $m[1];
        }
        if (preg_match('/^(9\d{9})$/', $digits, $m)) {
            return '+98' . $m[1];
        }
        if (preg_match('/^98(9\d{9})$/', $digits, $m)) {
            return '+98' . $m[1];
        }
        return ($hasPlus ? '+' : '+') . $digits;
    }

    /**
     * Generate possible stored phone variants in `public.users` to maximize match accuracy.
     *
     * @return array<int, string>
     */
    public static function buildPhoneLookupCandidates(string $phone): array
    {
        $normalized = self::normalizePhone($phone);
        if ($normalized === null) {
            return [];
        }
        $digits = ltrim($normalized, '+');
        $candidates = [$normalized, $digits];
        if (preg_match('/^98(9\d{9})$/', $digits, $m)) {
            $candidates[] = '0' . $m[1];
            $candidates[] = $m[1];
        }
        return array_values(array_unique($candidates));
    }

    /**
     * @return array{total: int, active: int, with_tg_id: int}
     */
    public function getSignalMemberStats(): array
    {
        $batch = $this->requestBatch([
            'total' => ['path' => 'signal_members?select=id&limit=1', 'headers' => ['Prefer: count=exact', 'Range: 0-0']],
            'active' => ['path' => 'signal_members?select=id&is_active=eq.true&limit=1', 'headers' => ['Prefer: count=exact', 'Range: 0-0']],
            'with_tg' => ['path' => 'signal_members?select=id&telegram_id=not.is.null&limit=1', 'headers' => ['Prefer: count=exact', 'Range: 0-0']],
        ]);
        if (isset($batch['total']) && !$batch['total']['ok']) {
            throw new RuntimeException((string)($batch['total']['error'] ?? 'Failed to query signal_members'));
        }
        return [
            'total' => $this->extractCountFromHeaders($batch['total']['headers'] ?? []),
            'active' => ($batch['active']['ok'] ?? false) ? $this->extractCountFromHeaders($batch['active']['headers']) : 0,
            'with_tg_id' => ($batch['with_tg']['ok'] ?? false) ? $this->extractCountFromHeaders($batch['with_tg']['headers']) : 0,
        ];
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function listSignalMembers(
        string $search = '',
        string $status = 'all',
        int $page = 1,
        int $perPage = 25,
        string $sort = 'created_at.desc'
    ): array {
        $allowedSorts = ['created_at.desc', 'created_at.asc', 'full_name.asc', 'telegram_id.desc'];
        $safeSort = in_array($sort, $allowedSorts, true) ? $sort : 'created_at.desc';
        $safePage = max(1, $page);
        $safePerPage = max(5, min($perPage, 100));
        $offset = ($safePage - 1) * $safePerPage;

        $query = 'signal_members?select=id,phone_number,telegram_id,full_name,is_active,created_at,updated_at'
            . '&order=' . rawurlencode($safeSort)
            . '&limit=' . $safePerPage
            . '&offset=' . $offset;

        if ($status === 'active') {
            $query .= '&is_active=eq.true';
        } elseif ($status === 'paused') {
            $query .= '&is_active=eq.false';
        }

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $sanitized = self::normalizeDigits(str_replace(['(', ')', ',', '*', '"', "'"], '', $trimmed));
            if ($sanitized !== '') {
                $encodedLike = rawurlencode('*' . $sanitized . '*');
                $clauses = [
                    'full_name.ilike.' . $encodedLike,
                    'phone_number.ilike.' . $encodedLike,
                ];
                if (preg_match('/^\d{3,20}$/', $sanitized)) {
                    $clauses[] = 'telegram_id.eq.' . $sanitized;
                }
                $query .= '&or=(' . implode(',', $clauses) . ')';
            }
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
     * @return array<int, array<string, mixed>>
     */
    public function fetchAllSignalMembers(bool $activeOnly = false, int $offset = 0, int $limit = 500): array
    {
        $safeOffset = max(0, $offset);
        $safeLimit = max(1, min($limit, 500));
        $query = 'signal_members?select=id,phone_number,telegram_id,full_name,is_active,created_at,updated_at'
            . '&order=id.asc'
            . '&limit=' . $safeLimit
            . '&offset=' . $safeOffset;
        if ($activeOnly) {
            $query .= '&is_active=eq.true';
        }
        $res = $this->request('GET', $query);
        return is_array($res['data']) ? $res['data'] : [];
    }

    public function createSignalMember(
        ?string $fullName,
        ?string $phoneNumber,
        ?int $telegramId,
        bool $isActive = true
    ): void {
        $cleanPhone = self::normalizePhone($phoneNumber);
        if ($cleanPhone === null && ($telegramId === null || $telegramId <= 0)) {
            throw new InvalidArgumentException('Phone number or Telegram ID is required.');
        }
        $nowIso = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $payload = [
            'full_name' => ($fullName !== null && trim($fullName) !== '') ? trim($fullName) : null,
            'phone_number' => $cleanPhone,
            'telegram_id' => ($telegramId !== null && $telegramId > 0) ? $telegramId : null,
            'is_active' => $isActive,
            'updated_at' => $nowIso,
        ];
        $this->request('POST', 'signal_members', $payload, ['Prefer: return=minimal']);
    }

    /**
     * @param array<int, array{full_name: ?string, phone_number: ?string, telegram_id: ?int}> $items
     * @return array{inserted: int, skipped: int}
     */
    public function bulkCreateSignalMembers(array $items): array
    {
        $existingPhones = [];
        $existingTgIds = [];
        $offset = 0;
        while ($offset < 20000) {
            $batch = $this->fetchAllSignalMembers(false, $offset, 500);
            if (empty($batch)) {
                break;
            }
            foreach ($batch as $row) {
                if (!empty($row['phone_number'])) {
                    $p = self::normalizePhone((string)$row['phone_number']);
                    if ($p !== null) {
                        $existingPhones[$p] = true;
                    }
                }
                if (!empty($row['telegram_id'])) {
                    $existingTgIds[(string)$row['telegram_id']] = true;
                }
            }
            if (count($batch) < 500) {
                break;
            }
            $offset += 500;
        }

        $nowIso = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $toInsert = [];
        $skipped = 0;

        foreach ($items as $item) {
            $cleanPhone = self::normalizePhone($item['phone_number'] ?? null);
            $tgId = isset($item['telegram_id']) && (int)$item['telegram_id'] > 0 ? (int)$item['telegram_id'] : null;
            if ($cleanPhone === null && $tgId === null) {
                $skipped++;
                continue;
            }
            if (($cleanPhone !== null && isset($existingPhones[$cleanPhone])) || ($tgId !== null && isset($existingTgIds[(string)$tgId]))) {
                $skipped++;
                continue;
            }
            if ($cleanPhone !== null) {
                $existingPhones[$cleanPhone] = true;
            }
            if ($tgId !== null) {
                $existingTgIds[(string)$tgId] = true;
            }
            $name = isset($item['full_name']) && trim((string)$item['full_name']) !== '' ? trim((string)$item['full_name']) : null;
            $toInsert[] = [
                'full_name' => $name,
                'phone_number' => $cleanPhone,
                'telegram_id' => $tgId,
                'is_active' => true,
                'updated_at' => $nowIso,
            ];
        }

        $inserted = 0;
        foreach (array_chunk($toInsert, 200) as $chunk) {
            $this->request('POST', 'signal_members', $chunk, ['Prefer: return=minimal']);
            $inserted += count($chunk);
        }

        return ['inserted' => $inserted, 'skipped' => $skipped];
    }

    public function updateSignalMember(
        int $id,
        ?string $fullName,
        ?string $phoneNumber,
        ?int $telegramId,
        bool $isActive
    ): void {
        $cleanPhone = self::normalizePhone($phoneNumber);
        if ($cleanPhone === null && ($telegramId === null || $telegramId <= 0)) {
            throw new InvalidArgumentException('Phone number or Telegram ID is required.');
        }
        $nowIso = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $payload = [
            'full_name' => ($fullName !== null && trim($fullName) !== '') ? trim($fullName) : null,
            'phone_number' => $cleanPhone,
            'telegram_id' => ($telegramId !== null && $telegramId > 0) ? $telegramId : null,
            'is_active' => $isActive,
            'updated_at' => $nowIso,
        ];
        $this->request('PATCH', 'signal_members?id=eq.' . $id, $payload, ['Prefer: return=minimal']);
    }

    public function setSignalMemberActive(int $id, bool $isActive): void
    {
        $nowIso = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $this->request(
            'PATCH',
            'signal_members?id=eq.' . $id,
            ['is_active' => $isActive, 'updated_at' => $nowIso],
            ['Prefer: return=minimal']
        );
    }

    public function deleteSignalMember(int $id): void
    {
        $this->request('DELETE', 'signal_members?id=eq.' . $id);
    }

    /**
     * Lookup verified bot users matching normalized phone numbers.
     *
     * @param array<int, string> $phones
     * @return array<string, int> Map of normalized phone => telegram_id
     */
    public function resolveTelegramIdsForPhones(array $phones): array
    {
        $allCandidates = [];
        $candidateToNormalized = [];
        foreach ($phones as $rawPhone) {
            $norm = self::normalizePhone($rawPhone);
            if ($norm === null) {
                continue;
            }
            foreach (self::buildPhoneLookupCandidates($norm) as $cand) {
                $allCandidates[] = $cand;
                $candidateToNormalized[$cand] = $norm;
            }
        }
        $allCandidates = array_values(array_unique($allCandidates));
        if (empty($allCandidates)) {
            return [];
        }

        $resolved = [];
        foreach (array_chunk($allCandidates, 80) as $chunk) {
            $inList = implode(',', array_map(static fn (string $v): string => '"' . str_replace('"', '', $v) . '"', $chunk));
            $res = $this->request(
                'GET',
                'users?select=telegram_id,phone_number&phone_number=in.(' . rawurlencode($inList) . ')'
            );
            $rows = is_array($res['data']) ? $res['data'] : [];
            foreach ($rows as $row) {
                $tgId = isset($row['telegram_id']) ? (int)$row['telegram_id'] : 0;
                $pRaw = (string)($row['phone_number'] ?? '');
                if ($tgId <= 0 || $pRaw === '') {
                    continue;
                }
                $pNorm = self::normalizePhone($pRaw);
                if ($pNorm !== null) {
                    $resolved[$pNorm] = $tgId;
                }
                if (isset($candidateToNormalized[$pRaw])) {
                    $resolved[$candidateToNormalized[$pRaw]] = $tgId;
                }
            }
        }
        return $resolved;
    }

    /**
     * Sync missing telegram_id values on signal_members from verified bot users by phone number.
     *
     * @return array{checked: int, resolved: int}
     */
    public function resolveMissingSignalTelegramIds(): array
    {
        $res = $this->request(
            'GET',
            'signal_members?select=id,phone_number&telegram_id=is.null&phone_number=not.is.null&limit=500'
        );
        $missingRows = is_array($res['data']) ? $res['data'] : [];
        if (empty($missingRows)) {
            return ['checked' => 0, 'resolved' => 0];
        }

        $phones = [];
        foreach ($missingRows as $r) {
            if (!empty($r['phone_number'])) {
                $phones[] = (string)$r['phone_number'];
            }
        }
        $phoneMap = $this->resolveTelegramIdsForPhones($phones);
        $resolvedCount = 0;
        $nowIso = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');

        foreach ($missingRows as $r) {
            $id = (int)($r['id'] ?? 0);
            $pNorm = self::normalizePhone((string)($r['phone_number'] ?? ''));
            if ($id > 0 && $pNorm !== null && isset($phoneMap[$pNorm])) {
                $this->request(
                    'PATCH',
                    'signal_members?id=eq.' . $id,
                    ['telegram_id' => $phoneMap[$pNorm], 'updated_at' => $nowIso],
                    ['Prefer: return=minimal']
                );
                $resolvedCount++;
            }
        }

        return ['checked' => count($missingRows), 'resolved' => $resolvedCount];
    }
}
