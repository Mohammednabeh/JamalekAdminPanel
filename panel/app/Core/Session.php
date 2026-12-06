<?php
/**
 * Session — server-side session handling for the panel (S1 builds auth on this).
 *
 * S0 scope: hardened session start only — strict mode, httponly, SameSite=Lax,
 * and regeneration on privilege change (login). No user loading yet.
 * Cookie/secure flags: `secure` is enabled when the request is HTTPS; on a
 * plain-HTTP host the cookie still works (the panel must be served over
 * HTTPS in production — Cloudflare in front of the shared host provides it).
 */
declare(strict_types=1);

namespace Jamalek\Admin\Core;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('jap_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();
    }

    /** Regenerate the id after login / privilege change (session fixation). */
    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}
