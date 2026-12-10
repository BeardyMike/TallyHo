<?php

declare(strict_types=1);

namespace Config;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Least-privilege PDO connection factory for Microsoft SQL Server (pdo_sqlsrv).
 * Maintains separate connection pools for:
 *  - 'read'        -> tallyho_reader (SELECT only)
 *  - 'participant' -> tallyho_participant (SELECT + scoped INSERT/UPDATE)
 *  - 'moderator'   -> tallyho_moderator (SELECT + Q&A status UPDATE + audit INSERT)
 *  - 'host'        -> tallyho_host (Session/Question/Moderation DML)
 */
final class Database
{
    /** @var array<string, PDO> */
    private static array $connections = [];

    public static function connection(string $role = 'read'): PDO
    {
        if (isset(self::$connections[$role])) {
            return self::$connections[$role];
        }

        $host = $_ENV['DB_HOST'] ?? '127.0.0.1';
        $port = $_ENV['DB_PORT'] ?? '1433';
        $db   = $_ENV['DB_NAME'] ?? 'TallyHoDB';
        $encrypt = $_ENV['DB_ENCRYPT'] ?? 'yes';
        $trustCert = $_ENV['DB_TRUST_SERVER_CERT'] ?? 'no';

        [$user, $pass] = match ($role) {
            'read'        => [$_ENV['DB_READ_USER'] ?? 'tallyho_reader', $_ENV['DB_READ_PASS'] ?? ''],
            'participant' => [$_ENV['DB_PARTICIPANT_USER'] ?? 'tallyho_participant', $_ENV['DB_PARTICIPANT_PASS'] ?? ''],
            'moderator'   => [$_ENV['DB_MODERATOR_USER'] ?? 'tallyho_moderator', $_ENV['DB_MODERATOR_PASS'] ?? ''],
            'host'        => [$_ENV['DB_HOST_USER'] ?? 'tallyho_host', $_ENV['DB_HOST_PASS'] ?? ''],
            default       => throw new RuntimeException("Unknown database role: {$role}"),
        };

        $dsn = sprintf(
            'sqlsrv:Server=%s,%s;Database=%s;Encrypt=%s;TrustServerCertificate=%s',
            $host,
            $port,
            $db,
            $encrypt,
            $trustCert
        );

        try {
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            error_log('[TallyHo DB Error] Role=' . $role . ' Message=' . $e->getMessage());
            throw new RuntimeException('Database connection failed.');
        }

        self::$connections[$role] = $pdo;
        return $pdo;
    }
}
