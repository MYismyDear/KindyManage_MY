<?php

declare(strict_types=1);

namespace App\Integrations;

use App\Database\DB;
use App\Helpers\Config;
use App\Helpers\Crypto;
use App\Security\AuditLogger;
use DomainException;

/**
 * Handles Google (Gmail API) and Microsoft (Graph API) OAuth 2.0 Authorization Code Flow with PKCE.
 * Tokens are encrypted with AES-256-GCM and NEVER exposed to frontend JavaScript.
 */
final class OAuthEmailService
{
    public static function buildAuthorizationUrl(string $provider, int $userId, int $organizationId): string
    {
        if (!in_array($provider, ['google', 'microsoft'], true)) {
            throw new DomainException('Unsupported OAuth provider.');
        }

        $state = bin2hex(random_bytes(32));
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $_SESSION['oauth_pending'] = [
            'provider' => $provider,
            'state' => $state,
            'code_verifier' => $verifier,
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'created_at' => time(),
        ];

        if ($provider === 'google') {
            $clientId = (string) Config::get('oauth.google.client_id', '');
            $redirectUri = (string) Config::get('oauth.google.redirect_uri', '');
            if ($clientId === '') {
                throw new DomainException('Google OAuth client_id is not configured in environment.');
            }
            $params = http_build_query([
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => implode(' ', (array) Config::get('oauth.google.scopes', [])),
                'state' => $state,
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
                'access_type' => 'offline',
                'prompt' => 'consent',
            ]);
            return Config::get('oauth.google.auth_url') . '?' . $params;
        }

        $clientId = (string) Config::get('oauth.microsoft.client_id', '');
        $tenantId = (string) Config::get('oauth.microsoft.tenant_id', 'common');
        $redirectUri = (string) Config::get('oauth.microsoft.redirect_uri', '');
        if ($clientId === '') {
            throw new DomainException('Microsoft OAuth client_id is not configured in environment.');
        }

        $params = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'response_mode' => 'query',
            'scope' => implode(' ', (array) Config::get('oauth.microsoft.scopes', [])),
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
        return "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/authorize?" . $params;
    }

    public static function handleCallback(string $provider, string $code, string $state, int $userId, int $organizationId): int
    {
        $pending = $_SESSION['oauth_pending'] ?? null;
        unset($_SESSION['oauth_pending']);

        if (!is_array($pending) || ($pending['provider'] ?? '') !== $provider) {
            throw new DomainException('Invalid or expired OAuth session state.');
        }
        if ((int) ($pending['user_id'] ?? 0) !== $userId || (int) ($pending['organization_id'] ?? 0) !== $organizationId) {
            throw new DomainException('OAuth session user/organization mismatch.');
        }
        if (time() - (int) ($pending['created_at'] ?? 0) > 600) {
            throw new DomainException('OAuth flow timed out.');
        }
        if (!hash_equals((string) ($pending['state'] ?? ''), $state)) {
            AuditLogger::log('oauth.state_mismatch', $organizationId, $userId, 'oauth', null, ['provider' => $provider]);
            throw new DomainException('OAuth state validation failed.');
        }

        $verifier = (string) $pending['code_verifier'];
        $tokens = $provider === 'google'
            ? self::exchangeGoogleCode($code, $verifier)
            : self::exchangeMicrosoftCode($code, $verifier);

        $accountInfo = $provider === 'google'
            ? self::fetchGoogleProfile($tokens['access_token'])
            : self::fetchMicrosoftProfile($tokens['access_token']);

        return self::storeTokens(
            $organizationId,
            $userId,
            $provider,
            $accountInfo['email'],
            $accountInfo['identifier'],
            $tokens['access_token'],
            $tokens['refresh_token'] ?? null,
            $tokens['scope'] ?? '',
            (int) ($tokens['expires_in'] ?? 3600)
        );
    }

