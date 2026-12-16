<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    /** @var array<string, mixed> */
    private static array $shared = [];

    /** @param array<string, mixed> $data */
    public static function share(array $data): void
    {
        self::$shared = array_merge(self::$shared, $data);
    }

    /** @param array<string, mixed> $data */
    public static function render(string $template, array $data = [], ?string $layout = null): string
    {
        $content = self::renderPartial($template, array_merge(self::$shared, $data));

        if ($layout === null) {
            return $content;
        }

        $layoutData = array_merge(self::$shared, $data, ['content' => $content]);
        return self::renderPartial($layout, $layoutData);
    }

    /** @param array<string, mixed> $data */
    public static function renderPartial(string $template, array $data = []): string
    {
        $path = dirname(__DIR__) . '/Views/' . str_replace('.', '/', $template) . '.php';

        if (!is_file($path)) {
            throw new RuntimeException('Template tidak ditemukan: ' . $template);
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $path;
        return (string) ob_get_clean();
    }

    public static function errorPage(int $status, string $title, string $message): string
    {
        return self::renderPartial('errors/error', [
            'status' => $status,
            'title' => $title,
            'message' => $message,
            'appName' => self::appName(),
        ]);
    }

    public static function appName(): string
    {
        $settings = self::$shared['settings'] ?? [];
        if (is_array($settings) && !empty($settings['nama_web'])) {
            return (string) $settings['nama_web'];
        }

        return (string) Config::get('app.name', 'KMM');
    }
}
