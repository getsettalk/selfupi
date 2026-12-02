<?php

declare(strict_types=1);

namespace SelfUpi\Support;

/**
 * Dependency-free QR Code encoder (ISO/IEC 18004), byte mode.
 *
 * Scope: versions 1–20, error-correction levels L, M, Q and H. That covers up
 * to 858 bytes of payload, far more than any UPI intent URI needs.
 *
 * Output: raw module matrix, SVG (no extensions required) or PNG (needs GD).
 */
final class QrCode
{
    public const ECC_L = 'L';
    public const ECC_M = 'M';
    public const ECC_Q = 'Q';
    public const ECC_H = 'H';

    public const MAX_VERSION = 20;

    /** Total codewords per version (data + error correction). */
    private const TOTAL_CODEWORDS = [
        1 => 26, 2 => 44, 3 => 70, 4 => 100, 5 => 134,
        6 => 172, 7 => 196, 8 => 242, 9 => 292, 10 => 346,
        11 => 404, 12 => 466, 13 => 532, 14 => 581, 15 => 655,
        16 => 733, 17 => 815, 18 => 901, 19 => 991, 20 => 1085,
    ];

    /**
     * version => level => [ecCodewordsPerBlock, [[blockCount, dataCodewords], …]]
     */
    private const BLOCKS = [
        1 => ['L' => [7, [[1, 19]]], 'M' => [10, [[1, 16]]], 'Q' => [13, [[1, 13]]], 'H' => [17, [[1, 9]]]],
        2 => ['L' => [10, [[1, 34]]], 'M' => [16, [[1, 28]]], 'Q' => [22, [[1, 22]]], 'H' => [28, [[1, 16]]]],
        3 => ['L' => [15, [[1, 55]]], 'M' => [26, [[1, 44]]], 'Q' => [18, [[2, 17]]], 'H' => [22, [[2, 13]]]],
        4 => ['L' => [20, [[1, 80]]], 'M' => [18, [[2, 32]]], 'Q' => [26, [[2, 24]]], 'H' => [16, [[4, 9]]]],
        5 => ['L' => [26, [[1, 108]]], 'M' => [24, [[2, 43]]], 'Q' => [18, [[2, 15], [2, 16]]], 'H' => [22, [[2, 11], [2, 12]]]],
        6 => ['L' => [18, [[2, 68]]], 'M' => [16, [[4, 27]]], 'Q' => [24, [[4, 19]]], 'H' => [28, [[4, 15]]]],
        7 => ['L' => [20, [[2, 78]]], 'M' => [18, [[4, 31]]], 'Q' => [18, [[2, 14], [4, 15]]], 'H' => [26, [[4, 13], [1, 14]]]],
        8 => ['L' => [24, [[2, 97]]], 'M' => [22, [[2, 38], [2, 39]]], 'Q' => [22, [[4, 18], [2, 19]]], 'H' => [26, [[4, 14], [2, 15]]]],
        9 => ['L' => [30, [[2, 116]]], 'M' => [22, [[3, 36], [2, 37]]], 'Q' => [20, [[4, 16], [4, 17]]], 'H' => [24, [[4, 12], [4, 13]]]],
        10 => ['L' => [18, [[2, 68], [2, 69]]], 'M' => [26, [[4, 43], [1, 44]]], 'Q' => [24, [[6, 19], [2, 20]]], 'H' => [28, [[6, 15], [2, 16]]]],
        11 => ['L' => [20, [[4, 81]]], 'M' => [30, [[1, 50], [4, 51]]], 'Q' => [28, [[4, 22], [4, 23]]], 'H' => [24, [[3, 12], [8, 13]]]],
        12 => ['L' => [24, [[2, 92], [2, 93]]], 'M' => [22, [[6, 36], [2, 37]]], 'Q' => [26, [[4, 20], [6, 21]]], 'H' => [28, [[7, 14], [4, 15]]]],
        13 => ['L' => [26, [[4, 107]]], 'M' => [22, [[8, 37], [1, 38]]], 'Q' => [24, [[8, 20], [4, 21]]], 'H' => [22, [[12, 11], [4, 12]]]],
        14 => ['L' => [30, [[3, 115], [1, 116]]], 'M' => [24, [[4, 40], [5, 41]]], 'Q' => [20, [[11, 16], [5, 17]]], 'H' => [24, [[11, 12], [5, 13]]]],
        15 => ['L' => [22, [[5, 87], [1, 88]]], 'M' => [24, [[5, 41], [5, 42]]], 'Q' => [30, [[5, 24], [7, 25]]], 'H' => [24, [[11, 12], [7, 13]]]],
        16 => ['L' => [24, [[5, 98], [1, 99]]], 'M' => [28, [[7, 45], [3, 46]]], 'Q' => [24, [[15, 19], [2, 20]]], 'H' => [30, [[3, 15], [13, 16]]]],
        17 => ['L' => [28, [[1, 107], [5, 108]]], 'M' => [28, [[10, 46], [1, 47]]], 'Q' => [28, [[1, 22], [15, 23]]], 'H' => [28, [[2, 14], [17, 15]]]],
        18 => ['L' => [30, [[5, 120], [1, 121]]], 'M' => [26, [[9, 43], [4, 44]]], 'Q' => [28, [[17, 22], [1, 23]]], 'H' => [28, [[2, 14], [19, 15]]]],
        19 => ['L' => [28, [[3, 113], [4, 114]]], 'M' => [26, [[3, 44], [11, 45]]], 'Q' => [26, [[17, 21], [4, 22]]], 'H' => [26, [[9, 13], [16, 14]]]],
        20 => ['L' => [28, [[3, 107], [5, 108]]], 'M' => [26, [[3, 41], [13, 42]]], 'Q' => [30, [[15, 24], [5, 25]]], 'H' => [28, [[15, 15], [10, 16]]]],
    ];

