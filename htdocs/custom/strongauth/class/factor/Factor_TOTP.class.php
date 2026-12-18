<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * RFC 6238 TOTP implementation.
 *
 * Specifications (hard-coded — admin cannot weaken these):
 *   - 6 digits
 *   - 30-second period
 *   - SHA-256 (NIST-recommended; SHA-1 fallback for legacy imported secrets only)
 *   - ±1 step tolerance window (handles clock drift up to ±30s)
 *
 * The TOTP secret is stored AES-256-GCM encrypted under the module's master key.
 * Decryption happens here at verify() time; plaintext never persists.
 *
 * Authenticator App compatibility:
 *   - Google Authenticator, Microsoft Authenticator, Authy, 1Password, Bitwarden, KeePassXC
 *   - The otpauth:// provisioning URI is RFC 6238 standard; any compliant app reads it
 */

class Factor_TOTP implements FactorInterface
{
    const DIGITS     = 6;
    const PERIOD     = 30;
    const ALGORITHM  = 'SHA256';
    const WINDOW     = 1;     // ±1 step = ±30s tolerance

    /**
     * True after verify() refused a valid code because a code that may be the
     * same one was already accepted a moment ago, or because that acceptance
     * could not be recorded. Never a wrong code: the caller does not count it
     * as a failed attempt.
     *
     * @var boolean
     */
    public $lastRefusalWasReplay = false;

    public function id(): string
    {
        return 'totp';
    }

    public function label(): string
    {
        return 'Authenticator app (TOTP)';
    }

    public function isAvailable(array $authPath): bool
    {
        return in_array('totp', $authPath['available_factors'], true);
    }

    /**
     * Generate a fresh base32 secret for enrollment.
     * RobThree 2.x takes BITS (not characters): 160 bits = 32 base32 chars,
     * the RFC 4226-recommended entropy.
     */
    public function generateSecret(): string
    {
        return $this->tfa()->createSecret(160);
    }

    /**
     * Build the otpauth:// provisioning URI for QR-code scanning.
     *
     * Format example:
     *   otpauth://totp/HaoSG:zhang.san%40haosg.com?secret=ABCD...&issuer=HaoSG&algorithm=SHA256&digits=6&period=30
     *
     * Assembled here because RobThree 2.x no longer exposes a URL builder.
     */
    public function getProvisioningUri(string $secret, string $username): string
    {
        $issuer = $this->issuerName();
        $label  = rawurlencode($issuer.':'.$username);
        $query  = http_build_query(array(
            'secret'     => $secret,
            'issuer'     => $issuer,
            'algorithm'  => self::ALGORITHM,
            'digits'     => self::DIGITS,
            'period'     => self::PERIOD,
        ), '', '&', PHP_QUERY_RFC3986);
        return 'otpauth://totp/'.$label.'?'.$query;
    }

    /**
     * Generate a QR-code image as a base64-encoded PNG data URI, fully
     * offline: Dolibarr ships TCPDF whose 2D-barcode renderer includes a
     * QR encoder (requires ext-gd for PNG output).
     */
    public function getQrCodeDataUri(string $provisioningUri): string
    {
        $tcpdfBarcodes = DOL_DOCUMENT_ROOT.'/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
        if (!is_file($tcpdfBarcodes)) {
            throw new RuntimeException('TCPDF barcode library not found — cannot render TOTP QR code');
        }
        require_once $tcpdfBarcodes;
        $barcode = new TCPDF2DBarcode($provisioningUri, 'QRCODE,M');
        return 'data:image/png;base64,'.base64_encode($barcode->getBarcodePngData(4, 4));
    }

    /**
     * Verify a code against a not-yet-persisted secret — used during the
     * first-time enrollment wizard to confirm the user can actually reproduce
     * a code from the QR before we write the secret to DB.
     */
    public function verifyEnrollmentCode(string $secret, string $code): bool
    {
        return (bool) $this->tfa()->verifyCode($secret, $code, self::WINDOW);
    }