    public static function storeTokens(
        int $organizationId,
        int $userId,
        string $provider,
        string $accountEmail,
        string $identifier,
        string $accessToken,
        ?string $refreshToken,
        string $scopes,
        int $expiresInSeconds
    ): int {
        $now = utc_now();
        $expiresAt = gmdate('Y-m-d H:i:s', time() + max(60, $expiresInSeconds));
        $accEnc = Crypto::encrypt($accessToken);
        $refEnc = $refreshToken !== null && $refreshToken !== '' ? Crypto::encrypt($refreshToken) : null;

        $accountId = DB::transaction(static function () use (
            $organizationId, $userId, $provider, $accountEmail, $identifier, $accEnc, $refEnc, $scopes, $expiresAt, $now
        ): int {
            $existing = DB::fetchOne(
                'SELECT id FROM email_accounts WHERE organization_id = :oid AND user_id = :uid AND provider = :p',
                ['oid' => $organizationId, 'uid' => $userId, 'p' => $provider]
            );

            if ($existing !== null) {
                $accId = (int) $existing['id'];
                DB::execute(
                    "UPDATE email_accounts SET account_email = :em, account_identifier = :ident, status = 'connected', updated_at = :ua
                     WHERE id = :id AND organization_id = :oid",
                    ['em' => $accountEmail, 'ident' => $identifier, 'ua' => $now, 'id' => $accId, 'oid' => $organizationId]
                );
                $tok = DB::fetchOne('SELECT id, refresh_token_enc FROM oauth_tokens WHERE email_account_id = :aid', ['aid' => $accId]);
                if ($tok !== null) {
                    DB::execute(
                        'UPDATE oauth_tokens SET access_token_enc = :at, refresh_token_enc = :rt, scopes = :sc, expires_at = :exp, updated_at = :ua WHERE id = :id',
                        [
                            'at' => $accEnc,
                            'rt' => $refEnc ?? $tok['refresh_token_enc'],
                            'sc' => $scopes,
                            'exp' => $expiresAt,
                            'ua' => $now,
                            'id' => (int) $tok['id'],
                        ]
                    );
                } else {
                    DB::insert(
                        'INSERT INTO oauth_tokens (organization_id, email_account_id, access_token_enc, refresh_token_enc, scopes, expires_at, created_at, updated_at)
                         VALUES (:oid, :aid, :at, :rt, :sc, :exp, :ca, :ua)',
                        ['oid' => $organizationId, 'aid' => $accId, 'at' => $accEnc, 'rt' => $refEnc, 'sc' => $scopes, 'exp' => $expiresAt, 'ca' => $now, 'ua' => $now]
                    );
                }
                return $accId;
            }

            $accId = DB::insert(
                "INSERT INTO email_accounts (organization_id, user_id, provider, account_email, account_identifier, status, connected_at, updated_at)
                 VALUES (:oid, :uid, :p, :em, :ident, 'connected', :ca, :ua)",
                ['oid' => $organizationId, 'uid' => $userId, 'p' => $provider, 'em' => $accountEmail, 'ident' => $identifier, 'ca' => $now, 'ua' => $now]
            );

            DB::insert(
                'INSERT INTO oauth_tokens (organization_id, email_account_id, access_token_enc, refresh_token_enc, scopes, expires_at, created_at, updated_at)
                 VALUES (:oid, :aid, :at, :rt, :sc, :exp, :ca, :ua)',
                ['oid' => $organizationId, 'aid' => $accId, 'at' => $accEnc, 'rt' => $refEnc, 'sc' => $scopes, 'exp' => $expiresAt, 'ca' => $now, 'ua' => $now]
            );

            return $accId;
        });

        AuditLogger::log('oauth.account_connected', $organizationId, $userId, 'email_account', $accountId, [
            'provider' => $provider,
            'account_email' => $accountEmail,
        ]);

        return $accountId;
    }