    /** Alignment pattern centre coordinates per version. */
    private const ALIGNMENT = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
        11 => [6, 30, 54], 12 => [6, 32, 58], 13 => [6, 34, 62], 14 => [6, 26, 46, 66],
        15 => [6, 26, 48, 70], 16 => [6, 26, 50, 74], 17 => [6, 30, 54, 78], 18 => [6, 30, 56, 82],
        19 => [6, 30, 58, 86], 20 => [6, 34, 62, 90],
    ];

    private const ECC_BITS = ['L' => 0b01, 'M' => 0b00, 'Q' => 0b11, 'H' => 0b10];

    /** @var array<int, int> */
    private static array $expTable = [];

    /** @var array<int, int> */
    private static array $logTable = [];

    /** @var array<int, array<int, int>> 1 = dark */
    private array $matrix = [];

    /** @var array<int, array<int, bool>> */
    private array $reserved = [];

    private int $size;

    private function __construct(
        private readonly string $data,
        private readonly int $version,
        private readonly string $level,
        private readonly int $mask
    ) {
        $this->size = 17 + 4 * $version;
        $this->build();
    }

    public static function encode(string $data, string $level = self::ECC_M, ?int $forceVersion = null, ?int $forceMask = null): self
    {
        if ($data === '') {
            throw new \InvalidArgumentException('QR payload must not be empty.');
        }

        $level = strtoupper($level);

        if (!isset(self::ECC_BITS[$level])) {
            throw new \InvalidArgumentException('Unknown error-correction level: ' . $level);
        }

        $version = $forceVersion ?? self::smallestVersion(strlen($data), $level);

        if ($version < 1 || $version > self::MAX_VERSION) {
            throw new \InvalidArgumentException('Supported QR versions are 1 to ' . self::MAX_VERSION . '.');
        }

        if (strlen($data) > self::byteCapacity($version, $level)) {
            throw new \InvalidArgumentException('Payload does not fit in QR version ' . $version . $level . '.');
        }

        if ($forceMask !== null) {
            if ($forceMask < 0 || $forceMask > 7) {
                throw new \InvalidArgumentException('Mask must be 0-7.');
            }

            return new self($data, $version, $level, $forceMask);
        }

        $best = null;
        $bestPenalty = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = new self($data, $version, $level, $mask);
            $penalty = $candidate->penalty();

            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $best = $candidate;
            }
        }

        /** @var self $best */
        return $best;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function level(): string
    {
        return $this->level;
    }

    public function mask(): int
    {
        return $this->mask;
    }

    public function size(): int
    {
        return $this->size;
    }

    /** @return array<int, array<int, int>> */
    public function matrix(): array
    {
        return $this->matrix;
    }

    public function isDark(int $row, int $col): bool
    {
        return ($this->matrix[$row][$col] ?? 0) === 1;
    }

    // ---------------------------------------------------------------- capacity

    public static function byteCapacity(int $version, string $level): int
    {
        [$ecPerBlock, $groups] = self::BLOCKS[$version][$level];
        $dataCodewords = 0;

        foreach ($groups as [$count, $size]) {
            $dataCodewords += $count * $size;
        }

        $headerBits = 4 + ($version >= 10 ? 16 : 8);

        return intdiv($dataCodewords * 8 - $headerBits, 8);
    }

    private static function smallestVersion(int $length, string $level): int
    {
        for ($version = 1; $version <= self::MAX_VERSION; $version++) {
            if ($length <= self::byteCapacity($version, $level)) {
                return $version;
            }
        }

        throw new \InvalidArgumentException(
            'Payload of ' . $length . ' bytes is larger than QR version ' . self::MAX_VERSION . ' at level ' . $level . '.'
        );
    }

    // ------------------------------------------------------------------- build

    private function build(): void
    {
        for ($row = 0; $row < $this->size; $row++) {
            $this->matrix[$row] = array_fill(0, $this->size, 0);
            $this->reserved[$row] = array_fill(0, $this->size, false);
        }

        $this->placeFinderPatterns();
        $this->placeSeparators();
        $this->placeAlignmentPatterns();
        $this->placeTimingPatterns();
        $this->reserveFormatAreas();
        $this->placeDarkModule();

        $this->placeData($this->finalCodewords());

        $this->applyMask();
        $this->placeFormatInformation();
        $this->placeVersionInformation();
    }

    private function set(int $row, int $col, int $value, bool $reserve = true): void
    {
        if ($row < 0 || $col < 0 || $row >= $this->size || $col >= $this->size) {
            return;
        }

        $this->matrix[$row][$col] = $value;

        if ($reserve) {
            $this->reserved[$row][$col] = true;
        }
    }

    private function placeFinderPatterns(): void
    {
        $origins = [[0, 0], [0, $this->size - 7], [$this->size - 7, 0]];

        foreach ($origins as [$originRow, $originCol]) {
            for ($row = 0; $row < 7; $row++) {
                for ($col = 0; $col < 7; $col++) {
                    $isBorder = $row === 0 || $row === 6 || $col === 0 || $col === 6;
                    $isCore = $row >= 2 && $row <= 4 && $col >= 2 && $col <= 4;
                    $this->set($originRow + $row, $originCol + $col, ($isBorder || $isCore) ? 1 : 0);
                }
            }
        }
    }

    private function placeSeparators(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->set(7, $i, 0);
            $this->set($i, 7, 0);

            $this->set(7, $this->size - 1 - $i, 0);
            $this->set($i, $this->size - 8, 0);

            $this->set($this->size - 8, $i, 0);
            $this->set($this->size - 1 - $i, 7, 0);
        }
    }

    private function placeAlignmentPatterns(): void
    {
        $centres = self::ALIGNMENT[$this->version];
        $count = count($centres);

        for ($i = 0; $i < $count; $i++) {
            for ($j = 0; $j < $count; $j++) {
                // Skip the three corners occupied by finder patterns.
                if (($i === 0 && $j === 0)
                    || ($i === 0 && $j === $count - 1)
                    || ($i === $count - 1 && $j === 0)) {
                    continue;
                }

                $centreRow = $centres[$i];
                $centreCol = $centres[$j];

                for ($row = -2; $row <= 2; $row++) {
                    for ($col = -2; $col <= 2; $col++) {
                        $dark = max(abs($row), abs($col)) !== 1 ? 1 : 0;
                        $this->set($centreRow + $row, $centreCol + $col, $dark);
                    }
                }
            }
        }
    }

    private function placeTimingPatterns(): void
    {
        for ($i = 8; $i < $this->size - 8; $i++) {
            $value = $i % 2 === 0 ? 1 : 0;
            $this->set(6, $i, $value);
            $this->set($i, 6, $value);
        }
    }

    private function placeDarkModule(): void
    {
        $this->set(4 * $this->version + 9, 8, 1);
    }

    private function reserveFormatAreas(): void
    {
        // Copy 1: row 8 and column 8 around the top-left finder. Timing modules
        // already placed there stay as they are.
        for ($i = 0; $i < 9; $i++) {
            if (!$this->reserved[8][$i]) {
                $this->set(8, $i, 0);
            }

            if (!$this->reserved[$i][8]) {
                $this->set($i, 8, 0);
            }
        }

        // Copy 2: eight modules at the right end of row 8 …
        for ($i = 0; $i < 8; $i++) {
            $this->set(8, $this->size - 1 - $i, 0);
        }

        // … and seven up column 8 from the bottom. The eighth module from the
        // bottom is the always-dark module, so it is deliberately excluded.
        for ($i = 0; $i < 7; $i++) {
            $this->set($this->size - 1 - $i, 8, 0);
        }

        if ($this->version >= 7) {
            for ($row = 0; $row < 6; $row++) {
                for ($col = 0; $col < 3; $col++) {
                    $this->set($row, $this->size - 11 + $col, 0);
                    $this->set($this->size - 11 + $col, $row, 0);
                }
            }
        }
    }

    // -------------------------------------------------------------- codewords

    /** @return array<int, int> */
    private function finalCodewords(): array
    {
        [$ecPerBlock, $groups] = self::BLOCKS[$this->version][$this->level];

        $bits = $this->dataBitStream();
        $dataCodewords = [];
        $length = strlen($bits);

        for ($i = 0; $i < $length; $i += 8) {
            $dataCodewords[] = bindec(substr($bits, $i, 8));
        }

        $blocks = [];
        $eccBlocks = [];
        $offset = 0;

        foreach ($groups as [$count, $size]) {
            for ($b = 0; $b < $count; $b++) {
                $block = array_slice($dataCodewords, $offset, $size);
                $offset += $size;
                $blocks[] = $block;
                $eccBlocks[] = self::reedSolomon($block, $ecPerBlock);
            }
        }

        $result = [];

        $maxData = 0;
        foreach ($blocks as $block) {
            $maxData = max($maxData, count($block));
        }

        for ($i = 0; $i < $maxData; $i++) {
            foreach ($blocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($eccBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    private function dataBitStream(): string
    {
        [, $groups] = self::BLOCKS[$this->version][$this->level];
        $dataCodewords = 0;

        foreach ($groups as [$count, $size]) {
            $dataCodewords += $count * $size;
        }

        $capacityBits = $dataCodewords * 8;
        $countBits = $this->version >= 10 ? 16 : 8;

        $bits = '0100'; // byte mode
        $bits .= str_pad(decbin(strlen($this->data)), $countBits, '0', STR_PAD_LEFT);

        foreach (str_split($this->data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        // Terminator: up to four zero bits.
        $bits .= str_repeat('0', min(4, $capacityBits - strlen($bits)));

        // Pad to a byte boundary.
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - strlen($bits) % 8);
        }

        // Alternating pad codewords until the capacity is filled.
        $pad = ['11101100', '00010001'];
        $index = 0;

        while (strlen($bits) < $capacityBits) {
            $bits .= $pad[$index % 2];
            $index++;
        }

        return $bits;
    }

    /**
     * @param array<int, int> $data
     * @return array<int, int>
     */
    public static function reedSolomon(array $data, int $ecCount): array
    {
        self::initTables();

        $generator = self::generatorPolynomial($ecCount);
        $remainder = array_merge(array_values($data), array_fill(0, $ecCount, 0));
        $dataLength = count($data);

        for ($i = 0; $i < $dataLength; $i++) {
            $factor = $remainder[$i];

            if ($factor === 0) {
                continue;
            }

            $logFactor = self::$logTable[$factor];

            for ($j = 0; $j <= $ecCount; $j++) {
                $remainder[$i + $j] ^= self::$expTable[($logFactor + $generator[$j]) % 255];
            }
        }

        return array_slice($remainder, $dataLength, $ecCount);
    }

    /** @return array<int, int> exponents of the generator polynomial */
    private static function generatorPolynomial(int $degree): array
    {
        self::initTables();

        // Coefficients as GF(256) values, highest power first: start with "1".
        $coefficients = [1];

        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($coefficients) + 1, 0);
            $alpha = self::$expTable[$i];

            foreach ($coefficients as $index => $coefficient) {
                $next[$index] ^= $coefficient;                              // × x
                $next[$index + 1] ^= self::gfMultiply($coefficient, $alpha); // × α^i
            }

            $coefficients = $next;
        }

        return array_map(
            static fn (int $value): int => self::$logTable[$value],
            $coefficients
        );
    }

    private static function gfMultiply(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return self::$expTable[(self::$logTable[$a] + self::$logTable[$b]) % 255];
    }

    private static function initTables(): void
    {
        if (self::$expTable !== []) {
            return;
        }

        $value = 1;

        for ($i = 0; $i < 255; $i++) {
            self::$expTable[$i] = $value;
            self::$logTable[$value] = $i;

            $value <<= 1;

            if ($value & 0x100) {
                $value ^= 0x11D; // primitive polynomial x^8+x^4+x^3+x^2+1
            }
        }

        self::$expTable[255] = self::$expTable[0];
    }

    // ------------------------------------------------------------ module flow

    /** @param array<int, int> $codewords */
    private function placeData(array $codewords): void
    {
        $bits = '';

        foreach ($codewords as $codeword) {
            $bits .= str_pad(decbin($codeword), 8, '0', STR_PAD_LEFT);
        }

        $index = 0;
        $length = strlen($bits);
        $upward = true;

        for ($right = $this->size - 1; $right > 0; $right -= 2) {
            if ($right === 6) {
                $right = 5; // skip the vertical timing column
            }

            for ($step = 0; $step < $this->size; $step++) {
                $row = $upward ? $this->size - 1 - $step : $step;

                foreach ([$right, $right - 1] as $col) {
                    if ($this->reserved[$row][$col]) {
                        continue;
                    }

                    $bit = $index < $length ? (int) $bits[$index] : 0;
                    $index++;

                    $this->matrix[$row][$col] = $bit;
                }
            }

            $upward = !$upward;
        }
    }

    private function applyMask(): void
    {
        for ($row = 0; $row < $this->size; $row++) {
            for ($col = 0; $col < $this->size; $col++) {
                if ($this->reserved[$row][$col]) {
                    continue;
                }

                if (self::maskCondition($this->mask, $row, $col)) {
                    $this->matrix[$row][$col] ^= 1;
                }
            }
        }
    }

    public static function maskCondition(int $mask, int $row, int $col): bool
    {
        return match ($mask) {
            0 => ($row + $col) % 2 === 0,
            1 => $row % 2 === 0,
            2 => $col % 3 === 0,
            3 => ($row + $col) % 3 === 0,
            4 => (intdiv($row, 2) + intdiv($col, 3)) % 2 === 0,
            5 => ($row * $col) % 2 + ($row * $col) % 3 === 0,
            6 => ((($row * $col) % 2) + (($row * $col) % 3)) % 2 === 0,
            7 => ((($row + $col) % 2) + (($row * $col) % 3)) % 2 === 0,
            default => throw new \InvalidArgumentException('Mask must be 0-7.'),
        };
    }

    private function placeFormatInformation(): void
    {
        $bits = self::formatBits($this->level, $this->mask);

        // $i counts from the least significant bit, i.e. the LAST character of
        // the 15-bit format string as it is written in the specification.
        for ($i = 0; $i < 15; $i++) {
            $bit = ($bits >> $i) & 1;

            // Copy 1 — down the left of the top-right area, then along row 8.
            if ($i < 6) {
                $this->matrix[$i][8] = $bit;
            } elseif ($i === 6) {
                $this->matrix[7][8] = $bit;      // row 6 is the timing pattern
            } elseif ($i === 7) {
                $this->matrix[8][8] = $bit;
            } elseif ($i === 8) {
                $this->matrix[8][7] = $bit;
            } else {
                $this->matrix[8][14 - $i] = $bit;
            }

            // Copy 2 — right end of row 8, then up column 8 from the bottom.
            if ($i < 8) {
                $this->matrix[8][$this->size - 1 - $i] = $bit;
            } else {
                $this->matrix[$this->size - 15 + $i][8] = $bit;
            }
        }
    }

    public static function formatBits(string $level, int $mask): int
    {
        $data = (self::ECC_BITS[$level] << 3) | $mask;
        $value = $data << 10;

        for ($i = 14; $i >= 10; $i--) {
            if (($value >> $i) & 1) {
                $value ^= 0x537 << ($i - 10);
            }
        }

        return (($data << 10) | $value) ^ 0x5412;
    }

    private function placeVersionInformation(): void
    {
        if ($this->version < 7) {
            return;
        }

        $bits = self::versionBits($this->version);

        for ($i = 0; $i < 18; $i++) {
            $bit = ($bits >> $i) & 1;
            $row = intdiv($i, 3);
            $col = $i % 3;

            $this->matrix[$row][$this->size - 11 + $col] = $bit;
            $this->matrix[$this->size - 11 + $col][$row] = $bit;
        }
    }

    public static function versionBits(int $version): int
    {
        $value = $version << 12;

        for ($i = 17; $i >= 12; $i--) {
            if (($value >> $i) & 1) {
                $value ^= 0x1F25 << ($i - 12);
            }
        }

        return ($version << 12) | $value;
    }

    // ----------------------------------------------------------------- scoring

    private function penalty(): int
    {
        return $this->penaltyRuns()
            + $this->penaltyBlocks()
            + $this->penaltyFinderLike()
            + $this->penaltyBalance();
    }

    private function penaltyRuns(): int
    {
        $score = 0;

        for ($pass = 0; $pass < 2; $pass++) {
            for ($a = 0; $a < $this->size; $a++) {
                $runValue = -1;
                $runLength = 0;

                for ($b = 0; $b < $this->size; $b++) {
                    $value = $pass === 0 ? $this->matrix[$a][$b] : $this->matrix[$b][$a];

                    if ($value === $runValue) {
                        $runLength++;
                    } else {
                        if ($runLength >= 5) {
                            $score += 3 + ($runLength - 5);
                        }

                        $runValue = $value;
                        $runLength = 1;
                    }
                }

                if ($runLength >= 5) {
                    $score += 3 + ($runLength - 5);
                }
            }
        }

        return $score;
    }

    private function penaltyBlocks(): int
    {
        $score = 0;

        for ($row = 0; $row < $this->size - 1; $row++) {
            for ($col = 0; $col < $this->size - 1; $col++) {
                $value = $this->matrix[$row][$col];

                if ($value === $this->matrix[$row][$col + 1]
                    && $value === $this->matrix[$row + 1][$col]
                    && $value === $this->matrix[$row + 1][$col + 1]) {
                    $score += 3;
                }
            }
        }

        return $score;
    }

    private function penaltyFinderLike(): int
    {
        $patternA = [1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0];
        $patternB = [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1];
        $score = 0;

        for ($row = 0; $row < $this->size; $row++) {
            for ($col = 0; $col <= $this->size - 11; $col++) {
                $horizontal = [];
                $vertical = [];

                for ($k = 0; $k < 11; $k++) {
                    $horizontal[] = $this->matrix[$row][$col + $k];
                    $vertical[] = $this->matrix[$col + $k][$row];
                }

                if ($horizontal === $patternA || $horizontal === $patternB) {
                    $score += 40;
                }

                if ($vertical === $patternA || $vertical === $patternB) {
                    $score += 40;
                }
            }
        }

        return $score;
    }

    private function penaltyBalance(): int
    {
        $dark = 0;
        $total = $this->size * $this->size;

        foreach ($this->matrix as $row) {
            $dark += array_sum($row);
        }

        $percent = ($dark * 100) / $total;
        $deviation = (int) (abs($percent - 50) / 5);

        return $deviation * 10;
    }

    // ------------------------------------------------------------------ output

    public function toSvg(int $moduleSize = 8, int $quietZone = 4, string $dark = '#0f172a', string $light = '#ffffff'): string
    {
        $dimension = ($this->size + $quietZone * 2) * $moduleSize;
        $paths = [];

        for ($row = 0; $row < $this->size; $row++) {
            $col = 0;

            while ($col < $this->size) {
                if ($this->matrix[$row][$col] !== 1) {
                    $col++;

                    continue;
                }

                $runStart = $col;

                while ($col < $this->size && $this->matrix[$row][$col] === 1) {
                    $col++;
                }

                $x = ($runStart + $quietZone) * $moduleSize;
                $y = ($row + $quietZone) * $moduleSize;
                $width = ($col - $runStart) * $moduleSize;

                $paths[] = 'M' . $x . ' ' . $y . 'h' . $width . 'v' . $moduleSize . 'h-' . $width . 'z';
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%1$d" viewBox="0 0 %1$d %1$d" shape-rendering="crispEdges" role="img" aria-label="UPI payment QR code">'
            . '<rect width="%1$d" height="%1$d" fill="%2$s"/>'
            . '<path fill="%3$s" d="%4$s"/>'
            . '</svg>',
            $dimension,
            htmlspecialchars($light, ENT_QUOTES),
            htmlspecialchars($dark, ENT_QUOTES),
            implode('', $paths)
        );
    }

    public function toPng(int $moduleSize = 8, int $quietZone = 4): string
    {
        if (!function_exists('imagecreatetruecolor')) {
            throw new \RuntimeException('PNG output needs the GD extension. Use toSvg() instead.');
        }

        $dimension = ($this->size + $quietZone * 2) * $moduleSize;
        $image = imagecreatetruecolor($dimension, $dimension);

        $white = (int) imagecolorallocate($image, 255, 255, 255);
        $black = (int) imagecolorallocate($image, 15, 23, 42);

        imagefilledrectangle($image, 0, 0, $dimension, $dimension, $white);

        for ($row = 0; $row < $this->size; $row++) {
            for ($col = 0; $col < $this->size; $col++) {
                if ($this->matrix[$row][$col] !== 1) {
                    continue;
                }

                $x = ($col + $quietZone) * $moduleSize;
                $y = ($row + $quietZone) * $moduleSize;

                imagefilledrectangle($image, $x, $y, $x + $moduleSize - 1, $y + $moduleSize - 1, $black);
            }
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return $png;
    }

    public function toDataUri(int $moduleSize = 8, int $quietZone = 4): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode($this->toSvg($moduleSize, $quietZone));
    }

    /** Debug helper used by the test suite. */
    public function toText(string $dark = '██', string $light = '  '): string
    {
        $lines = [];

        foreach ($this->matrix as $row) {
            $line = '';

            foreach ($row as $value) {
                $line .= $value === 1 ? $dark : $light;
            }

            $lines[] = $line;
        }

        return implode("\n", $lines);
    }
}
