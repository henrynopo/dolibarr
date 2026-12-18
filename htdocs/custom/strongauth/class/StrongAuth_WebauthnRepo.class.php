<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * PublicKeyCredentialSourceRepository backed by llx_strongauth_webauthn.
 *
 * webauthn-framework 4.x drives the ceremony validators through this
 * interface: lookups during authentication, exclusion list during
 * registration, and persistence right after a successful attestation.
 * The full PublicKeyCredentialSource is stored as JSON (source_json) so the
 * round-trip is lossless; legacy per-field columns are kept for forensics.
 */

use Webauthn\PublicKeyCredentialSource;
use Webauthn\PublicKeyCredentialSourceRepository;
use Webauthn\PublicKeyCredentialUserEntity;

class StrongAuth_WebauthnRepo implements PublicKeyCredentialSourceRepository
{
    private function db(): DoliDB
    {
        global $db;
        return $db;
    }

    public function findOneByCredentialId(string $publicKeyCredentialId): ?PublicKeyCredentialSource
    {
        $db = $this->db();
        $sql = "SELECT source_json FROM ".MAIN_DB_PREFIX."strongauth_webauthn"
             . " WHERE ".$this->credentialIdMatch($publicKeyCredentialId)
             . " ORDER BY rowid ASC LIMIT 1";
        $res = $db->query($sql);
        if ($res && $db->num_rows($res) > 0) {
            $row = $db->fetch_object($res);
            $db->free($res);
            try {
                return PublicKeyCredentialSource::createFromArray(json_decode($row->source_json, true));
            } catch (Throwable $e) {
                dol_syslog('StrongAuth_WebauthnRepo: bad source_json for credential: '.$e->getMessage(), LOG_ERR);
                return null;
            }
        }
        return null;
    }

    /**
     * SQL condition matching one credential id.
     *
     * The framework hands the id over as RAW BYTES while the column keeps it
     * base64url-encoded (see saveCredentialSource). Both spellings are accepted:
     * the encoded one is what rows are stored with, the raw one only covers a
     * legacy row whose bytes were all printable. Without this the lookups made by
     * the ceremony validators (assertion, registration duplicate check) never match.
     *
     * @param	string	$credentialId	Raw credential id as given by the framework
     * @return	string					SQL fragment, all values escaped
     */
    private function credentialIdMatch(string $credentialId): string
    {
        $db = $this->db();
        $parts = array("'".$db->escape(Factor_WebAuthn::b64urlEncode($credentialId))."'");
        if (preg_match('/^[\x20-\x7e]+$/', $credentialId)) {
            // Only printable ids may travel as they are: raw binary must never be
            // put into a text comparison (collations handle it unpredictably).
            $parts[] = "'".$db->escape($credentialId)."'";
        }
        return "credential_id IN (".implode(', ', $parts).")";
    }

    /**
     * Column spelling of a credential id for the module's own UPDATE statements.
     *
     * @param	string	$credentialId	Raw credential id as given by the framework
     * @return	string					base64url string held by llx_strongauth_webauthn.credential_id
     */
    public static function storedCredentialId(string $credentialId): string
    {
        return preg_match('/^[\x20-\x7e]+$/', $credentialId)
            ? $credentialId
            : Factor_WebAuthn::b64urlEncode($credentialId);
    }

    public function findAllForUserEntity(PublicKeyCredentialUserEntity $userEntity): array
    {
        $sql = "SELECT source_json FROM ".MAIN_DB_PREFIX."strongauth_webauthn"
             . " WHERE fk_user = ".(int) $userEntity->getId()
             . " AND entity = ".(int) $this->entity();
        $res = $this->db()->query($sql);
        $out = array();
        if ($res) {
            while ($obj = $this->db()->fetch_object($res)) {
                try {
                    $out[] = PublicKeyCredentialSource::createFromArray(json_decode($obj->source_json, true));
                } catch (Throwable $e) {
                    dol_syslog('StrongAuth_WebauthnRepo: skipping bad source_json: '.$e->getMessage(), LOG_WARNING);
                }
            }
            $this->db()->free($res);
        }
        return $out;
    }

