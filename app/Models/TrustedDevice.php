<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Ordinateurs de confiance de la double authentification : la personne a coché « Faire
 * confiance à cet ordinateur » ; pendant security.trusted_device_hours heures, ce navigateur
 * n'a plus à saisir le code de l'application (le mot de passe reste demandé).
 *
 * Le navigateur garde un jeton aléatoire dans un cookie ; la base n'en garde que l'empreinte
 * SHA-256, comme pour les liens envoyés par e-mail : une copie de la base ne permet pas de
 * se faire passer pour un ordinateur de confiance.
 */
final class TrustedDevice
{
    /** Enregistre l'ordinateur et renvoie le jeton à placer dans le cookie. */
    public static function create(int $userId, int $hours): string
    {
        $token = bin2hex(random_bytes(32));
        Database::query(
            'INSERT INTO trusted_devices (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ? HOUR)',
            [$userId, self::hash($token), $hours]
        );
        return $token;
    }

    /** Vrai si ce jeton désigne un ordinateur de confiance de ce compte, encore valable. */
    public static function isValid(string $token, int $userId): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return false;
        }
        $id = Database::query(
            'SELECT id FROM trusted_devices WHERE token_hash = ? AND user_id = ? AND expires_at > NOW()',
            [self::hash($token), $userId]
        )->fetchColumn();
        if ($id === false) {
            return false;
        }
        Database::query('UPDATE trusted_devices SET last_used_at = NOW() WHERE id = ?', [(int) $id]);
        return true;
    }

    /** Ordinateurs de confiance encore valables du compte. */
    public static function countFor(int $userId): int
    {
        return (int) Database::query(
            'SELECT COUNT(*) FROM trusted_devices WHERE user_id = ? AND expires_at > NOW()',
            [$userId]
        )->fetchColumn();
    }

    /**
     * Oublie tous les ordinateurs de confiance du compte : le code sera de nouveau demandé
     * partout. Appelé aussi à chaque changement de mot de passe et à la réinitialisation de
     * la double authentification. Renvoie le nombre d'ordinateurs oubliés.
     */
    public static function forgetAll(int $userId): int
    {
        return Database::query('DELETE FROM trusted_devices WHERE user_id = ?', [$userId])->rowCount();
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
