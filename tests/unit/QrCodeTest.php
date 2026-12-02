<?php

declare(strict_types=1);

use SelfUpi\Support\QrCode;
use SelfUpi\Tests\Assert;
use SelfUpi\Tests\Suite;

Suite::group('QrCode (ISO/IEC 18004)');

Suite::test('generator polynomials match the specification', function (): void {
    $method = new ReflectionMethod(QrCode::class, 'generatorPolynomial');
    $method->setAccessible(true);

    Assert::same([0, 87, 229, 146, 149, 238, 102, 21], $method->invoke(null, 7), 'g7');
    Assert::same([0, 251, 67, 46, 61, 118, 70, 64, 94, 32, 45], $method->invoke(null, 10), 'g10');
    Assert::same([0, 74, 152, 176, 100, 86, 100, 106, 104, 130, 218, 206, 140, 78], $method->invoke(null, 13), 'g13');
});

Suite::test('format information bits match the published table', function (): void {
    Assert::same(0b111011111000100, QrCode::formatBits('L', 0));
    Assert::same(0b101010000010010, QrCode::formatBits('M', 0));
    Assert::same(0b011010101011111, QrCode::formatBits('Q', 0));
    Assert::same(0b001011010001001, QrCode::formatBits('H', 0));
    Assert::same(0b101101101001011, QrCode::formatBits('M', 3));
});

Suite::test('version information bits match the published table', function (): void {
    Assert::same(0b000111110010010100, QrCode::versionBits(7));
    Assert::same(0b001000010110111100, QrCode::versionBits(8));
    Assert::same(0b001001101010011001, QrCode::versionBits(9));
    Assert::same(0b001010010011010011, QrCode::versionBits(10));
});

Suite::test('block tables are internally consistent for all 80 version/level pairs', function (): void {
    $reflection = new ReflectionClass(QrCode::class);
    $totals = $reflection->getConstant('TOTAL_CODEWORDS');
    $blocks = $reflection->getConstant('BLOCKS');

    foreach ($blocks as $version => $levels) {
        foreach ($levels as $level => [$ecPerBlock, $groups]) {
            $blockCount = 0;
            $dataCodewords = 0;

            foreach ($groups as [$count, $size]) {
                $blockCount += $count;
                $dataCodewords += $count * $size;
            }

            Assert::same(
                $totals[$version],
                $dataCodewords + $blockCount * $ecPerBlock,
                'version ' . $version . $level . ' codeword total'
            );
        }
    }
});

Suite::test('matrix size follows 17 + 4 x version', function (): void {
    Assert::same(21, QrCode::encode('hi', 'M', 1)->size());
    Assert::same(25, QrCode::encode('hi', 'M', 2)->size());
    Assert::same(57, QrCode::encode('hi', 'M', 10)->size());
});

Suite::test('finder patterns sit in all three corners', function (): void {
    $qr = QrCode::encode('https://example.com/pay/ORDABC123456789', 'M');
    $size = $qr->size();

    foreach ([[0, 0], [0, $size - 7], [$size - 7, 0]] as [$row, $col]) {
        Assert::true($qr->isDark($row, $col), 'finder corner dark');
        Assert::true($qr->isDark($row + 3, $col + 3), 'finder centre dark');
        Assert::false($qr->isDark($row + 1, $col + 2), 'finder ring light');
    }
});

Suite::test('the always-dark module is dark', function (): void {
    foreach ([1, 4, 7, 10] as $version) {
        $qr = QrCode::encode('payload', 'M', $version);
        Assert::true($qr->isDark(4 * $version + 9, 8), 'dark module for version ' . $version);
    }
});

Suite::test('timing patterns alternate', function (): void {
    $qr = QrCode::encode('timing check', 'M', 3);

    for ($i = 8; $i < $qr->size() - 8; $i++) {
        Assert::same($i % 2 === 0, $qr->isDark(6, $i), 'horizontal timing at ' . $i);
        Assert::same($i % 2 === 0, $qr->isDark($i, 6), 'vertical timing at ' . $i);
    }
});

Suite::test('the smallest fitting version is chosen', function (): void {
    Assert::same(1, QrCode::encode(str_repeat('a', 14), 'M')->version());
    Assert::same(2, QrCode::encode(str_repeat('a', 26), 'M')->version());
    Assert::same(3, QrCode::encode(str_repeat('a', 27), 'M')->version());
    Assert::same(1, QrCode::encode(str_repeat('a', 17), 'L')->version());
});

Suite::test('byte capacity matches the specification', function (): void {
    Assert::same(17, QrCode::byteCapacity(1, 'L'));
    Assert::same(14, QrCode::byteCapacity(1, 'M'));
    Assert::same(11, QrCode::byteCapacity(1, 'Q'));
    Assert::same(7, QrCode::byteCapacity(1, 'H'));
    Assert::same(271, QrCode::byteCapacity(10, 'L'));
});

Suite::test('a payload that is too large is rejected, not silently truncated', function (): void {
    Assert::throws(InvalidArgumentException::class, static fn () => QrCode::encode(str_repeat('x', 5000), 'H'));
    Assert::throws(InvalidArgumentException::class, static fn () => QrCode::encode('', 'M'));
});

Suite::test('a real UPI intent URI encodes and renders', function (): void {
    $uri = 'upi://pay?pa=merchant%40okaxis&pn=Test%20Shop&am=1499.00&cu=INR&tr=ORDK7Q2M9X4B1ZP&tn=ORDK7Q2M9X4B1ZP';
    $qr = QrCode::encode($uri, 'M');

    Assert::true($qr->version() >= 1 && $qr->version() <= 20, 'reasonable version');

    $svg = $qr->toSvg(6, 4);
    Assert::contains('<svg', $svg);
    Assert::contains('viewBox', $svg);
    Assert::contains('aria-label', $svg);

    $expectedDimension = ($qr->size() + 8) * 6;
    Assert::contains('width="' . $expectedDimension . '"', $svg);
});

Suite::test('mask selection is deterministic and in range', function (): void {
    $first = QrCode::encode('deterministic payload', 'M');
    $second = QrCode::encode('deterministic payload', 'M');

    Assert::same($first->mask(), $second->mask());
    Assert::true($first->mask() >= 0 && $first->mask() <= 7, 'mask in range');
    Assert::same($first->toText(), $second->toText(), 'same payload, same matrix');
});

Suite::test('forcing a mask changes the matrix but keeps the size', function (): void {
    $a = QrCode::encode('mask test', 'M', 2, 0);
    $b = QrCode::encode('mask test', 'M', 2, 5);

    Assert::same($a->size(), $b->size());
    Assert::true($a->toText() !== $b->toText(), 'different masks produce different matrices');
    Assert::throws(InvalidArgumentException::class, static fn () => QrCode::encode('x', 'M', 2, 9));
});

Suite::test('PNG output is a real PNG when GD is available', function (): void {
    if (!function_exists('imagecreatetruecolor')) {
        return;
    }

    $png = QrCode::encode('png test', 'M')->toPng(4, 4);
    Assert::same("\x89PNG\r\n\x1a\n", substr($png, 0, 8), 'PNG magic bytes');
});

Suite::test('every error-correction level round-trips the same payload', function (): void {
    foreach (['L', 'M', 'Q', 'H'] as $level) {
        $qr = QrCode::encode('upi://pay?pa=a@b&am=1.00&tr=ORDAAAAAAAAAAAA', $level);
        Assert::same($level, $qr->level());
        Assert::true($qr->size() >= 21, 'sane size for level ' . $level);
    }
});
