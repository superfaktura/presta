<?php

declare(strict_types=1);

if ('cli' !== PHP_SAPI) {
    exit(1);
}

if (!class_exists(ZipArchive::class)) {
    throw new RuntimeException('Building the module requires the PHP zip extension.');
}

$root = dirname(__DIR__);
$module = $root . '/superfaktura';
$config = simplexml_load_file($module . '/config.xml', SimpleXMLElement::class, LIBXML_NONET);

if (false === $config) {
    throw new RuntimeException('Unable to read the module version.');
}

$version = (string) $config->version;

if (1 !== preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $version)) {
    throw new RuntimeException('The module version must have three numeric components.');
}

$outputDirectory = $root . '/dist';

if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0775, true)) {
    throw new RuntimeException('Unable to create the build directory.');
}

$archive = $outputDirectory . '/superfaktura-' . $version . '.zip';
$zip = new ZipArchive();

if (true !== $zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
    throw new RuntimeException('Unable to create the module archive.');
}

$files = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
    $module,
    FilesystemIterator::SKIP_DOTS,
)) as $file) {
    if ($file instanceof SplFileInfo && $file->isFile()) {
        $files[] = $file->getPathname();
    }
}

sort($files);

try {
    foreach ($files as $file) {
        $name = 'superfaktura/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($module) + 1));

        if (!$zip->addFile($file, $name)) {
            throw new RuntimeException('Unable to add a module file to the archive.');
        }
    }

    if (!$zip->addFile($root . '/README.md', 'superfaktura/README.md')) {
        throw new RuntimeException('Unable to add the installation documentation.');
    }
} finally {
    if (!$zip->close()) {
        throw new RuntimeException('Unable to finish the module archive.');
    }
}

printf("Built %s (%d module files plus README).\n", $archive, count($files));
