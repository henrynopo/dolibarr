<?php
/* Copyright (C) 2026 HaoSG Group
 *
 * StrongAuth_BrowserBinding — tie an SSO sign-in to the browser that started it.
 *
 * Without this, an attacker could sign in at the IdP in his own browser, keep
 * the callback URL the IdP redirects to (state + code) and lure a victim into
 * opening it: the victim's browser would then be signed into the ATTACKER's
 * Dolibarr account without noticing ("login CSRF" — authorization response
 * injection).
 *
 * Mechanism (no schema change): when a flow starts, the SHA-256 of its state
 * is added to a short-lived HttpOnly cookie of the starting browser. The
 * callback only accepts a state whose hash is in that cookie. The cookie is
 * SameSite=Lax, so the IdP's top-level redirect back carries it, and it keeps
 * the last few states so parallel sign-in tabs keep working.
 */
final class StrongAuth_BrowserBinding
{
	/** Cookie name. */
	const COOKIE = 'strongauth_sso_bind';

	/** Seconds — the lifetime of a challenge row (consumeChallenge TTL). */
	const TTL = 600;

	/** Flows remembered at once (one sign-in tab each). */
	const MAX = 5;

	/**
	 * Bind a freshly issued state to the browser making the current request.
	 * Must be called before any output, right before redirecting to the IdP.
	 *
	 * @param	string	$state	The state sent to the IdP
	 * @return	void
	 */
	public static function remember(string $state): void
	{
		if ($state === '') {
			return;
		}
		$hashes = self::read();
		$hashes[] = hash('sha256', $state);
		$hashes = array_slice(array_values(array_unique($hashes)), -self::MAX);

		$value = implode('.', $hashes);
		setcookie(self::COOKIE, $value, array(
			'expires'  => time() + self::TTL,
			'path'     => '/',
			'secure'   => self::isHttps(),
			'httponly' => true,
			'samesite' => 'Lax',
		));
		// setcookie() does not feed $_COOKIE: keep this request's view coherent.
		$_COOKIE[self::COOKIE] = $value;
	}

	/**
	 * True when $state was issued to the browser making the current request.
	 *
	 * @param	string	$state	State returned by the IdP
	 * @return	boolean
	 */
	public static function matches(string $state): bool
	{
		if ($state === '') {
			return false;
		}
		return in_array(hash('sha256', $state), self::read(), true);
	}

	/**
	 * Cookie options shared by the module's cookies (same attributes as the
	 * Dolibarr session cookie: core uses isHTTPS() for its Secure flag too).
	 *
	 * @param	int	$expires	Unix timestamp, 0 for a session cookie
	 * @return	array
	 */
	public static function cookieOptions(int $expires): array
	{
		return array(
			'expires'  => $expires,
			'path'     => '/',
			'secure'   => self::isHttps(),
			'httponly' => true,
			'samesite' => 'Lax',
		);
	}

	/** @return boolean  True when the current request is HTTPS (proxy-aware). */
	private static function isHttps(): bool
	{
		return function_exists('isHTTPS') ? (bool) isHTTPS() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
	}

	/** @return string[]  State hashes carried by the request cookie (newest last, at most MAX). */
	private static function read(): array
	{
		$raw = $_COOKIE[self::COOKIE] ?? '';
		if (!is_string($raw) || $raw === '') {
			return array();
		}
		$hashes = array();
		foreach (explode('.', substr($raw, 0, 4096)) as $hash) {
			if (preg_match('/^[a-f0-9]{64}$/', $hash)) {
				$hashes[] = $hash;
			}
		}
		return array_slice($hashes, -self::MAX);
	}
}
