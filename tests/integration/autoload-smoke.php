<?php

declare(strict_types=1);

// Run from the repository root: php tests/integration/autoload-smoke.php
// This checks module packaging without booting PrestaShop or making API calls.

$moduleRoot = dirname(__DIR__, 2) . '/superfaktura';
$sourceRoot = $moduleRoot . '/src/';
$failures = [];
$parsed = 0;
$loaded = 0;

set_error_handler(static function (int $severity, string $message, string $file, int $line): void {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

require $moduleRoot . '/autoload.php';

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
    $moduleRoot,
    FilesystemIterator::SKIP_DOTS,
)) as $file) {
    if (!$file->isFile() || 'php' !== $file->getExtension()) {
        continue;
    }

    $path = $file->getPathname();

    try {
        token_get_all(file_get_contents($path), TOKEN_PARSE);
        $parsed++;

        if (0 !== strpos($path, $sourceRoot)) {
            continue;
        }

        $class = 'SuperFaktura\\PrestaShop\\' . str_replace(
            '/',
            '\\',
            substr($path, strlen($sourceRoot), -4),
        );

        if (!class_exists($class) && !interface_exists($class) && !trait_exists($class)) {
            throw new RuntimeException('Declaration cannot be autoloaded: ' . $class);
        }

        $loaded++;
    } catch (Throwable $exception) {
        $failures[] = $path . ': ' . $exception->getMessage();
    }
}

foreach (['configuration.php', 'order-peppol.php'] as $template) {
    $path = $moduleRoot . '/views/templates/admin/' . $template;

    if (!is_file($path)) {
        $failures[] = 'Missing admin template: ' . $path;
    }
}

restore_error_handler();

foreach ($failures as $failure) {
    fwrite(STDERR, $failure . PHP_EOL);
}

printf(
    "%d PHP files parsed; %d declarations autoloaded; %d failures (PHP %s).\n",
    $parsed,
    $loaded,
    count($failures),
    PHP_VERSION,
);

exit([] === $failures ? 0 : 1);