    public static function getValidAccessToken(int $emailAccountId, int $organizationId): string
    {
        $row = DB::fetchOne(
            'SELECT ea.provider, ea.user_id, ot.*
             FROM email_accounts ea
             INNER JOIN oauth_tokens ot ON ot.email_account_id = ea.id
             WHERE ea.id = :aid AND ea.organization_id = :oid AND ea.status = "connected" LIMIT 1',
            ['aid' => $emailAccountId, 'oid' => $organizationId]
        );
        if ($row === null) {
            throw new DomainException('Connected email account not found or disconnected.');
        }

        if (strtotime((string) $row['expires_at']) > time() + 120) {
            return Crypto::decrypt((string) $row['access_token_enc']);
        }

        if (empty($row['refresh_token_enc'])) {
            DB::execute("UPDATE email_accounts SET status = 'reauth_required', updated_at = :ua WHERE id = :id", [
                'ua' => utc_now(),
                'id' => $emailAccountId,
            ]);
            throw new DomainException('OAuth token expired and no refresh token is available. Please reconnect.');
        }

        $refreshToken = Crypto::decrypt((string) $row['refresh_token_enc']);
        $refreshed = $row['provider'] === 'google'
            ? self::refreshGoogleToken($refreshToken)
            : self::refreshMicrosoftToken($refreshToken);

        $newAccess = (string) $refreshed['access_token'];
        $newRefresh = !empty($refreshed['refresh_token']) ? (string) $refreshed['refresh_token'] : $refreshToken;
        $expiresAt = gmdate('Y-m-d H:i:s', time() + max(60, (int) ($refreshed['expires_in'] ?? 3600)));

        DB::execute(
            'UPDATE oauth_tokens SET access_token_enc = :at, refresh_token_enc = :rt, expires_at = :exp, updated_at = :ua WHERE id = :id',
            [
                'at' => Crypto::encrypt($newAccess),
                'rt' => Crypto::encrypt($newRefresh),
                'exp' => $expiresAt,
                'ua' => utc_now(),
                'id' => (int) $row['id'],
            ]
        );

        return $newAccess;
    }

    public static function disconnect(int $emailAccountId, int $userId, int $organizationId): void
    {
        $acc = DB::fetchOne(
            'SELECT ea.*, ot.access_token_enc FROM email_accounts ea
             LEFT JOIN oauth_tokens ot ON ot.email_account_id = ea.id
             WHERE ea.id = :aid AND ea.user_id = :uid AND ea.organization_id = :oid LIMIT 1',
            ['aid' => $emailAccountId, 'uid' => $userId, 'oid' => $organizationId]
        );
        if ($acc === null) {
            throw new DomainException(t('error.not_found'));
        }

        if ($acc['provider'] === 'google' && !empty($acc['access_token_enc'])) {
            try {
                $token = Crypto::decrypt((string) $acc['access_token_enc']);
                HttpClient::request('POST', (string) Config::get('oauth.google.revoke_url'), [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ], http_build_query(['token' => $token]));
            } catch (\Throwable) {
                // Local deletion still proceeds even if upstream revocation fails
            }
        }

        DB::transaction(static function () use ($emailAccountId, $organizationId): void {
            DB::execute('DELETE FROM oauth_tokens WHERE email_account_id = :aid AND organization_id = :oid', [
                'aid' => $emailAccountId,
                'oid' => $organizationId,
            ]);
            DB::execute("UPDATE email_accounts SET status = 'disconnected', updated_at = :ua WHERE id = :aid AND organization_id = :oid", [
                'ua' => utc_now(),
                'aid' => $emailAccountId,
                'oid' => $organizationId,
            ]);
        });

        AuditLogger::log('oauth.account_disconnected', $organizationId, $userId, 'email_account', $emailAccountId, [
            'provider' => $acc['provider'],
        ]);
    }

