# StrongAuth

**Strong authentication for Dolibarr 22.0+ — SSO + TOTP 2FA + optional Passkey**

A self-contained replacement for legacy `totp2fa` (which is simply disabled before enabling StrongAuth). StrongAuth is **completely independent** of the totp2fa module — it does not load any totp2fa PHP code, does not register totp2fa hooks, and does not read any totp2fa table. There is no data-migration path by design: users enroll their authenticator fresh through the forced first-login wizard.

| Layer | Component |
|---|---|
| Primary login | Local password, Entra ID (M365), Google Workspace, self-hosted OIDC (Apple sign-in removed by policy) |
| Second factor (default) | **TOTP** — RFC 6238, AES-256-GCM encrypted, any standard Authenticator App |
| Second factor (optional) | **Passkey (WebAuthn/FIDO2)** — internal employees only; platform-agnostic: Windows Hello, iCloud Keychain (Touch ID/Face ID), Google Password Manager |
| Recovery | Backup codes (10 one-time codes, bcrypt-hashed) |

## Key design decisions

- **TOTP-only**: No email OTP, no SMS OTP, no voice OTP — these are vulnerable to phishing / SIM swap / mailbox takeover
- **Passkey restricted to internal users**: enforced in three layers (enrollment UI, JSON endpoint, login verification) — external users can neither register nor authenticate with a Passkey
- **Internal users are IdP-only**: any password-based login for an internal-domain user is rejected regardless of password validity; only the IdP-asserted SSO cookie path is accepted
- **TOTP as universal fallback**: Anyone with a TOTP registered can use it, including as Passkey's recovery path
- **Independent of totp2fa**: StrongAuth runs without totp2fa being installed, enabled, or present. Disable totp2fa before enabling StrongAuth; users re-enroll through the forced wizard.

## Permissions

| Right (id) | Grants |
|---|---|
| `strongauth->reset` (5700151) | Manage/re-enroll 2FA for any user, configure IdP providers, rotate the AES key, open setup page |
| `strongauth->audit` (5700152) | View the authentication audit log |
| (no right needed) | Self-service: enroll own TOTP, regenerate own backup codes, register own Passkey, manage own IdP bindings |

Dolibarr `admin` implicitly reaches the setup page; the key-rotation action
additionally requires `strongauth->reset`.

## Configuration reference

| Constant | Default | Effect |
|---|---|---|
| `STRONGAUTH_ISSUER_NAME` | company name | Issuer label in TOTP QR codes and WebAuthn RP name |
| `STRONGAUTH_INTERNAL_DOMAINS` | (empty) | Comma list of domains whose users are IdP-only (password login refused) and Passkey-eligible |
| `STRONGAUTH_REQUIRE_2FA_LOCAL` | 1 | External users without TOTP are forced into enrollment on next login. Off: 2FA optional (already-enrolled users are still verified) |
| `STRONGAUTH_REQUIRE_2FA_IDP` | 0 | Step-up: SSO users who have TOTP/Passkey enrolled must also present it (on top of IdP MFA) |
| `STRONGAUTH_LOCKOUT_MAX_FAILED` | 5 | Failed 2FA attempts before lockout (global per user, cross-entity) |
| `STRONGAUTH_LOCKOUT_DURATION` | 900 | Lockout duration in seconds |
| `STRONGAUTH_BACKUPCODE_COUNT` | 10 | Backup codes per enrollment (1–50) |
| `STRONGAUTH_DEVICE_TRUST_LOCAL` | 0 | Allow the "trust this device 30 days" checkbox (local-password path only; never for SSO) |
| `STRONGAUTH_ALLOW_WEBAUTHN` | 0 | Master switch for Passkey (internal users only) |
| `STRONGAUTH_WEBAUTHN_RPID` | (auto) | WebAuthn relying-party ID override (behind host-rewriting proxies) |
| `STRONGAUTH_ADMIN_BREAKGLASS` | 1 | Dolibarr admins may sign in with the local password even when their domain is IdP-only. Defaults to ON in every entity, including entities with no row for it |

TOTP parameters (6 digits / 30 s / SHA-256 / ±1 step) are hard-coded and not
admin-configurable by design.

## Time handling (UTC)

