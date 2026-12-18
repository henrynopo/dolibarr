<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * Per-user account lockout after repeated TOTP failures.
 *
 * Strategy:
 *   - On every failed TOTP attempt, increment failed_count.
 *   - On first failure (count goes 0→1), record first_fail_at.
 *   - When failed_count reaches STRONGAUTH_LOCKOUT_MAX_FAILED, set locked_until
 *     to now + STRONGAUTH_LOCKOUT_DURATION seconds and clear the counter.
 *   - Successful verification clears failed_count (counter is reset on success).
 *
 * State table: llx_strongauth_lockout (one row per user: UNIQUE KEY uk_user)
 *
 * The lockout is GLOBAL per user (not per entity): failure counters and the
 * locked_until flag are enforced across all multicompany entities, so an
 * attacker cannot reset the counter by hopping between entity login pages.
 * Every statement is therefore keyed on fk_user only — the entity column just
 * records which company saw the first failure.
 *
 * locked_until is stored and read through StrongAuth_Time only (UTC). The
 * module never builds or parses these columns with $db->idate() or a bare
 * strtotime(): both follow the PHP server timezone, and a lock whose end
 * depends on the host configuration is not a lock.
 */

class StrongAuth_Lockout
{
    /**
     * Returns true if the user is currently locked out.
     *
     * @param	DoliDB	$db	Database handler
     * @param	int		$userId	User id
     * @return	boolean
     */
    public static function isLocked(DoliDB $db, int $userId): bool
    {
        $until = self::getLockedUntil($db, $userId);
        if ($until === null) {
            return false;
        }
        return StrongAuth_Time::isFuture($until);
    }

    /**
     * Record a failed second-factor attempt. May trigger a new lockout if the
     * configured threshold is reached (STRONGAUTH_LOCKOUT_MAX_FAILED = 1 locks
     * on the first failure). Returns true if the failure caused a lockout (so
     * the caller can log EVENT_LOGIN_LOCKED).
     *
     * The counter update is serialized on the user's row (SELECT ... FOR
     * UPDATE), so two failures arriving together are both counted.
     *
     * @param	DoliDB	$db	Database handler
     * @param	int		$userId	User id
     * @return	boolean	True when this failure locked the account
     */
    public static function recordFailure(DoliDB $db, int $userId): bool
    {
        global $conf;

        $max  = (int) ($conf->global->STRONGAUTH_LOCKOUT_MAX_FAILED ?? 5);
        $dur  = (int) ($conf->global->STRONGAUTH_LOCKOUT_DURATION  ?? 900);
        if ($max < 1)   $max = 1;
        if ($dur < 60)  $dur = 60;
        if ($dur > 86400) $dur = 86400;

        $db->begin();
        try {
            $row = self::fetchRow($db, $userId, true);
            if ($row === null) {
                // First failure seen for this account.
                $ins = $db->query("INSERT INTO ".MAIN_DB_PREFIX."strongauth_lockout"
                         . " (fk_user, failed_count, first_fail_at, locked_until, entity)"
                         . " VALUES (".$userId.", 1, '".StrongAuth_Time::sqlNow()."', NULL, ".(int) $conf->entity.")");
                if ($ins) {
                    if ($max > 1) {
                        $db->commit();
                        return false;
                    }
                    // Threshold of 1: the very first failure is the lock.
                    $unlockAt = StrongAuth_Time::sqlNow(time() + $dur);
                    $lock = $db->query("UPDATE ".MAIN_DB_PREFIX."strongauth_lockout"
                            . " SET failed_count = 0, locked_until = '".$unlockAt."'"
                            . " WHERE fk_user = ".(int) $userId);
                    if (!$lock) {
                        throw new RuntimeException('cannot lock the account: '.$db->lasterror);
                    }
                    $db->commit();
                    return true;
                }
                // Lost the race against another request creating the row:
                // continue with that row (anything else is a real error).
                $row = self::fetchRow($db, $userId, true);
                if ($row === null) {
                    throw new RuntimeException('cannot create the lockout row: '.$db->lasterror);
                }
            }

            $newCount = ((int) $row->failed_count) + 1;
            $first    = !empty($row->first_fail_at) ? "'".$db->escape($row->first_fail_at)."'" : "'".StrongAuth_Time::sqlNow()."'";
            $lockSql  = '';
            $justLocked = false;
            if ($newCount >= $max) {
                $unlockAt = StrongAuth_Time::sqlNow(time() + $dur);
                $lockSql  = ", locked_until = '".$unlockAt."'";
                $justLocked = true;
                // Reset counter so user gets a fresh quota after the lockout expires.
                $newCount = 0;
            }
            $upd = $db->query("UPDATE ".MAIN_DB_PREFIX."strongauth_lockout SET"
                     . " failed_count = ".$newCount.","
                     . " first_fail_at = ".$first.$lockSql
                     . " WHERE fk_user = ".$userId);
            if (!$upd) {
                throw new RuntimeException('cannot update the lockout row: '.$db->lasterror);
            }
            $db->commit();
            return $justLocked;
        } catch (Throwable $e) {
            $db->rollback();
            dol_syslog('StrongAuth_Lockout::recordFailure failed: '.$e->getMessage(), LOG_ERR);
            return false;
        }
    }

    /**
     * Record a successful verification — clear the counter.
     *
     * @param	DoliDB	$db	Database handler
     * @param	int		$userId	User id
     * @return	void
     */
    public static function recordSuccess(DoliDB $db, int $userId): void
    {
        $db->query("UPDATE ".MAIN_DB_PREFIX."strongauth_lockout SET"
                 . " failed_count = 0,"
                 . " first_fail_at = NULL"
                 . " WHERE fk_user = ".$userId);
    }

    /**
     * Force-clear a lockout (admin override).
     *
     * @param	DoliDB	$db	Database handler
     * @param	int		$userId	User id
     * @return	void
     */
    public static function clear(DoliDB $db, int $userId): void
    {
        $db->query("UPDATE ".MAIN_DB_PREFIX."strongauth_lockout SET"
                 . " failed_count = 0,"
                 . " first_fail_at = NULL,"
                 . " locked_until = NULL"
                 . " WHERE fk_user = ".$userId);
    }

    /**
     * @param	DoliDB	$db		Database handler
     * @param	int		$userId	User id
     * @return	string|null	locked_until as stored (UTC string), null when not locked
     */
    private static function getLockedUntil(DoliDB $db, int $userId): ?string
    {
        $row = self::fetchRow($db, $userId);
        if ($row === null || empty($row->locked_until)) {
            return null;
        }
        return (string) $row->locked_until;
    }

    /**
     * @param	DoliDB	$db			Database handler
     * @param	int		$userId		User id
     * @param	boolean	$forUpdate	Lock the row until the end of the transaction
     * @return	stdClass|null	The counter row, null when the user has none
     */
    private static function fetchRow(DoliDB $db, int $userId, bool $forUpdate = false): ?\stdClass
    {
        $res = $db->query("SELECT failed_count, first_fail_at, locked_until"
                         ." FROM ".MAIN_DB_PREFIX."strongauth_lockout"
                         ." WHERE fk_user = ".(int) $userId
                         .($forUpdate ? " FOR UPDATE" : ""));
        if (!$res || !$db->num_rows($res)) {
            return null;
        }
        $row = $db->fetch_object($res);
        $db->free($res);
        return $row === false ? null : $row;
    }
}