    /** @return array<string, mixed> */
    private static function exchangeGoogleCode(string $code, string $verifier): array
    {
        $res = HttpClient::request('POST', (string) Config::get('oauth.google.token_url'), [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], http_build_query([
            'code' => $code,
            'client_id' => (string) Config::get('oauth.google.client_id'),
            'client_secret' => (string) Config::get('oauth.google.client_secret'),
            'redirect_uri' => (string) Config::get('oauth.google.redirect_uri'),
            'grant_type' => 'authorization_code',
            'code_verifier' => $verifier,
        ]));
        if ($res['status'] >= 400 || empty($res['json']['access_token'])) {
            throw new DomainException('Failed to exchange Google OAuth authorization code.');
        }
        return $res['json'];
    }

    /** @return array<string, mixed> */
    private static function exchangeMicrosoftCode(string $code, string $verifier): array
    {
        $tenant = (string) Config::get('oauth.microsoft.tenant_id', 'common');
        $res = HttpClient::request('POST', "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], http_build_query([
            'code' => $code,
            'client_id' => (string) Config::get('oauth.microsoft.client_id'),
            'client_secret' => (string) Config::get('oauth.microsoft.client_secret'),
            'redirect_uri' => (string) Config::get('oauth.microsoft.redirect_uri'),
            'grant_type' => 'authorization_code',
            'code_verifier' => $verifier,
        ]));
        if ($res['status'] >= 400 || empty($res['json']['access_token'])) {
            throw new DomainException('Failed to exchange Microsoft OAuth authorization code.');
        }
        return $res['json'];
    }

    /** @return array{email:string,identifier:string} */
    private static function fetchGoogleProfile(string $accessToken): array
    {
        $res = HttpClient::request('GET', (string) Config::get('oauth.google.userinfo_url'), [
            'Authorization' => 'Bearer ' . $accessToken,
        ]);
        $email = (string) ($res['json']['email'] ?? '');
        $sub = (string) ($res['json']['sub'] ?? $email);
        if ($email === '') {
            throw new DomainException('Could not retrieve Google account email.');
        }
        return ['email' => $email, 'identifier' => $sub];
    }

    /** @return array{email:string,identifier:string} */
    private static function fetchMicrosoftProfile(string $accessToken): array
    {
        $res = HttpClient::request('GET', 'https://graph.microsoft.com/v1.0/me', [
            'Authorization' => 'Bearer ' . $accessToken,
        ]);
        $email = (string) ($res['json']['mail'] ?? $res['json']['userPrincipalName'] ?? '');
        $id = (string) ($res['json']['id'] ?? $email);
        if ($email === '') {
            throw new DomainException('Could not retrieve Microsoft account email.');
        }
        return ['email' => $email, 'identifier' => $id];
    }

    /** @return array<string, mixed> */
    private static function refreshGoogleToken(string $refreshToken): array
    {
        $res = HttpClient::request('POST', (string) Config::get('oauth.google.token_url'), [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], http_build_query([
            'refresh_token' => $refreshToken,
            'client_id' => (string) Config::get('oauth.google.client_id'),
            'client_secret' => (string) Config::get('oauth.google.client_secret'),
            'grant_type' => 'refresh_token',
        ]));
        if ($res['status'] >= 400 || empty($res['json']['access_token'])) {
            throw new DomainException('Google token refresh failed.');
        }
        return $res['json'];
    }

    /** @return array<string, mixed> */
    private static function refreshMicrosoftToken(string $refreshToken): array
    {
        $tenant = (string) Config::get('oauth.microsoft.tenant_id', 'common');
        $res = HttpClient::request('POST', "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], http_build_query([
            'refresh_token' => $refreshToken,
            'client_id' => (string) Config::get('oauth.microsoft.client_id'),
            'client_secret' => (string) Config::get('oauth.microsoft.client_secret'),
            'grant_type' => 'refresh_token',
        ]));
        if ($res['status'] >= 400 || empty($res['json']['access_token'])) {
            throw new DomainException('Microsoft token refresh failed.');
        }
        return $res['json'];
    }
}
