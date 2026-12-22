<?php

declare(strict_types=1);

namespace App\Http;

use RuntimeException;

final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $viewPath = BASE_PATH . '/resources/views/' . ltrim($template, '/') . '.php';
        if (!is_file($viewPath)) {
            throw new RuntimeException("View not found: {$template}");
        }

        $data['flashes'] = self::consumeFlashes();

        $content = self::capture($viewPath, $data);

        if ($layout === null) {
            return $content;
        }

        $layoutPath = BASE_PATH . '/resources/views/' . ltrim($layout, '/') . '.php';
        if (!is_file($layoutPath)) {
            throw new RuntimeException("Layout not found: {$layout}");
        }

        $data['content'] = $content;
        return self::capture($layoutPath, $data);
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['__flashes'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type:string,message:string}> */
    public static function consumeFlashes(): array
    {
        $flashes = $_SESSION['__flashes'] ?? [];
        unset($_SESSION['__flashes']);
        return is_array($flashes) ? $flashes : [];
    }

    private static function capture(string $file, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }
}
