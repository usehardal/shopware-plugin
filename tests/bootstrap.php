<?php declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'Hardal\\Analytics\\Tests\\' => __DIR__ . '/php/',
        'Hardal\\Analytics\\' => dirname(__DIR__) . '/src/',
    ];

    foreach ($prefixes as $prefix => $dir) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }

        $relative = substr($class, strlen($prefix));
        $path = $dir . str_replace('\\', '/', $relative) . '.php';
        if (is_file($path)) {
            require $path;
        }

        return;
    }
});
