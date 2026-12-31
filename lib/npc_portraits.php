<?php
// Fixed-size visual data only. No arbitrary image parser, metadata, path, URL, filesystem
// write, third-party fetch, player portrait or client screenshot is accepted by this service.

function npc_portrait_id(mixed $id): bool
{
    return is_string($id) && preg_match('/^v-[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $id) === 1;
}

/**
 * A genuine Minecraft server sends precisely 64 RGB24 integers, ordered left-to-right,
 * top-to-bottom, from its local MCA villager. Empty list explicitly marks unavailable.
 * The result is the database representation, not an image file. Null = invalid.
 */
function npc_portrait_validate(mixed $pixels): ?string
{
    if (!is_array($pixels) || !array_is_list($pixels)) {
        return null;
    }
    if ($pixels === []) {
        return '';
    }
    if (count($pixels) !== 64) {
        return null;
    }
    $hex = '';
    foreach ($pixels as $color) {
        if (!is_int($color) || $color < 0 || $color > 0xffffff) {
            return null;
        }
        $hex .= sprintf('%06x', $color);
    }
    return $hex;
}

function npc_portrait_valid_hex(mixed $rgb): bool
{
    return is_string($rgb) && preg_match('/^[0-9a-f]{384}$/D', $rgb) === 1;
}

// Build the only possible response image format locally: 8x8, opaque RGB, filter 0,
// zlib-compressed, fixed IHDR/IDAT/IEND. No attacker-controlled chunk/filename/MIME.
function npc_portrait_png(string $rgb): ?string
{
    if (!npc_portrait_valid_hex($rgb)) {
        return null;
    }
    $bytes = hex2bin($rgb);
    $scanlines = '';
    for ($y = 0; $y < 8; $y++) {
        $scanlines .= "\0" . substr($bytes, $y * 24, 24);
    }
    $zlib = gzcompress($scanlines, 9);
    if (!is_string($zlib)) {
        return null;
    }
    $chunk = static function (string $type, string $body): string {
        return pack('N', strlen($body)) . $type . $body . hash('crc32b', $type . $body, true);
    };
    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', 8, 8, 8, 2, 0, 0, 0))
        . $chunk('IDAT', $zlib)
        . $chunk('IEND', '');
}

/** Fixed 32x32 RGB24 values; -1 is transparent background. An empty list clears. */
function npc_portrait_validate_geometry(mixed $pixels): ?string
{
    if (!is_array($pixels) || !array_is_list($pixels)) {
        return null;
    }
    if ($pixels === []) {
        return '';
    }
    if (count($pixels) !== 1024) {
        return null;
    }
    $hex = '';
    foreach ($pixels as $color) {
        if (!is_int($color) || $color < -1 || $color > 0xffffff) {
            return null;
        }
        $hex .= $color === -1 ? '00000000' : sprintf('%06xff', $color);
    }
    return $hex;
}

function npc_portrait_png_geometry(string $rgba): ?string
{
    if (strlen($rgba) !== 8192 || preg_match('/^[0-9a-f]+$/D', $rgba) !== 1) {
        return null;
    }
    for ($i = 0; $i < 8192; $i += 8) {
        if (substr($rgba, $i + 6, 2) !== 'ff' && substr($rgba, $i, 8) !== '00000000') {
            return null;
        }
    }
    $bytes = hex2bin($rgba);
    $scanlines = '';
    for ($y = 0; $y < 32; $y++) {
        $scanlines .= "\0" . substr($bytes, $y * 128, 128);
    }
    $zlib = gzcompress($scanlines, 9);
    if (!is_string($zlib)) {
        return null;
    }
    $chunk = static function (string $type, string $body): string {
        return pack('N', strlen($body)) . $type . $body . hash('crc32b', $type . $body, true);
    };
    return "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', pack('NNCCCCC', 32, 32, 8, 6, 0, 0, 0))
        . $chunk('IDAT', $zlib)
        . $chunk('IEND', '');
}