Every DATETIME the module writes is true UTC (`StrongAuth_Time::sqlNow()`),
whatever the server timezone. Rows written by 1.0.4 and earlier hold *server
local time*; they are not migrated. The first request after the update records
`STRONGAUTH_TIME_CUTOVER` (`"<unix timestamp>:<server UTC offset in seconds>"`,
entity 0) and the readers use it to interpret the pre-switch rows correctly
(deadline columns through `sqlToTs()`, event columns through `eventTs()`). On
a UTC host nothing changes; on a non-UTC host a timestamp shown right at the
switch-over can be off by the UTC offset. Keep this constant while pre-switch
rows exist.

## Security notes

- **The REST API (`/api/index.php`) does not go through 2FA.** API keys are a
  separate credential: use per-user keys and IP restrictions.
- The second factor covers interactive logins (local password and SSO). Every
  entity that has users must have the module enabled (see above).
- `strongauth->reset` is an administrator-equivalent right: it can reset the
  2FA of any user, including entity-0 super-admins, and rotate the shared
  master key. Grant it like `admin`.
- Passkey is off by default (`STRONGAUTH_ALLOW_WEBAUTHN=0`) and needs a real
  device to be validated. Set `STRONGAUTH_WEBAUTHN_RPID` explicitly when the
  site is behind a host-rewriting proxy.
