<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Codes à usage unique de la double authentification (TOTP, RFC 6238), compatibles avec
 * les applications d'authentification courantes (Google Authenticator, Microsoft
 * Authenticator, FreeOTP...) : HMAC-SHA1, 6 chiffres, un nouveau code toutes les 30 secondes.
 *
 * Tout est calculé sur notre serveur, à partir d'un secret partagé avec le téléphone une
 * seule fois (QR code) : aucun service extérieur n'est appelé.
 */
final class Totp
{
    public const DIGITS = 6;
    public const PERIOD = 30;

    /** Décalage d'horloge toléré entre le téléphone et le serveur, en périodes (± 30 s). */
    private const WINDOW = 1;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Nouveau secret aléatoire de 160 bits, encodé en base 32 (32 caractères). */
    public static function secret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** Numéro de la période de 30 secondes en cours. */
    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /** Code à 6 chiffres d'une période donnée. */
    public static function code(string $secret, int $step): string
    {
        $hash   = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value  = ((ord($hash[$offset]) & 0x7F) << 24)
                | (ord($hash[$offset + 1]) << 16)
                | (ord($hash[$offset + 2]) << 8)
                | ord($hash[$offset + 3]);
        return str_pad((string) ($value % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Vérifie un code saisi. Renvoie la période qui correspond (à enregistrer pour refuser
     * qu'il resserve), ou null. Un code d'une période déjà utilisée ($lastStep) est refusé.
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null): ?int
    {
        $code = self::clean($code);
        if (strlen($code) !== self::DIGITS) {
            return null;
        }
        $now   = self::step();
        $found = null;
        // On teste toute la fenêtre, sans s'arrêter : le temps de réponse ne dépend pas du code
        for ($step = $now - self::WINDOW; $step <= $now + self::WINDOW; $step++) {
            if (hash_equals(self::code($secret, $step), $code) && ($lastStep === null || $step > $lastStep)) {
                $found ??= $step;
            }
        }
        return $found;
    }

    /** Garde les chiffres seulement : « 123 456 » est accepté. */
    public static function clean(string $code): string
    {
        return (string) preg_replace('/\D/', '', $code);
    }

    /** Adresse otpauth:// lue par l'application d'authentification (contenu du QR code). */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
            . '?secret=' . $secret
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::PERIOD;
    }

    /** Secret présenté par groupes de 4, pour une saisie à la main dans l'application. */
    public static function format(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    private static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    private static function base32Decode(string $text): string
    {
        $bits = '';
        foreach (str_split(strtoupper($text)) as $char) {
            $value = strpos(self::BASE32, $char);
            if ($value !== false) {
                $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
            }
        }
        $out = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $out .= chr(bindec($chunk));
            }
        }
        return $out;
    }
}
