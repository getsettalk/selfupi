<?php

declare(strict_types=1);

namespace SelfUpi\Support;

/**
 * Inline SVG icons.
 *
 * SelfUPI uses no emoji and no icon font: emoji render differently on every
 * platform, ignore the current text colour, and read badly to screen readers.
 * These are plain stroked paths that inherit `currentColor` and scale with the
 * surrounding text.
 *
 * Usage:  <?= Icon::svg('wallet') ?>  or  Icon::svg('check', 20, 'is-success')
 */
final class Icon
{
    /** @var array<string, string> name => inner SVG markup on a 24×24 grid */
    private const PATHS = [
        // --- navigation -----------------------------------------------------
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'passbook' => '<path d="M4 4.5A1.5 1.5 0 0 1 5.5 3H18a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5.5A1.5 1.5 0 0 1 4 19.5z"/><path d="M4 7.5h3M8 8h8M8 12h8M8 16h5"/>',
        'plus-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 8.5v7M8.5 12h7"/>',
        'settings' => '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2.2"/><circle cx="10" cy="17" r="2.2"/>',
        'key' => '<circle cx="7.5" cy="15.5" r="3.5"/><path d="M10 13 20 3M17.5 5.5l2.5 2.5M15 8l2 2"/>',
        'shield' => '<path d="M12 3l7 3v5.5c0 4.3-2.9 8.2-7 9.5-4.1-1.3-7-5.2-7-9.5V6z"/><path d="M9.5 12l1.8 1.8 3.4-3.6"/>',
        'book' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H19a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H6.5A2.5 2.5 0 0 0 4 20.5z"/><path d="M4 18.5A2.5 2.5 0 0 1 6.5 16H20"/>',
        'users' => '<circle cx="9" cy="8" r="3.2"/><path d="M3.5 19.5a5.5 5.5 0 0 1 11 0"/><path d="M16 5.6a3.2 3.2 0 0 1 0 4.8M17.5 15.2a5.5 5.5 0 0 1 3 4.3"/>',
        'rupee' => '<path d="M7 4h10M7 8.5h10M16 4c0 3.6-2.9 4.5-5.5 4.5H7l8 11"/>',
        'exchange' => '<path d="M4 8h13l-3-3M20 16H7l3 3"/>',
        'history' => '<path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3 4.5V9h4.5"/><path d="M12 7.5V12l3 2"/>',
        'server' => '<rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01"/>',

        // --- status ---------------------------------------------------------
        'check' => '<path d="M5 12.5l4.5 4.5L19 7"/>',
        'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="M8.5 12.2l2.4 2.4 4.6-5"/>',
        'x-circle' => '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>',
        'alert' => '<path d="M12 4.5 21 19.5H3z"/><path d="M12 10v4M12 17h.01"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.2 1.9"/>',
        'hourglass' => '<path d="M7 3h10M7 21h10"/><path d="M8 3v3.2c0 2 4 3.6 4 5.8 0 2.2-4 3.8-4 5.8V21M16 3v3.2c0 2-4 3.6-4 5.8 0 2.2 4 3.8 4 5.8V21"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',

        // --- actions --------------------------------------------------------
        'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5.5 15H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v.5"/>',
        'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M10.6 6.2A8.6 8.6 0 0 1 12 6c6 0 9.5 6 9.5 6a16 16 0 0 1-2.5 3.1M6.2 7.9A15.6 15.6 0 0 0 2.5 12S6 18 12 18a8.9 8.9 0 0 0 3.6-.7"/><path d="M10 10a2.8 2.8 0 0 0 4 4M3 3l18 18"/>',
        'download' => '<path d="M12 4v10M8 10.5l4 4 4-4"/><path d="M4.5 18.5h15"/>',
        'external' => '<path d="M14 4h6v6"/><path d="M20 4l-8.5 8.5"/><path d="M18 14.5V19a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h4.5"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4 4"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-13.7-5.3L4 8"/><path d="M4 4v4h4"/><path d="M4 13a8 8 0 0 0 13.7 5.3L20 16"/><path d="M20 20v-4h-4"/>',
        'logout' => '<path d="M10 4H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h4"/><path d="M15 8l4 4-4 4M19 12H9"/>',
        'arrow-right' => '<path d="M4 12h15M13.5 6.5 20 12l-6.5 5.5"/>',
        'chevron-right' => '<path d="M9 5l7 7-7 7"/>',
        'chevron-left' => '<path d="M15 5l-7 7 7 7"/>',
        'chevron-down' => '<path d="M5 9l7 7 7-7"/>',
        'upload' => '<path d="M12 16V6M8 9.5l4-4 4 4"/><path d="M4.5 18.5h15"/>',

        // --- product --------------------------------------------------------
        'qr' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><path d="M13.5 13.5h3v3h-3zM17.5 17.5h3v3h-3zM13.5 20.5h1M20.5 13.5h.01"/>',
        'wallet' => '<path d="M3.5 7.5A2.5 2.5 0 0 1 6 5h11a1 1 0 0 1 1 1v1.5"/><rect x="3.5" y="7.5" width="17" height="12" rx="2.5"/><path d="M16.5 13.5h.01"/>',
        'webhook' => '<circle cx="7" cy="17" r="3"/><circle cx="17" cy="17" r="3"/><circle cx="12" cy="6" r="3"/><path d="M9.6 7.8 7.8 14M14.4 7.8 16.2 14M10 17h4"/>',
        'window' => '<rect x="3" y="4" width="18" height="16" rx="2.5"/><path d="M3 9h18M6.5 6.5h.01M9 6.5h.01"/>',
        'puzzle' => '<path d="M10 4.5a1.8 1.8 0 0 1 3.6 0V6H17a1 1 0 0 1 1 1v3.4h1.5a1.8 1.8 0 0 1 0 3.6H18V18a1 1 0 0 1-1 1h-3.4v-1.5a1.8 1.8 0 0 0-3.6 0V19H7a1 1 0 0 1-1-1v-3.4H4.5a1.8 1.8 0 0 1 0-3.6H6V7a1 1 0 0 1 1-1h3z"/>',
        'package' => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/>',
        'bank' => '<path d="M3.5 9.5 12 4l8.5 5.5"/><path d="M5.5 10v8M9.5 10v8M14.5 10v8M18.5 10v8"/><path d="M3 20.5h18"/>',
        'link' => '<path d="M10.5 13.5a4 4 0 0 0 5.7 0l2.5-2.5a4 4 0 0 0-5.7-5.7l-1.4 1.4"/><path d="M13.5 10.5a4 4 0 0 0-5.7 0l-2.5 2.5a4 4 0 0 0 5.7 5.7l1.4-1.4"/>',
        'phone' => '<rect x="6.5" y="2.5" width="11" height="19" rx="2.5"/><path d="M10.5 18.5h3"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.2 5.2l1.4 1.4M17.4 17.4l1.4 1.4M18.8 5.2l-1.4 1.4M6.6 17.4l-1.4 1.4"/>',
        'moon' => '<path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5z"/>',
    ];

    public static function svg(string $name, int $size = 20, string $class = ''): string
    {
        $inner = self::PATHS[$name] ?? self::PATHS['info'];

        return sprintf(
            '<svg class="icon%s" width="%d" height="%d" viewBox="0 0 24 24" fill="none" '
            . 'stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" '
            . 'aria-hidden="true" focusable="false">%s</svg>',
            $class === '' ? '' : ' ' . htmlspecialchars($class, ENT_QUOTES),
            $size,
            $size,
            $inner
        );
    }

    public static function exists(string $name): bool
    {
        return isset(self::PATHS[$name]);
    }

    /** @return array<int, string> */
    public static function names(): array
    {
        return array_keys(self::PATHS);
    }
}