    /**
     * Verify a 6-digit TOTP code against the user's enrolled secret.
     *
     * Behavior:
     *   - Pulls the user's row from llx_strongauth_totp
     *   - Decrypts the secret with AES-GCM
     *   - Tries verifyCode() with the configured algorithm (SHA256)
     *   - If that fails AND the row has algorithm='SHA1' (legacy import), retries with SHA1
     *   - On success, claims the code on the row (last_used_at): a code that was
     *     already accepted a moment ago is refused (RFC 6238 §5.2), and
     *     lastRefusalWasReplay is left true
     *
     * @param	int		$userId		User logging in
     * @param	string	$code		Code as typed
     * @param	array	$context	Unused
     * @return	bool True if accepted, false otherwise
     */
    public function verify(int $userId, string $code, array $context = array()): bool
    {
        $this->lastRefusalWasReplay = false;
        $code = preg_replace('/\s+/', '', $code ?? '');
        if ($code === '' || !ctype_digit($code) || strlen($code) !== self::DIGITS) {
            return false;
        }

        $row = $this->fetchSecretRow($userId);
        if ($row === null) {
            return false;   // user has no enrolled TOTP — caller should not have invoked us
        }

        $secret = StrongAuth_Crypto::decrypt($row['secret_enc']);
        if ($secret === null) {
            // Master key rotated, ciphertext corrupted, or row tampered with.
            dol_syslog('Factor_TOTP::verify: failed to decrypt secret for user '.$userId, LOG_ERR);
            return false;
        }

        $algo = strtoupper($row['algorithm'] ?? self::ALGORITHM);
        if (!in_array($algo, ['SHA1', 'SHA256', 'SHA512'], true)) {
            $algo = self::ALGORITHM;
        }

        $tfa = $this->makeTfa($algo);
        $accepted = (bool) $tfa->verifyCode($secret, $code, self::WINDOW);

        // Legacy SHA-1 fallback: only consult if the primary algorithm didn't match.
        if (!$accepted && $algo !== 'SHA1' && $row['algorithm'] === 'SHA1') {
            $tfaSha1 = $this->makeTfa('SHA1');
            $accepted = (bool) $tfaSha1->verifyCode($secret, $code, self::WINDOW);
        }

        if ($accepted) {
            // RFC 6238 §5.2: a code accepted once is refused while it may still
            // be the one on the authenticator's screen. Of two requests
            // presenting the same code together, only one is accepted either.
            $accepted = $this->claimCodeUse($row);
            if (!$accepted) {
                dol_syslog('Factor_TOTP::verify: code refused as already used for user '.$userId, LOG_WARNING);
            }
        }
        return $accepted;
    }

    /**
     * First instant since which an accepted code may be the one presented at
     * $now, i.e. the moment from which a new acceptance counts as a replay.
     *
     * With the ±WINDOW tolerance, a code is not only accepted during its own
     * slice: it is accepted from WINDOW slices before to WINDOW slices after
     * it. The same code can therefore be presented by two sign-ins whose
     * slices are up to 2*WINDOW apart, so the earlier acceptance counts as a
     * replay as long as it is less than 2*WINDOW slices before the current
     * one. A user signing in again must consequently wait for a code that
     * cannot be the previous one: until (2*WINDOW+1) periods after the slice
     * of the previous sign-in started, i.e. 60 to 90 seconds with the defaults.
     *
     * @param	int|null	$now	Unix timestamp, null for now (tests pass a fixed value)
     * @return	int
     */
    public static function codeWindowStart(?int $now = null): int
    {
        $now = $now ?? time();
        return ((int) floor($now / self::PERIOD) * self::PERIOD) - 2 * self::WINDOW * self::PERIOD;
    }

    // -----------------------------------------------------------------------
    // Enrollment & management
    // -----------------------------------------------------------------------

