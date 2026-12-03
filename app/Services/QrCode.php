<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

/**
 * Générateur de QR code (norme ISO/IEC 18004), dessiné en SVG sur notre serveur.
 *
 * Il sert à transmettre le secret de la double authentification au téléphone : passer par
 * un service en ligne enverrait ce secret hors du lycée, ce que le cahier des charges exclut.
 * Volontairement limité à ce besoin : mode octet, correction d'erreur M (15 %), versions 1 à 10
 * (jusqu'à 213 caractères).
 */
final class QrCode
{
    /**
     * Par version : [nombre de codes de correction par bloc, [blocs, octets de données par bloc], ...].
     * Niveau de correction M.
     */
    private const BLOCKS = [
        1  => [10, [1, 16]],
        2  => [16, [1, 28]],
        3  => [26, [1, 44]],
        4  => [18, [2, 32]],
        5  => [24, [2, 43]],
        6  => [16, [4, 27]],
        7  => [18, [4, 31]],
        8  => [22, [2, 38], [2, 39]],
        9  => [22, [3, 36], [2, 37]],
        10 => [26, [4, 43], [1, 44]],
    ];

    /** Centres des motifs d'alignement, par version. */
    private const ALIGNMENT = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];

    private int $size;
    /** @var array<int, array<int, bool>> modules[y][x] : vrai = noir */
    private array $modules = [];
    /** @var array<int, array<int, bool>> modules réservés aux motifs fixes */
    private array $isFunction = [];

    private function __construct(private readonly int $version)
    {
        $this->size = $version * 4 + 17;
        $row = array_fill(0, $this->size, false);
        $this->modules    = array_fill(0, $this->size, $row);
        $this->isFunction = array_fill(0, $this->size, $row);
    }

    /** QR code du texte, en SVG autonome (module noir = carré de 1 unité, marge de 4). */
    public static function svg(string $data, string $label = ''): string
    {
        $qr     = self::encode($data);
        $size   = $qr->size + 8;
        $path   = '';
        foreach ($qr->modules as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
                }
            }
        }
        $aria = $label === '' ? 'aria-hidden="true"' : 'role="img" aria-label="' . htmlspecialchars($label, ENT_QUOTES) . '"';
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" ' . $aria
            . ' shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/>'
            . '<path fill="#000" d="' . $path . '"/></svg>';
    }

    /** Matrice des modules (vrai = noir), sans la marge : utile aux tests. */
    public static function matrix(string $data): array
    {
        return self::encode($data)->modules;
    }

    private static function encode(string $data): self
    {
        $length = strlen($data);
        foreach (self::BLOCKS as $version => $spec) {
            $capacityBits = self::dataCodewords($version) * 8;
            $countBits    = $version < 10 ? 8 : 16;
            if (4 + $countBits + $length * 8 <= $capacityBits) {
                $qr = new self($version);
                $qr->drawFunctionPatterns();
                $qr->drawCodewords($qr->addCorrection(self::dataBytes($data, $version, $countBits)));
                $qr->applyBestMask();
                return $qr;
            }
        }
        throw new InvalidArgumentException('Texte trop long pour le QR code.');
    }

    private static function dataCodewords(int $version): int
    {
        $total = 0;
        foreach (array_slice(self::BLOCKS[$version], 1) as [$count, $bytes]) {
            $total += $count * $bytes;
        }
        return $total;
    }

    /** Mode octet : indicateur, longueur, données, terminaison, puis octets de bourrage. */
    private static function dataBytes(string $data, int $version, int $countBits): array
    {
        $bits = '0100' . str_pad(decbin(strlen($data)), $countBits, '0', STR_PAD_LEFT);
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $capacity = self::dataCodewords($version) * 8;
        $bits    .= str_repeat('0', min(4, $capacity - strlen($bits)));
        $bits    .= str_repeat('0', (8 - strlen($bits) % 8) % 8);

        $bytes = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($bytes) < $capacity / 8; $pad ^= 0xEC ^ 0x11) {
            $bytes[] = $pad;
        }
        return $bytes;
    }

    // ------------------------------------------------------------------
    //  Correction d'erreur (Reed-Solomon sur GF(256)) et entrelacement des blocs
    // ------------------------------------------------------------------

    private function addCorrection(array $data): array
    {
        $spec   = self::BLOCKS[$this->version];
        $eccLen = $spec[0];
        $divisor = self::rsDivisor($eccLen);

        $dataBlocks = [];
        $eccBlocks  = [];
        $offset     = 0;
        foreach (array_slice($spec, 1) as [$count, $length]) {
            for ($i = 0; $i < $count; $i++) {
                $block        = array_slice($data, $offset, $length);
                $offset      += $length;
                $dataBlocks[] = $block;
                $eccBlocks[]  = self::rsRemainder($block, $divisor);
            }
        }

        $result    = [];
        $maxLength = max(array_map('count', $dataBlocks));
        for ($i = 0; $i < $maxLength; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $eccLen; $i++) {
            foreach ($eccBlocks as $block) {
                $result[] = $block[$i];
            }
        }
        return $result;
    }

    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree - 1, 0);
        $result[] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMultiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMultiply($root, 0x02);
        }
        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::gfMultiply($coefficient, $factor);
            }
        }
        return $result;
    }

    private static function gfMultiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    // ------------------------------------------------------------------
    //  Motifs fixes : repères des coins, lignes de synchronisation, alignement, informations
    // ------------------------------------------------------------------

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFunction(6, $i, $i % 2 === 0);
            $this->setFunction($i, 6, $i % 2 === 0);
        }
        $this->drawFinder(3, 3);
        $this->drawFinder($this->size - 4, 3);
        $this->drawFinder(3, $this->size - 4);

        $positions = self::ALIGNMENT[$this->version];
        $last      = count($positions) - 1;
        foreach ($positions as $i => $x) {
            foreach ($positions as $j => $y) {
                $corner = ($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0);
                if (!$corner) {
                    $this->drawAlignment($x, $y);
                }
            }
        }
        $this->drawFormatBits(0);   // réservé ; réécrit avec le masque choisi
        $this->drawVersion();
    }

    private function drawFinder(int $x, int $y): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $distance = max(abs($dx), abs($dy));
                $xx = $x + $dx;
                $yy = $y + $dy;
                if ($xx >= 0 && $xx < $this->size && $yy >= 0 && $yy < $this->size) {
                    $this->setFunction($xx, $yy, $distance !== 2 && $distance !== 4);
                }
            }
        }
    }

    private function drawAlignment(int $x, int $y): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $this->setFunction($x + $dx, $y + $dy, max(abs($dx), abs($dy)) !== 1);
            }
        }
    }

    /** Niveau de correction M (bits 00) et numéro de masque, protégés par un code BCH. */
    private function drawFormatBits(int $mask): void
    {
        $data = $mask;   // M = 00
        $rem  = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        for ($i = 0; $i <= 5; $i++) {
            $this->setFunction(8, $i, self::bit($bits, $i));
        }
        $this->setFunction(8, 7, self::bit($bits, 6));
        $this->setFunction(8, 8, self::bit($bits, 7));
        $this->setFunction(7, 8, self::bit($bits, 8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunction(14 - $i, 8, self::bit($bits, $i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->setFunction($this->size - 1 - $i, 8, self::bit($bits, $i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunction(8, $this->size - 15 + $i, self::bit($bits, $i));
        }
        $this->setFunction(8, $this->size - 8, true);   // module toujours noir
    }

    /** Numéro de version, à partir de la version 7. */
    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }
        $rem = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($this->version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->setFunction($a, $b, self::bit($bits, $i));
            $this->setFunction($b, $a, self::bit($bits, $i));
        }
    }

    // ------------------------------------------------------------------
    //  Placement des données en zigzag, puis masque
    // ------------------------------------------------------------------

    private function drawCodewords(array $codewords): void
    {
        $i     = 0;
        $total = count($codewords) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;   // la colonne 6 est la ligne de synchronisation
            }
            for ($vertical = 0; $vertical < $this->size; $vertical++) {
                for ($j = 0; $j < 2; $j++) {
                    $x      = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y      = $upward ? $this->size - 1 - $vertical : $vertical;
                    if (!$this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = self::bit($codewords[$i >> 3], 7 - ($i & 7));
                        $i++;
                    }
                }
            }
        }
    }

    /** Essaie les 8 masques et garde celui qui donne l'image la plus facile à lire. */
    private function applyBestMask(): void
    {
        $best        = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormatBits($mask);
            $penalty = $this->penalty();
            if ($penalty < $bestPenalty) {
                $best        = $mask;
                $bestPenalty = $penalty;
            }
            $this->applyMask($mask);   // un masque appliqué deux fois s'annule
        }
        $this->applyMask($best);
        $this->drawFormatBits($best);
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($invert) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /** Pénalités de la norme : longues suites, carrés 2×2, motifs proches des repères, équilibre. */
    private function penalty(): int
    {
        $penalty = 0;
        $lines   = [];
        for ($i = 0; $i < $this->size; $i++) {
            $lines[] = $this->modules[$i];
            $lines[] = array_column($this->modules, $i);
        }
        foreach ($lines as $line) {
            $run = 1;
            for ($i = 1; $i <= $this->size; $i++) {
                if ($i < $this->size && $line[$i] === $line[$i - 1]) {
                    $run++;
                    continue;
                }
                if ($run >= 5) {
                    $penalty += 3 + $run - 5;
                }
                $run = 1;
            }
            $text = implode('', array_map(static fn (bool $dark): string => $dark ? '1' : '0', $line));
            $penalty += 40 * (substr_count($text, '10111010000') + substr_count($text, '00001011101'));
        }

        $dark = 0;
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $dark += $this->modules[$y][$x] ? 1 : 0;
                if ($x + 1 < $this->size && $y + 1 < $this->size) {
                    $color = $this->modules[$y][$x];
                    if ($color === $this->modules[$y][$x + 1] && $color === $this->modules[$y + 1][$x]
                        && $color === $this->modules[$y + 1][$x + 1]) {
                        $penalty += 3;
                    }
                }
            }
        }
        $percent  = $dark * 100 / ($this->size ** 2);
        $penalty += 10 * (int) floor(abs($percent - 50) / 5);
        return $penalty;
    }

    private function setFunction(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x]    = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private static function bit(int $value, int $index): bool
    {
        return (($value >> $index) & 1) === 1;
    }
}
