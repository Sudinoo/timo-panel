<?php
declare(strict_types=1);

final class TimoMysql
{
    private PDO $pdo;

    public function __construct(
        string $host,
        int $port,
        string $dbName,
        string $username,
        string $password
    ) {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $host,
            $port > 0 ? $port : 3306,
            $dbName
        );
        $this->pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            (string)($config['db_host'] ?? 'localhost'),
            (int)($config['db_port'] ?? 3306),
            (string)($config['db_name'] ?? ''),
            (string)($config['db_user'] ?? ''),
            (string)($config['db_pass'] ?? '')
        );
    }

    public function ensureSchema(): void
    {
        $statements = [
            "CREATE TABLE IF NOT EXISTS `timo_admins` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `username` VARCHAR(64) NOT NULL,
              `display_name` VARCHAR(120) NOT NULL DEFAULT '',
              `telegram_id` VARCHAR(32) NULL DEFAULT NULL,
              `password_hash` VARCHAR(255) NOT NULL,
              `role` ENUM('superadmin', 'admin') NOT NULL DEFAULT 'admin',
              `is_active` TINYINT(1) NOT NULL DEFAULT 1,
              `last_login_at` DATETIME NULL DEFAULT NULL,
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uniq_timo_admins_username` (`username`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `timo_login_attempts` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `ip_address` VARCHAR(45) NOT NULL,
              `username` VARCHAR(64) NOT NULL DEFAULT '',
              `was_successful` TINYINT(1) NOT NULL DEFAULT 0,
              `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_timo_attempts_ip_time` (`ip_address`, `attempted_at`),
              KEY `idx_timo_attempts_user_time` (`username`, `attempted_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `timo_audit_logs` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `admin_id` INT UNSIGNED NULL DEFAULT NULL,
              `admin_username` VARCHAR(64) NOT NULL DEFAULT 'system',
              `action` VARCHAR(80) NOT NULL,
              `target` VARCHAR(160) NOT NULL DEFAULT '',
              `details_json` TEXT NULL,
              `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
              `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_timo_audit_created` (`created_at`),
              KEY `idx_timo_audit_action` (`action`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

            "CREATE TABLE IF NOT EXISTS `timo_settings` (
              `setting_key` VARCHAR(80) NOT NULL,
              `setting_value` TEXT NOT NULL,
              `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`setting_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($statements as $sql) {
            $this->pdo->exec($sql);
        }

        $this->ensureAdminTelegramColumn();
    }

    public function ensureAdminTelegramColumn(): void
    {
        try {
            $stmt = $this->pdo->query("SHOW COLUMNS FROM `timo_admins` LIKE 'telegram_id'");
            if ($stmt !== false && $stmt->fetch() === false) {
                $this->pdo->exec("ALTER TABLE `timo_admins` ADD COLUMN `telegram_id` VARCHAR(32) NULL DEFAULT NULL AFTER `display_name`");
            }
        } catch (Throwable) {
            // Safe ignore if database user lacks ALTER privilege on pre-existing table
        }
    }

    public function countAdmins(): int
    {
        try {
            $stmt = $this->pdo->query('SELECT COUNT(*) AS cnt FROM `timo_admins`');
            $row = $stmt->fetch();
            return (int)($row['cnt'] ?? 0);
        } catch (Throwable) {
            return 0;
        }
    }

    public function countActiveSuperadmins(): int
    {
        $stmt = $this->pdo->query("SELECT COUNT(*) AS cnt FROM `timo_admins` WHERE role = 'superadmin' AND is_active = 1");
        $row = $stmt->fetch();
        return (int)($row['cnt'] ?? 0);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAdminByUsername(string $username): ?array
    {
        $this->ensureAdminTelegramColumn();
        $stmt = $this->pdo->prepare(
            'SELECT id, username, display_name, telegram_id, password_hash, role, is_active, last_login_at, created_at
             FROM `timo_admins`
             WHERE username = :username
             LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAdminById(int $id): ?array
    {
        $this->ensureAdminTelegramColumn();
        $stmt = $this->pdo->prepare(
            'SELECT id, username, display_name, telegram_id, role, is_active, last_login_at, created_at
             FROM `timo_admins`
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAdmins(): array
    {
        $this->ensureAdminTelegramColumn();
        $stmt = $this->pdo->query(
            'SELECT id, username, display_name, telegram_id, role, is_active, last_login_at, created_at
             FROM `timo_admins`
             ORDER BY id ASC'
        );
        return $stmt->fetchAll();
    }

    public function createAdmin(
        string $username,
        string $displayName,
        string $plainPassword,
        string $role = 'admin',
        ?string $telegramId = null
    ): int {
        $this->ensureAdminTelegramColumn();
        $normalizedRole = $role === 'superadmin' ? 'superadmin' : 'admin';
        $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
        $cleanTgId = ($telegramId !== null && trim($telegramId) !== '') ? trim($telegramId) : null;
        $stmt = $this->pdo->prepare(
            'INSERT INTO `timo_admins` (username, display_name, telegram_id, password_hash, role, is_active)
             VALUES (:username, :display_name, :telegram_id, :password_hash, :role, 1)'
        );
        $stmt->execute([
            ':username' => $username,
            ':display_name' => $displayName !== '' ? $displayName : $username,
            ':telegram_id' => $cleanTgId,
            ':password_hash' => $hash,
            ':role' => $normalizedRole,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updateAdminDetails(
        int $adminId,
        string $displayName,
        string $role,
        ?string $telegramId,
        ?string $newPlainPassword = null
    ): void {
        $this->ensureAdminTelegramColumn();
        $normalizedRole = $role === 'superadmin' ? 'superadmin' : 'admin';
        $cleanTgId = ($telegramId !== null && trim($telegramId) !== '') ? trim($telegramId) : null;
        if ($newPlainPassword !== null && $newPlainPassword !== '') {
            $hash = password_hash($newPlainPassword, PASSWORD_DEFAULT);
            $stmt = $this->pdo->prepare(
                'UPDATE `timo_admins`
                 SET display_name = :display_name, telegram_id = :telegram_id, role = :role, password_hash = :hash
                 WHERE id = :id'
            );
            $stmt->execute([
                ':display_name' => $displayName,
                ':telegram_id' => $cleanTgId,
                ':role' => $normalizedRole,
                ':hash' => $hash,
                ':id' => $adminId,
            ]);
        } else {
            $stmt = $this->pdo->prepare(
                'UPDATE `timo_admins`
                 SET display_name = :display_name, telegram_id = :telegram_id, role = :role
                 WHERE id = :id'
            );
            $stmt->execute([
                ':display_name' => $displayName,
                ':telegram_id' => $cleanTgId,
                ':role' => $normalizedRole,
                ':id' => $adminId,
            ]);
        }
    }

    public function deleteAdmin(int $adminId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM `timo_admins` WHERE id = :id');
        $stmt->execute([':id' => $adminId]);
    }

    public function updateLastLogin(int $adminId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE `timo_admins` SET last_login_at = UTC_TIMESTAMP() WHERE id = :id'
        );
        $stmt->execute([':id' => $adminId]);
    }

    public function updateAdminPassword(int $adminId, string $plainPassword): void
    {
        $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare(
            'UPDATE `timo_admins` SET password_hash = :hash WHERE id = :id'
        );
        $stmt->execute([
            ':hash' => $hash,
            ':id' => $adminId,
        ]);
    }

    public function setAdminActive(int $adminId, bool $active): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE `timo_admins` SET is_active = :active WHERE id = :id'
        );
        $stmt->execute([
            ':active' => $active ? 1 : 0,
            ':id' => $adminId,
        ]);
    }

    public function isRateLimited(string $ip, string $username, int $maxFailures = 5, int $windowMinutes = 15): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS fail_count
             FROM `timo_login_attempts`
             WHERE was_successful = 0
               AND attempted_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL :mins MINUTE)
               AND (ip_address = :ip OR (username <> "" AND username = :username))'
        );
        $stmt->bindValue(':mins', $windowMinutes, PDO::PARAM_INT);
        $stmt->bindValue(':ip', $ip, PDO::PARAM_STR);
        $stmt->bindValue(':username', $username, PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch();
        return ((int)($row['fail_count'] ?? 0)) >= $maxFailures;
    }

    public function recordLoginAttempt(string $ip, string $username, bool $successful): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO `timo_login_attempts` (ip_address, username, was_successful, attempted_at)
             VALUES (:ip, :username, :ok, UTC_TIMESTAMP())'
        );
        $stmt->execute([
            ':ip' => $ip,
            ':username' => $username,
            ':ok' => $successful ? 1 : 0,
        ]);
    }

    /**
     * @param array<string, mixed> $details
     */
    public function logAudit(
        ?int $adminId,
        string $adminUsername,
        string $action,
        string $target = '',
        array $details = [],
        string $ip = ''
    ): void {
        $json = empty($details) ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt = $this->pdo->prepare(
            'INSERT INTO `timo_audit_logs` (admin_id, admin_username, action, target, details_json, ip_address, created_at)
             VALUES (:admin_id, :admin_username, :action, :target, :details_json, :ip_address, UTC_TIMESTAMP())'
        );
        $stmt->execute([
            ':admin_id' => $adminId,
            ':admin_username' => $adminUsername !== '' ? $adminUsername : 'system',
            ':action' => $action,
            ':target' => $target,
            ':details_json' => $json,
            ':ip_address' => $ip,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAuditLogs(int $limit = 60): array
    {
        $safeLimit = max(1, min($limit, 250));
        $stmt = $this->pdo->prepare(
            'SELECT id, admin_id, admin_username, action, target, details_json, ip_address, created_at
             FROM `timo_audit_logs`
             ORDER BY id DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':lim', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, string>
     */
    public function getAllSettings(): array
    {
        $stmt = $this->pdo->query('SELECT setting_key, setting_value FROM `timo_settings`');
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string)$row['setting_key']] = (string)$row['setting_value'];
        }
        return $out;
    }

    public function setSetting(string $key, string $value): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO `timo_settings` (setting_key, setting_value)
             VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $stmt->execute([
            ':k' => $key,
            ':v' => $value,
        ]);
    }
}