    /**
     * Enroll a freshly generated secret for a user (re-enrollment replaces the
     * previous secret and re-enables the factor).
     *
     * The row is addressed by the (fk_user, entity) key whatever its enabled flag:
     * a user who disabled TOTP keeps a disabled row, and an INSERT would hit the
     * unique key and silently save nothing. Both statements are checked.
     *
     * @param	int		$userId		Target user id
     * @param	string	$secret		Plaintext base32 secret from generateSecret()
     * @return	array				Secret and a preview of the stored ciphertext
     * @throws	RuntimeException		When encryption or a database statement fails (nothing is changed)
     */
    public function enroll(int $userId, string $secret): array
    {
        global $conf, $user;       // actor (admin or self); entity context
        $db = $this->db();

        $cipher = StrongAuth_Crypto::encrypt($secret);
        if (!is_string($cipher) || $cipher === '') {
            throw new RuntimeException('totp: encryption of the secret failed');
        }
        $now    = StrongAuth_Time::sqlNow();

        $db->begin();
        try {
            $sqlLookup = "SELECT rowid FROM ".MAIN_DB_PREFIX."strongauth_totp"
                 . " WHERE fk_user = ".(int) $userId
                 . " AND entity = ".(int) $conf->entity
                 . " LIMIT 1";
            $resLookup = $db->query($sqlLookup);
            if (!$resLookup) {
                throw new RuntimeException('totp: lookup failed: '.$db->lasterror);
            }
            $existing = $db->fetch_array($resLookup);
            $db->free($resLookup);

            if ($existing) {
                $sql = "UPDATE ".MAIN_DB_PREFIX."strongauth_totp SET"
                     . " secret_enc = '".$db->escape($cipher)."',"
                     . " algorithm = '".self::ALGORITHM."',"
                     . " digits = ".self::DIGITS.","
                     . " period = ".self::PERIOD.","
                     . " enabled = 1,"
                     . " enrolled_at = '".$now."',"
                     . " last_used_at = NULL"
                     . " WHERE rowid = ".(int) $existing['rowid'];
            } else {
                $sql = "INSERT INTO ".MAIN_DB_PREFIX."strongauth_totp"
                     . " (fk_user, secret_enc, issuer, enrolled_at, algorithm, digits, period, enabled, entity)"
                     . " VALUES ("
                     .(int) $userId.","
                     ."'".$db->escape($cipher)."',"
                     ."'".$db->escape($this->issuerName())."',"
                     ."'".$now."',"
                     ."'".self::ALGORITHM."',"
                     .self::DIGITS.","
                     .self::PERIOD.","
                     ."1,"
                     .(int) $conf->entity
                     .")";
            }
            if (!$db->query($sql)) {
                throw new RuntimeException('totp: save failed: '.$db->lasterror);
            }

            StrongAuth_Audit::log(
                $db,
                $userId,
                null,
                StrongAuth_Audit::EVENT_FACTOR_ENROLL,
                'totp',
                'actor='.($user->id ?? 'system')
            );

            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }

        return array('secret' => $secret, 'cipher_preview' => substr($cipher, 0, 12).'...');
    }

    /**
     * Disable TOTP for the user (admin or self reset).
     */
    public function disable(int $userId, ?int $actorUserId = null): bool
    {
        global $conf;
        $sql = "UPDATE ".MAIN_DB_PREFIX."strongauth_totp SET enabled = 0"
             . " WHERE fk_user = ".(int) $userId
             . " AND entity = ".(int) $conf->entity;
        $ok = (bool) $this->db()->query($sql);

        StrongAuth_Audit::log(
            $this->db(),
            $userId,
            null,
            StrongAuth_Audit::EVENT_FACTOR_RESET,
            'totp',
            'actor='.($actorUserId ?? 'self')
        );
        return $ok;
    }

    // -----------------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------------

