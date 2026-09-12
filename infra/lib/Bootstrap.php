<?php
/**
 * Optional WordPress bootstrap for infra CLI (never used on front-end requests).
 */
final class HwInfra_Bootstrap {
    private static bool $loaded = false;

    public static function root(): string {
        return dirname(__DIR__, 2);
    }

    public static function themeDir(): string {
        return self::root() . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'themes' . DIRECTORY_SEPARATOR . 'kadence-child';
    }

    public static function reportsDir(): string {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'reports';
    }

    public static function config(): array {
        $example = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'urls.local.json.example';
        $local = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'urls.local.json';
        $path = is_readable($local) ? $local : $example;
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? $data : [];
    }

    public static function loadWordPress(): bool {
        if (self::$loaded) {
            return true;
        }
        $wp_load = self::root() . DIRECTORY_SEPARATOR . 'wp-load.php';
        if (!is_readable($wp_load)) {
            return false;
        }
        // Avoid theme/plugin fatals taking down the CLI silently.
        try {
            require $wp_load;
            self::$loaded = true;
            return true;
        } catch (Throwable $e) {
            fwrite(STDERR, 'wp-load failed: ' . $e->getMessage() . "\n");
            return false;
        }
    }
}
