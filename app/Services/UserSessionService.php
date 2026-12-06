<?php
namespace App\Services;

use App\Core\Database;
use App\Core\Session;

/**
 * DB-Backed User Session Registry & Login History Service
 * Enables active session inspection, remote session revocation, and login audit trail.
 */
class UserSessionService
{
    public static function registerSession(int $userId, ?int $companyId, string $ip, string $userAgent): void
    {
        $sid = session_id();
        if (empty($sid)) {
            return;
        }

        try {
            $db = Database::getInstance();
            $ua = substr($userAgent, 0, 250);
            $ipClean = substr($ip, 0, 45);

            $db->execute(
                "INSERT INTO `user_sessions` (`session_id`, `user_id`, `company_id`, `ip_address`, `user_agent`, `logged_in_at`, `last_activity_at`, `revoked_at`, `revoked_by`)
                 VALUES (:sid, :uid, :comp_id, :ip, :ua, NOW(), NOW(), NULL, NULL)
                 ON DUPLICATE KEY UPDATE
                    `user_id` = VALUES(`user_id`),
                    `company_id` = VALUES(`company_id`),
                    `ip_address` = VALUES(`ip_address`),
                    `user_agent` = VALUES(`user_agent`),
                    `last_activity_at` = NOW(),
                    `revoked_at` = NULL,
                    `revoked_by` = NULL",
                [
                    'sid' => $sid,
                    'uid' => $userId,
                    'comp_id' => $companyId,
                    'ip' => $ipClean,
                    'ua' => $ua
                ]
            );
            $_SESSION['_sess_last_touch'] = time();
        } catch (\Throwable $e) {
            // Never break login if session table is temporarily unavailable
        }
    }

    /**
     * Check if the current PHP session has been remotely revoked or user was deactivated
     */
    public static function validateActiveSession(int $userId): array
    {
        $sid = session_id();
        try {
            $db = Database::getInstance();

            // 1. Verify user account is still active
            $user = $db->fetchOne(
                "SELECT `status`, `is_super_admin` FROM `users` WHERE `id` = :uid LIMIT 1",
                ['uid' => $userId]
            );
            if (!$user || $user['status'] !== 'active') {
                return ['valid' => false, 'reason' => 'Your account has been deactivated. Please contact your administrator.'];
            }

            // 2. Check if this session ID was explicitly revoked
            if (!empty($sid)) {
                $sess = $db->fetchOne(
                    "SELECT `id`, `revoked_at` FROM `user_sessions` WHERE `session_id` = :sid AND `user_id` = :uid LIMIT 1",
                    ['sid' => $sid, 'uid' => $userId]
                );

                if ($sess) {
                    if (!empty($sess['revoked_at'])) {
                        return ['valid' => false, 'reason' => 'Your session was revoked by an administrator. Please log in again.'];
                    }
                    // Throttled heartbeat update (at most once every 60s)
                    $lastTouch = (int)($_SESSION['_sess_last_touch'] ?? 0);
                    if (time() - $lastTouch >= 60) {
                        $db->execute(
                            "UPDATE `user_sessions` SET `last_activity_at` = NOW(), `company_id` = :comp_id WHERE `id` = :id",
                            ['comp_id' => Session::getCompanyId(), 'id' => (int)$sess['id']]
                        );
                        $_SESSION['_sess_last_touch'] = time();
                    }
                } else {
                    // Pre-existing session created before RBAC migration: register lazily so it stays valid
                    self::registerSession(
                        $userId,
                        Session::getCompanyId(),
                        $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                        $_SERVER['HTTP_USER_AGENT'] ?? ''
                    );
                }
            }

            return ['valid' => true, 'reason' => null];
        } catch (\Throwable $e) {
            return ['valid' => true, 'reason' => null];
        }
    }

    public static function markCurrentSessionLoggedOut(): void
    {
        $sid = session_id();
        $uid = Session::getUserId();
        if (empty($sid) || !$uid) {
            return;
        }
        try {
            $db = Database::getInstance();
            $db->execute(
                "UPDATE `user_sessions` SET `revoked_at` = NOW(), `revoked_by` = :uid WHERE `session_id` = :sid AND `revoked_at` IS NULL",
                ['uid' => $uid, 'sid' => $sid]
            );
        } catch (\Throwable $e) {
            // Silent
        }
    }

    public static function revokeSession(int $sessionRowId, int $targetUserId, int $revokedBy): bool
    {
        $db = Database::getInstance();
        return $db->execute(
            "UPDATE `user_sessions`
             SET `revoked_at` = NOW(), `revoked_by` = :by
             WHERE `id` = :id AND `user_id` = :uid AND `revoked_at` IS NULL",
            ['by' => $revokedBy, 'id' => $sessionRowId, 'uid' => $targetUserId]
        ) > 0;
    }

    public static function revokeAllUserSessions(int $targetUserId, int $revokedBy, ?string $exceptSessionId = null): int
    {
        $db = Database::getInstance();
        if ($exceptSessionId) {
            return $db->execute(
                "UPDATE `user_sessions`
                 SET `revoked_at` = NOW(), `revoked_by` = :by
                 WHERE `user_id` = :uid AND `revoked_at` IS NULL AND `session_id` != :except_sid",
                ['by' => $revokedBy, 'uid' => $targetUserId, 'except_sid' => $exceptSessionId]
            );
        }

        return $db->execute(
            "UPDATE `user_sessions`
             SET `revoked_at` = NOW(), `revoked_by` = :by
             WHERE `user_id` = :uid AND `revoked_at` IS NULL",
            ['by' => $revokedBy, 'uid' => $targetUserId]
        );
    }

    public static function getUserSessions(int $userId, int $limit = 25): array
    {
        $db = Database::getInstance();
        $limit = max(1, min(100, $limit));
        return $db->fetchAll(
            "SELECT us.*, u.full_name as revoked_by_name
             FROM `user_sessions` us
             LEFT JOIN `users` u ON u.id = us.revoked_by
             WHERE us.user_id = :uid
             ORDER BY (us.revoked_at IS NULL) DESC, us.last_activity_at DESC
             LIMIT {$limit}",
            ['uid' => $userId]
        );
    }

    public static function recordLoginAttempt(
        ?int $userId,
        ?int $companyId,
        string $identifier,
        string $status,
        ?string $failureReason,
        string $ip,
        string $userAgent
    ): void {
        try {
            $db = Database::getInstance();
            $db->execute(
                "INSERT INTO `user_login_history` (`user_id`, `company_id`, `login_identifier`, `status`, `failure_reason`, `ip_address`, `user_agent`)
                 VALUES (:uid, :comp_id, :ident, :status, :reason, :ip, :ua)",
                [
                    'uid' => $userId,
                    'comp_id' => $companyId,
                    'ident' => substr($identifier, 0, 150),
                    'status' => in_array($status, ['success', 'failed', 'blocked'], true) ? $status : 'failed',
                    'reason' => $failureReason ? substr($failureReason, 0, 120) : null,
                    'ip' => substr($ip, 0, 45),
                    'ua' => substr($userAgent, 0, 250)
                ]
            );
        } catch (\Throwable $e) {
            // Silent
        }
    }

    public static function getLoginHistory(int $userId, int $limit = 50): array
    {
        $db = Database::getInstance();
        $limit = max(1, min(200, $limit));
        return $db->fetchAll(
            "SELECT * FROM `user_login_history`
             WHERE `user_id` = :uid
             ORDER BY `id` DESC
             LIMIT {$limit}",
            ['uid' => $userId]
        );
    }
}