    /**
     * Enabled TOTP row of a user in the current entity, or null.
     *
     * @param	int			$userId		User id
     * @return	array|null				rowid, secret_enc, algorithm, enabled, last_used_at (null when never used)
     */
    private function fetchSecretRow(int $userId): ?array
    {
        global $conf;
        $sql = "SELECT rowid, secret_enc, algorithm, enabled, last_used_at FROM ".MAIN_DB_PREFIX."strongauth_totp"
             . " WHERE fk_user = ".(int) $userId
             . " AND entity = ".(int) $conf->entity
             . " AND enabled = 1"
             . " LIMIT 1";
        $res = $this->db()->query($sql);
        if (!$res) {
            return null;
        }
        $row = $this->db()->fetch_array($res);
        $this->db()->free($res);
        return ($row && (int) $row['enabled'] === 1) ? $row : null;
    }

    /**
     * Record the acceptance of a code on its TOTP row and tell whether this
     * request is the one that claimed it.
     *
     * The previous acceptance is compared as an instant (through
     * StrongAuth_Time), never as a string: the column holds UTC since 1.0.5 and
     * the server wall clock before. The claim then updates the row only while
     * last_used_at still is the value this request read, so of two requests
     * presenting the same code together only one is accepted.
     *
     * @param	array	$row	The TOTP row as read by verify()
     * @return	boolean		False when a code that may be the same was accepted since codeWindowStart(), or when this acceptance could not be recorded
     */
    private function claimCodeUse(array $row): bool
    {
        $db = $this->db();
        $now = time();
        $this->lastRefusalWasReplay = false;
        // null and '' both mean "never used": an empty string would otherwise
        // build a condition that matches no row.
        $previous = (string) ($row['last_used_at'] ?? '');
        if ($previous === '' || strncmp($previous, '0000-00-00', 10) === 0) {
            $previous = null;
        }
        if ($previous !== null) {
            $lastTs = StrongAuth_Time::eventTs($previous);
            if ($lastTs !== false && $lastTs >= self::codeWindowStart($now)) {
                $this->lastRefusalWasReplay = true;
                return false;
            }
        }
        $sql = "UPDATE ".MAIN_DB_PREFIX."strongauth_totp"
             . " SET last_used_at = '".StrongAuth_Time::sqlNow($now)."'"
             . " WHERE rowid = ".(int) $row['rowid']
             . ($previous === null
                 ? " AND last_used_at IS NULL"
                 : " AND last_used_at = '".$db->escape($previous)."'");
        $res = $db->query($sql);
        if (!$res) {
            // The code verified, but an acceptance that cannot be recorded is one
            // a replay could not be told from: refused, like a replay.
            dol_syslog('Factor_TOTP::claimCodeUse: cannot record code use: '.$db->lasterror, LOG_ERR);
            $this->lastRefusalWasReplay = true;
            return false;
        }
        // 0 rows: the column no longer holds the value this request read — the
        // same code was accepted by another request in the meantime.
        $claimed = (int) $db->affected_rows($res) === 1;
        $db->free($res);
        if (!$claimed) {
            $this->lastRefusalWasReplay = true;
        }
        return $claimed;
    }

    private function issuerName(): string
    {
        global $conf;
        $name = $conf->global->STRONGAUTH_ISSUER_NAME ?? '';
        return $name !== '' ? $name : 'Dolibarr';
    }

    private static ?\RobThree\Auth\TwoFactorAuth $tfaInstance = null;
    private function tfa(): \RobThree\Auth\TwoFactorAuth
    {
        if (self::$tfaInstance === null) {
            self::$tfaInstance = $this->makeTfa(self::ALGORITHM);
        }
        return self::$tfaInstance;
    }

    /**
     * RobThree 2.x requires the algorithm as its Algorithm enum, not a string.
     */
    private function makeTfa(string $algo): \RobThree\Auth\TwoFactorAuth
    {
        $enum = \RobThree\Auth\Algorithm::tryFrom(strtolower($algo)) ?? \RobThree\Auth\Algorithm::Sha256;
        return new \RobThree\Auth\TwoFactorAuth(
            $this->issuerName(),
            self::DIGITS,
            self::PERIOD,
            $enum
        );
    }

    private function db(): DoliDB
    {
        // The factor is instantiated with no DB — read from globals on demand.
        global $db;
        return $db;
    }
}