- OIDC issuer and discovery URLs must be `https`.
- A TOTP code that was just used is refused for the next 60–90 s ("code
  already used", not counted as a failed attempt).
- State-changing pages accept POST only, with the session token.

## Updating a live site

Upload in this order so that no request runs against a half-updated tree:
`class/StrongAuth_Time.class.php` and `class/StrongAuth_BrowserBinding.class.php`
(new files) first, then the other class files, then `lib/strongauth.lib.php`
last (it loads the classes). SSO flows in progress at that moment must be
restarted from the login page.

## Choosing IdP providers (email-trust comparison)

Account identity is linked **by email**, so the effective security of an account
is that of the *weakest* enabled IdP. Corporate suitability:

| Provider | Email authority | Notes |
|---|---|---|
| Entra ID (M365) | Highest — tenant directory, admin-assigned | MUST use the dedicated tenant ID; `common`/`consumers` admit personal Microsoft accounts (setup warns) |
| Google Workspace | High — domain admin-assigned | Set the Workspace domain in `tenant_id` to pin the `hd` claim; otherwise any personal Google account with a verified matching address is accepted |
| ~~Apple~~ | Removed by policy | Personal-identity IdP (no corporate directory); also "Hide My Email" relay addresses break email linking. Apple users still get Passkey (iCloud Keychain) as a second factor |
| Generic OIDC | Varies | Self-hosted Keycloak/Authentik ≈ Entra; social-login-federated IdPs inherit the weakest social provider. `email_verified=false` is always rejected |

For internal-domain users, enabling more than one IdP widens the attack
surface to all of them — enable only what users actually need.

## Requirements

- Dolibarr 22.0 / 23.0 / 24.0
- PHP 8.1+
- `openssl` extension (AES-256-GCM), `gd` (QR rendering)
- Composer (ONLY to refresh the bundled `vendor/`; not needed for deployment)

## Installation

1. Copy `strongauth/` to `htdocs/custom/strongauth/` — **dependencies are
   bundled**: the module ships with `vendor/` (37 MB, pure-PHP packages, no
   platform-specific builds), so `composer install` is NOT required for a
   standard deployment. Only run it (on the server) to refresh dependencies.
2. Setup → Modules/Applications → enable **StrongAuth**
3. **For SSO cookie login**: the setup page offers a one-click button that
   prepends `strongauth_sso` to the authentication method in `conf/conf.php`
   (timestamped backup kept). Manual alternative: edit the file and set
   `$dolibarr_main_authentication='strongauth_sso,dolibarr';`
4. Setup → Modules/Applications → StrongAuth → **Configure**
5. The first time it enables, it auto-generates an AES-256 encryption key into
   `llx_const` at **entity 0** (shared across multicompany entities — back it up!)

The setup page self-checks all of the above (bundled vendor present, auth
method active, per-entity module coverage, internal domains have an IdP) and
shows actionable warnings for anything missing.

## multicompany deployment (IMPORTANT)

Dolibarr enables modules **per entity**. Hooks and the SSO login function only
load for entities where StrongAuth is enabled — an entity without the module
has **no 2FA at all**, and users shared across entities can bypass the second
factor by logging in through it. Therefore:

- Enable StrongAuth in **every entity that has users** (switch entity via the
  multicompany selector, then enable the module). The setup page lists any
  entities where the module is missing.
- The AES master key lives at **entity 0** (shared), so TOTP secrets enrolled
  in one entity decrypt in all others.
- Account **lockout is global per user** (not per entity): failure counters
  and lockouts follow the user across entities, so counter reset by entity
  hopping is not possible.
- TOTP enrollment itself is per entity (users must enroll once per entity
  they use).
- **Policy constants are per entity.** The module writes its defaults
  (`STRONGAUTH_*`) in the entity it was enabled from; another entity has no
  row for them until the setup page is opened and saved there. An unset
  constant means: no internal domains, 2FA-for-local off, Passkey off, device
  trust off, lockout 5 / 900 s — the only exception is
  `STRONGAUTH_ADMIN_BREAKGLASS`, which defaults to ON everywhere so an admin
  can never be locked out by a missing row.

### SSO with several companies (per-entity IdP)

Each entity has its own IdP configuration (`<prefix>strongauth_idp_config`,
one row per provider per entity) — typically a separate M365 tenant per
company. The pre-login pages run before any Dolibarr session exists, so
`$conf->entity` is the default entity there and is never used to pick the
IdP. The entity is carried explicitly:

| Step | How the entity travels |
|---|---|
| Login page | Only the **selected** company's IdP configuration is read and rendered (one button per provider of that company, each link pinned with `?provider=…&entity=N`). Changing the multicompany combobox reloads the page with `?entity=N&loginfunction=loginfunction`, so the page never shows another company's provider. The handler is bound through jQuery: multicompany renders the combobox with Select2, whose `change` event is jQuery-synthetic and never reaches a native `addEventListener` listener |
| `views/sso/login.php` | Validates the entity (must be an active `llx_entity` row), loads that entity's constants, builds the provider of that entity, writes the challenge row **with the entity** |
| IdP round trip | The `redirect_uri` registered in each M365 application is unchanged — the entity sits in `<prefix>strongauth_idp_challenge.entity` |
| `views/sso/callback.php` | Reads the entity back from the challenge row, reloads that entity's constants, resolves the user in that entity (plus `multicompany::checkRight`), redirects to `index.php?actionlogin=login&…&entity=N&loginfunction=loginfunction` |
| Password + 2FA / forced enrollment | Every redirect made by the module keeps `entity=N&loginfunction=loginfunction`, and the pending-2FA form carries a hidden `entity` when the combobox is hidden — the code is verified against the company the user selected, not against entity 1 |

`llx_strongauth_idp_challenge.entity` is added automatically (module
activation and both SSO endpoints run an idempotent `ALTER TABLE`); no manual
SQL is needed and no M365 application has to be reconfigured.

With the login combobox hidden, give each company its own bookmark:
`https://<host>/index.php?entity=N&loginfunction=loginfunction`.

The SSO provider setup page (`admin/idp_setup.php`) configures the **current**
company only and says so at the top. Its **Test** button does more than read
the discovery document: for Entra it also asks the token endpoint for an
app-only token, which tells whether the *stored* client secret is accepted
(Microsoft rejects a wrong or expired secret with `AADSTS7000215`). A secret
that looks like a GUID is refused on save — that is the Secret ID column, not
the secret value.

## Module structure

```
custom/strongauth/
├── README.md
├── ChangeLog
├── composer.json
├── core/
│   ├── modules/modStrongauth.class.php
│   └── login/functions_strongauth_sso.php      # SSO-cookie auth fn (module_parts['login'])
├── sql/llx_strongauth.sql
├── lib/strongauth.lib.php                      # bootstrap: constants + class loading
├── class/                                      # loaded via lib/strongauth.lib.php
│   ├── actions_strongauth.class.php
│   ├── StrongAuth_Crypto.class.php
│   ├── StrongAuth_Orchestrator.class.php
│   ├── StrongAuth_Audit.class.php
│   ├── StrongAuth_Lockout.class.php
│   ├── StrongAuth_DeviceTrust.class.php
│   ├── StrongAuth_OIDCClient.class.php
│   ├── StrongAuth_ProviderRegistry.class.php
│   ├── StrongAuth_Entity.class.php            # multicompany entity resolution (pre-login)
│   ├── StrongAuth_Time.class.php              # UTC storage + pre-switch row detection
│   ├── StrongAuth_BrowserBinding.class.php    # binds an SSO state to the browser (login CSRF)
│   ├── StrongAuth_WebauthnRepo.class.php
│   ├── factor/FactorInterface.php
│   ├── factor/Factor_TOTP.class.php
│   ├── factor/Factor_BackupCode.class.php
│   ├── factor/Factor_WebAuthn.class.php
│   ├── provider/ProviderInterface.php
│   ├── provider/Provider_LocalPassword.class.php
│   ├── provider/Provider_EntraID.class.php
│   ├── provider/Provider_Google.class.php
│   └── provider/Provider_GenericOIDC.class.php
├── views/
│   ├── factor_enroll.php             # TOTP wizard (works pre-login in forced mode)
│   ├── factor_manage.php
│   ├── json.php                      # WebAuthn endpoint (NOLOGIN-capable)
│   ├── webauthn_enroll.php
│   ├── idp_link.php
│   ├── audit_log.php
│   └── sso/{login,callback}.php      # NOLOGIN endpoints
├── admin/
│   ├── setup.php
│   ├── idp_setup.php
└── langs/{en_US,zh_CN}/strongauth.lang
```

## Operations & Recovery (admin runbook)

Three settings are NOT obvious from the Dolibarr UI — know where they live:

| Setting | Where | Effect |
|---|---|---|
| `$dolibarr_main_authentication='strongauth_sso,dolibarr';` | **conf/conf.php** (file, not DB — no admin UI) | Enables the SSO-cookie login mode. Setup page offers a one-click rewriter with backup; when the file is not web-writable, edit it by hand. |
| `STRONGAUTH_INTERNAL_DOMAINS` | Setup page → General | Comma-separated email domains whose users are MFA-forced through the IdP and refused local-password login. **Configure only after the IdP works end-to-end.** |
| `STRONGAUTH_ADMIN_BREAKGLASS` | Setup page → General (default ON) | Dolibarr admins may bypass the IdP-only rule with the local password. Turn OFF to enforce IdP-only for admins too — an IdP outage then locks them out as well. |

### Emergency keys (keep these handy)

**IdP outage / users locked out** — clears the internal-domain rule; local
passwords work again immediately (no restart needed):

```sql
UPDATE <prefix>const SET value = '' WHERE name = 'STRONGAUTH_INTERNAL_DOMAINS';
```

`<prefix>` is your Dolibarr table prefix — find it with
`SHOW TABLES LIKE '%strongauth%';` or `grep db_prefix conf/conf.php`.

**Admin locked out with break-glass OFF** — same statement as above. (With
break-glass ON admins can always fall back to their local password.)

**Module misbehaving / must get in quickly** — disable StrongAuth in
Setup ▸ Modules. Hooks stop loading, Dolibarr native login works; all tables,
TOTP secrets and bindings are preserved for re-enabling later.

**Master key loss** — `STRONGAUTH_TOTP_ENC_KEY` (llx_const, **entity 0**) is
not recoverable: every TOTP secret and IdP client secret must be re-enrolled.
Back it up (and note the rotation button on the setup page re-encrypts every
TOTP secret AND every SSO provider secret across all companies, but does not
archive the old key — keep your own copy).

### Where things are

- Audit trail: Setup page → View audit log (right `strongauth->audit`), table `<prefix>strongauth_audit`
- SSO sessions / bindings: tables `<prefix>strongauth_sso_session`, `<prefix>strongauth_idp_binding`
- Lockout state (global per user): `<prefix>strongauth_lockout` — clear a stuck
  user with `DELETE FROM <prefix>strongauth_lockout WHERE fk_user = <id>;`
- Diagnostics: the setup page self-checks (vendor, auth method, per-entity
  coverage, IdP presence for internal domains, table completeness)


## Status

All authentication paths are implemented and audited (last full review
2026-12-18, v1.0.6):

| Component | Status |
|---|---|
| Module skeleton, AES-256-GCM crypto, TOTP factor, local-password provider, hooks, setup page | ✅ |
| Backup codes, enrollment wizard (incl. pre-login forced mode), management UI, audit log | ✅ |
| SSO: Entra ID, Google, generic OIDC + native login-pipeline integration | ✅ |
| Passkey (WebAuthn/FIDO2) for internal users — 3-layer restriction | ✅ |

## License

GPL-3.0-or-later
