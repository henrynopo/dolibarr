<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * StrongAuth_Time — the DATETIME columns this module writes and reads.
 *
 * Every DATETIME of the module is stored as a UTC string, written by sqlNow().
 *
 * Two things must never be used for these columns:
 *   - $db->idate(): it renders in the PHP server timezone (Dolibarr's
 *     convention for its own tables), so idate(gmdate(..)) is merely date(..)
 *     — and it logs a warning on every call that gets a string.
 *   - a bare strtotime(): it parses in the server timezone as well.
 * Either one ties the meaning of a row to the PHP configuration, which is
 * not even stable over time (MAIN_SERVER_TZ, daylight saving). The lifetime
 * of a one-time sign-in state or of a lockout must not depend on it.
 *
 * Versions before 1.0.5 wrote the server wall clock (through $db->idate()).
 * Rows written that way are still read correctly, without converting the
 * tables: see the cutover record below.
 */
final class StrongAuth_Time
{
    /**
     * llx_const (entity 0), written once: "<unix timestamp>:<offset seconds>".
     * The timestamp is the instant from which this module writes UTC; the
     * offset is that of the PHP server timezone at that moment (0 = the rows
     * written before already were UTC).
     */
    const CUTOVER_CONST = 'STRONGAUTH_TIME_CUTOVER';

    /** @var array{ts:int, offset:int}|null	null = not loaded in this request */
    private static $cutover;

    /**
     * Stored DATETIME (Y-m-d H:i:s) to Unix timestamp — for a column holding a
     * limit (locked_until, expires_at) and for the current format. For a column
     * recording when something happened, use eventTs().
     *
     * @param	string	$value		Column value as returned by the database
     * @return	int|false			Timestamp, false when empty / zero-date / unparseable
     */
    public static function sqlToTs(string $value)
    {
        return self::resolve($value, false);
    }

    /**
     * Stored DATETIME to Unix timestamp, for a column that records when
     * something happened (event_time, last_used_at, ...): a value reading in
     * the future cannot be one of those.
     *
     * @param	string	$value		Column value as returned by the database
     * @return	int|false			Timestamp, false when empty / zero-date / unparseable
     */
    public static function eventTs(string $value)
    {
        return self::resolve($value, true);
    }

    /**
     * True when the stored instant is in the past. Unknown dates count as past
     * ("expired"), so a corrupt column can never keep a token alive.
     *
     * @param	string	$value	Stored DATETIME column value
     * @return	boolean
     */
    public static function isPast(string $value): bool
    {
        $ts = self::sqlToTs($value);
        return $ts === false || $ts < time();
    }

    /**
     * True when the stored instant is still in the future (e.g. locked_until).
     *
     * @param	string	$value	Stored DATETIME column value
     * @return	boolean
     */
    public static function isFuture(string $value): bool
    {
        $ts = self::sqlToTs($value);
        return $ts !== false && $ts > time();
    }

    /**
     * Current instant (or $ts) as the module's storage format: the ONLY way to
     * build a DATETIME value for a module table.
     *
     * @param	int|null	$ts	Unix timestamp, null for now
     * @return	string				UTC DATETIME string
     */
    public static function sqlNow(?int $ts = null): string
    {
        // Marks the cutover before the first row in the new format is written.
        self::cutover();
        return gmdate('Y-m-d H:i:s', $ts === null ? time() : $ts);
    }

    /**
     * @param	string	$value		Stored DATETIME column value
     * @param	boolean	$event		True for a "when it happened" column
     * @return	int|false				Timestamp, false when empty / zero-date / unparseable
     */
    private static function resolve(string $value, bool $event)
    {
        $value = trim($value);
        if ($value === '' || strncmp($value, '0000-00-00', 10) === 0) {
            return false;
        }
        $utc = strtotime($value.' UTC');
        $cutover = self::cutover();
        if ($utc === false || $cutover['offset'] === 0) {
            return $utc;
        }
        // The same string read as the server wall clock, i.e. the format of the
        // rows written before the cutover.
        $before = $utc - $cutover['offset'];
        // A string that reads before the cutover as UTC was necessarily written
        // in the old format: nothing written since reads that early. The strings
        // that read after it are taken as the new format, except an "event"
        // reading in the future — nothing is written ahead of time.
        $old = $utc <= $cutover['ts'] || ($event && $utc > time());
        return $old ? $before : $utc;
    }

    /**
     * The cutover record: loaded from llx_const, or written on the first use.
     *
     * @return	array{ts:int, offset:int}
     */
    private static function cutover(): array
    {
        if (self::$cutover === null) {
            global $conf;
            $raw = (is_object($conf) && isset($conf->global->{self::CUTOVER_CONST}))
                ? (string) $conf->global->{self::CUTOVER_CONST} : '';
            $parts = explode(':', $raw);
            if (count($parts) === 2 && ctype_digit($parts[0]) && preg_match('/^-?\d{1,6}$/', $parts[1])) {
                self::$cutover = array('ts' => (int) $parts[0], 'offset' => (int) $parts[1]);
            } else {
                self::$cutover = self::recordCutover();
            }
        }
        return self::$cutover;
    }

    /**
     * Write the cutover record once (entity 0). When it cannot be written the
     * value only holds for this request and the next request tries again: the
     * rows written in the meantime are short-lived (one-time states, lockouts)
     * and merely read with the other format's offset until they are gone.
     *
     * @return	array{ts:int, offset:int}
     */
    private static function recordCutover(): array
    {
        global $db;
        $record = array('ts' => time(), 'offset' => (int) date('Z'));
        if (is_object($db) && function_exists('dol_include_once')) {
            dol_include_once('/core/lib/admin.lib.php');
            if (function_exists('dolibarr_set_const')) {
                dolibarr_set_const($db, self::CUTOVER_CONST, $record['ts'].':'.$record['offset'], 'chaine', 0,
                    'StrongAuth: instant since which the module stores UTC dates', 0);
            }
        }
        return $record;
    }
}