    /**
     * Store a credential source. Throws RuntimeException when a statement fails,
     * so a credential is never reported as enrolled unless its row is there.
     *
     * @throws	RuntimeException	On database error
     */
    public function saveCredentialSource(PublicKeyCredentialSource $publicKeyCredentialSource): void
    {
        global $conf;
        $db = $this->db();
        $rawId   = $publicKeyCredentialSource->getPublicKeyCredentialId();
        $credId  = self::storedCredentialId($rawId);
        $fkUser  = (int) $publicKeyCredentialSource->getUserHandle();        // we store userId as handle
        $json    = json_encode($publicKeyCredentialSource);
        $now     = StrongAuth_Time::sqlNow();

        $existing = $db->query("SELECT rowid, fk_user, entity FROM ".MAIN_DB_PREFIX."strongauth_webauthn"
            . " WHERE ".$this->credentialIdMatch($rawId)." ORDER BY rowid ASC LIMIT 1");
        if (!$existing) {
            throw new RuntimeException('webauthn: lookup failed: '.$db->lasterror);
        }
        $row = $db->num_rows($existing) > 0 ? $db->fetch_object($existing) : null;
        $db->free($existing);
        if ($row !== null) {
            // The unique key on credential_id compares case-insensitively. A hit
            // is therefore only ever adopted when it is this same user's row in
            // this same entity; anything else is a clash and is refused rather
            // than reassigned to whoever is registering.
            if ((int) $row->fk_user !== $fkUser || (int) $row->entity !== (int) $this->entity()) {
                throw new RuntimeException('webauthn: credential id already registered to another account');
            }
            $ok = $db->query("UPDATE ".MAIN_DB_PREFIX."strongauth_webauthn SET"
                . " source_json = '".$db->escape($json)."',"
                . " sign_count = ".(int) $publicKeyCredentialSource->getCounter().","
                . " last_used_at = '".$now."'"
                . " WHERE rowid = ".(int) $row->rowid);
            if (!$ok) {
                throw new RuntimeException('webauthn: update failed: '.$db->lasterror);
            }
            return;
        }
        $ok = $db->query("INSERT INTO ".MAIN_DB_PREFIX."strongauth_webauthn"
            . " (fk_user, credential_id, source_json, sign_count, name, user_agent, created_at, entity)"
            . " VALUES ("
            . $fkUser.","
            . "'".$db->escape($credId)."',"
            . "'".$db->escape($json)."',"
            . (int) $publicKeyCredentialSource->getCounter().","
            . "'".$db->escape('Passkey '.gmdate('Y-m-d'))."',"
            . "'".$db->escape(substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255))."',"
            . "'".$now."',"
            . (int) $this->entity().")");
        if (!$ok) {
            throw new RuntimeException('webauthn: insert failed: '.$db->lasterror);
        }
    }

    /** Raw rows for the module's own queries (badge, page lists). */
    public function rowsForUser(int $userId): array
    {
        $sql = "SELECT rowid, credential_id, name, created_at, last_used_at FROM ".MAIN_DB_PREFIX."strongauth_webauthn"
             . " WHERE fk_user = ".(int) $userId
             . " AND entity = ".(int) $this->entity();
        $res = $this->db()->query($sql);
        $out = array();
        if ($res) {
            while ($obj = $this->db()->fetch_object($res)) { $out[] = $obj; }
            $this->db()->free($res);
        }
        return $out;
    }

    /** Delete one credential (owner or strongauth->reset; caller enforces). */
    public function deleteCredential(int $userId, int $rowid): bool
    {
        global $conf;
        $sql = "DELETE FROM ".MAIN_DB_PREFIX."strongauth_webauthn"
             . " WHERE rowid = ".(int) $rowid
             . " AND fk_user = ".(int) $userId
             . " AND entity = ".(int) $this->entity();
        $ok = (bool) $this->db()->query($sql);
        if ($ok) {
            StrongAuth_Audit::log($this->db(), $userId, null,
                StrongAuth_Audit::EVENT_FACTOR_RESET, 'webauthn',
                'credential rowid='.$rowid.' deleted');
        }
        return $ok;
    }

    private function entity(): int
    {
        global $conf;
        return (int) $conf->entity;
    }
}
