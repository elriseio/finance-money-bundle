<?php

/**
 * Build-time script that converts the editable
 * `catalogue.source.json` into the immutable `catalogue.json`
 * shipped with the bundle.
 *
 * The output is stable for a given input:
 *   - entries are sorted by `code` ascending,
 *   - the `catalogue_version` is derived from a SHA-256 of the
 *     canonical entries, ensuring the version is content-addressed
 *     and never 0,
 *   - the output JSON is pretty-printed with a trailing newline.
 *
 * Invoked through `composer catalogue:generate`; wired into the
 * pre-publish Make target by DE-006.
 */

declare(strict_types=1);

$root = dirname(__DIR__, 3);
$sourcePath = $root . '/src/Resources/config/catalogue.source.json';
$targetPath = $root . '/src/Resources/config/catalogue.json';

if (!is_file($sourcePath)) {
    fwrite(STDERR, "catalogue.source.json not found at {$sourcePath}\n");
    exit(1);
}

$raw = file_get_contents($sourcePath);
if ($raw === false) {
    fwrite(STDERR, "Failed to read {$sourcePath}\n");
    exit(1);
}

$source = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
if (!array_key_exists('entries', $source) || !is_array($source['entries'])) {
    fwrite(STDERR, "catalogue.source.json must contain an `entries` array.\n");
    exit(1);
}

$entries = $source['entries'];
usort($entries, static fn (array $a, array $b): int => strcmp((string) $a['code'], (string) $b['code']));

foreach ($entries as $entry) {
    foreach (['code', 'scale', 'type'] as $required) {
        if (!array_key_exists($required, $entry)) {
            fwrite(STDERR, "Entry missing required field `{$required}`: " . json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n");
            exit(1);
        }
    }
}

$canonicalEntries = json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($canonicalEntries === false) {
    fwrite(STDERR, "Failed to encode entries for hashing.\n");
    exit(1);
}

$digest = hash('sha256', $canonicalEntries, true);
if (strlen($digest) < 4) {
    fwrite(STDERR, "Failed to compute SHA-256 of the canonical entries.\n");
    exit(1);
}

$unpacked = unpack('Nversion', substr($digest, 0, 4));
if ($unpacked === false) {
    fwrite(STDERR, "Failed to unpack SHA-256 prefix.\n");
    exit(1);
}

$version = ($unpacked['version'] & 0x7FFFFFFF);
if ($version === 0) {
    $version = 1;
}

$payload = [
    'catalogue_version' => $version,
    'entries' => $entries,
];

$encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($encoded === false) {
    fwrite(STDERR, "Failed to encode catalogue.json.\n");
    exit(1);
}

if (file_put_contents($targetPath, $encoded . "\n") === false) {
    fwrite(STDERR, "Failed to write {$targetPath}\n");
    exit(1);
}

fwrite(STDOUT, "catalogue.json written (catalogue_version={$version})\n");
exit(0);
