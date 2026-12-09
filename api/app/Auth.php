<?php

namespace App;

use PDO;

class Auth
{
    public static function startSession(string $name): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_name($name);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => false,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public static function login(PDO $db, string $nev, string $jelszo): bool
    {
        try {
            $st = $db->prepare('SELECT id, jelszo AS jelszo FROM felhasznalo WHERE nev = ? LIMIT 1');
            $st->execute([$nev]);
            $row = $st->fetch();
        } catch (\PDOException) {
            $st = $db->prepare('SELECT id, jelszo_hash AS jelszo FROM felhasznalo WHERE nev = ? LIMIT 1');
            $st->execute([$nev]);
            $row = $st->fetch();
        }
        if (!$row || !self::passwordMatches($jelszo, (string) ($row['jelszo'] ?? ''))) {
            return false;
        }
        $_SESSION['bejelentkezve'] = true;
        $_SESSION['felhasznalo_id'] = (int) $row['id'];
        $_SESSION['felhasznalo_nev'] = $nev;

        return true;
    }

    private static function passwordMatches(string $given, string $stored): bool
    {
        if ($stored !== '' && hash_equals($stored, $given)) {
            return true;
        }
        return str_starts_with($stored, '$2') && password_verify($given, $stored);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function isLoggedIn(): bool
    {
        return !empty($_SESSION['bejelentkezve']);
    }
}