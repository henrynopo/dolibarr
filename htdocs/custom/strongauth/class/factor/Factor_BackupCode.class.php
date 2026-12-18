<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * Backup codes — one-time recovery codes generated alongside TOTP enrollment.
 *
 * Properties:
 *   - 10 codes per user by default (admin-configurable)
 *   - 8 hex characters per code (~32 bits of entropy, plenty against online guessing given rate limits)
 *   - Stored as bcrypt hashes — even with DB + AES key, attacker cannot recover plaintext codes
 *   - On successful consume: row marked used=1 with used_at, used_ip, used_user_agent
 *   - Successful login with backup code triggers a warning event for the user to regenerate
 */

class Factor_BackupCode implements FactorInterface
{
    const CODE_LENGTH = 8;     // hex chars (4 bytes of randomness = 32 bits)

    public function id(): string
    {
        return 'backupcode';
    }

    public function label(): string
    {
        return 'Backup code';
    }

    public function isAvailable(array $authPath): bool
    {
        return in_array('backupcode', $authPath['available_factors'], true);
    }

    /**
     * Generate a fresh set of backup codes for a user. INVALIDATES any previously
     * unused codes (regeneration produces a new set; old ones are deleted).
     * Runs in one transaction and throws RuntimeException when a statement fails,
     * so the previous set is kept intact unless the new one was written completely.
     *
     * @param  int      $userId  Target user id.
     * @return string[] Plaintext codes, to be shown once to the user.
     * @throws RuntimeException On database error (nothing is changed).
     */
    public function generate(int $userId): array
    {
        global $conf, $db, $user;
        $count = (int) ($conf->global->STRONGAUTH_BACKUPCODE_COUNT ?? 10);
        if ($count < 1)   $count = 1;
        if ($count > 50)  $count = 50;

        $db->begin();
        try {
            // Wipe any existing codes for this user (regeneration invalidates old).
            // Every statement is checked: codes reported as generated must all exist.
            $sqlDelete = "DELETE FROM ".MAIN_DB_PREFIX."strongauth_backupcode"
                     . " WHERE fk_user = ".(int) $userId
                     . " AND entity = ".(int) $conf->entity;
            if (!$db->query($sqlDelete)) {
                throw new RuntimeException('backupcode: delete failed: '.$db->lasterror);
            }

            $plaintextList = array();
            $tuples = array();
            $now = StrongAuth_Time::sqlNow();

            // Hashing is CPU work; the rows all go in ONE statement.
            for ($i = 0; $i < $count; $i++) {
                $code = bin2hex(random_bytes(self::CODE_LENGTH / 2));
                $plaintextList[] = $code;
                $tuples[] = "("
                    .(int) $userId.", "
                    ."'".$db->escape(password_hash($code, PASSWORD_BCRYPT))."', "
                    ."'".$now."', "
                    .(int) $conf->entity
                    .")";
            }
            $sql = "INSERT INTO ".MAIN_DB_PREFIX."strongauth_backupcode"
                 . " (fk_user, code_hash, created_at, entity)"
                 . " VALUES ".implode(', ', $tuples);
            if (!$db->query($sql)) {
                throw new RuntimeException('backupcode: insert failed: '.$db->lasterror);
            }

            StrongAuth_Audit::log(
                $db,
                $userId,
                null,
                StrongAuth_Audit::EVENT_BACKUPCODE_REGEN,
                'backupcode',
                'count='.$count.', actor='.($user->id ?? 'self')
            );

            $db->commit();
            return $plaintextList;
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * Verify a backup code. Consumes it on success (marks used=1).
     * Returns true only if the code matches an unused row AND the bcrypt verifies.
     *
     * @return bool
     */
    public function verify(int $userId, string $code, array $context = array()): bool
    {
        $code = dol_strtolower(trim($code ?? ''));
        if ($code === '' || strlen($code) !== self::CODE_LENGTH || !ctype_xdigit($code)) {
            return false;
        }

        global $conf, $db;
        $sql = "SELECT rowid, code_hash FROM ".MAIN_DB_PREFIX."strongauth_backupcode"
             . " WHERE fk_user = ".(int) $userId
             . " AND used = 0"
             . " AND entity = ".(int) $conf->entity;
        $res = $db->query($sql);
        if (!$res) {
            return false;
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250);

        while ($row = $db->fetch_object($res)) {
            if (password_verify($code, $row->code_hash)) {
                // Consume this row — single-use, even when two requests present
                // the same code together: only the request whose UPDATE hits the
                // still-unused row may pass.
                $upd = $db->query(
                    "UPDATE ".MAIN_DB_PREFIX."strongauth_backupcode SET"
                    ." used = 1,"
                    ." used_at = '".StrongAuth_Time::sqlNow()."',"
                    ." used_ip = '".$db->escape($ip)."',"
                    ." used_user_agent = '".$db->escape($ua)."'"
                    ." WHERE rowid = ".(int) $row->rowid
                    ." AND used = 0"
                );
                $consumed = $upd && (int) $db->affected_rows($upd) === 1;
                if ($upd) {
                    $db->free($upd);
                }
                $db->free($res);
                if (!$consumed) {
                    return false;
                }

                StrongAuth_Audit::log(
                    $db,
                    $userId,
                    null,
                    StrongAuth_Audit::EVENT_BACKUPCODE_USE,
                    'backupcode',
                    'rowid='.(int) $row->rowid
                );
                return true;
            }
        }
        $db->free($res);
        return false;
    }

    /**
     * Returns count of unused codes for a user.
     */
    public function countUnused(int $userId): int
    {
        global $conf, $db;
        $sql = "SELECT COUNT(*) AS c FROM ".MAIN_DB_PREFIX."strongauth_backupcode"
             . " WHERE fk_user = ".(int) $userId
             . " AND used = 0"
             . " AND entity = ".(int) $conf->entity;
        $res = $db->query($sql);
        if (!$res) {
            return 0;
        }
        $row = $db->fetch_object($res);
        $db->free($res);
        return (int) ($row->c ?? 0);
    }
}
