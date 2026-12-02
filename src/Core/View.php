<?php

declare(strict_types=1);

namespace SelfUpi\Core;

/**
 * Plain PHP templates. Every value printed through `e()` is escaped; templates
 * never echo raw user input.
 */
final class View
{
    /** @var array<string, mixed> */
    private static array $shared = [];

    private static string $basePath = '';

    public static function setBasePath(string $path): void
    {
        self::$basePath = rtrim($path, '/');
    }

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    /** @param array<string, mixed> $data */
    public static function render(string $template, array $data = []): string
    {
        $file = self::$basePath . '/' . str_replace('.', '/', $template) . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException('View not found: ' . $template);
        }

        $data = array_merge(self::$shared, $data);

        $render = static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();

            try {
                include $__file;
            } catch (\Throwable $e) {
                ob_end_clean();

                throw $e;
            }

            return (string) ob_get_clean();
        };

        return $render($file, $data);
    }

    /**
     * Renders a template inside a layout. The template decides its layout by
     * returning content; `$layout` wraps it with `$slot`.
     *
     * @param array<string, mixed> $data
     */
    public static function page(string $template, array $data = [], string $layout = 'layouts.app'): string
    {
        $content = self::render($template, $data);

        return self::render($layout, array_merge($data, ['slot' => $content]));
    }

    public static function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value) || is_object($value)) {
            return htmlspecialchars((string) json_encode($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
