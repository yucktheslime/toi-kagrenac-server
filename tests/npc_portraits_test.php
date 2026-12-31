<?php
require __DIR__ . '/../lib/npc_portraits.php';
function expect(bool $condition, string $name): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL $name\n");
        exit(1);
    }
    echo "PASS $name\n";
}
expect(npc_portrait_id('v-12345678-1234-1234-1234-123456789abc'), 'genuine-format MCA id');
foreach (['c-12345678-1234-1234-1234-123456789abc','p-12345678-1234-1234-1234-123456789abc','v-abc','https://example.invalid/','../../file'] as $id)
    expect(!npc_portrait_id($id), 'reject non-MCA or arbitrary id');
expect(npc_portrait_validate([]) === '', 'explicit unavailable');
$rgb = npc_portrait_validate(array_fill(0,64,0x123456));
expect($rgb === str_repeat('123456',64), 'fixed integer RGB conversion');
foreach ([null, 'https://example.invalid/image.png', array_fill(0,63,1), array_fill(0,65,1), array_fill(0,64,-1),
    array_fill(0,64,16777216), array_fill(0,64,1.0), array_fill(0,64,'1'), array_fill(0,64,true), ['url'=>'https://example.invalid']] as $bad)
    expect(npc_portrait_validate($bad) === null, 'reject arbitrary/oversized/noninteger data');
expect(npc_portrait_png('../../filename') === null, 'no file path to PNG');
expect(npc_portrait_png(str_repeat('1',385)) === null, 'no extended payload');
$png = npc_portrait_png($rgb);
expect(is_string($png) && substr($png,0,8) === "\x89PNG\r\n\x1a\n", 'fixed PNG signature');
expect(substr($png,12,4) === 'IHDR' && unpack('Nw/Nh', substr($png,16,8)) === ['w'=>8,'h'=>8], 'fixed 8x8 size');
expect(substr($png,37,4) === 'IDAT', 'no user-controlled metadata');
$compressedLength = unpack('N',substr($png,33,4))[1];
$scanlines = gzuncompress(substr($png,41,$compressedLength));
expect($scanlines === str_repeat("\0".str_repeat("\x12\x34\x56",8),8), 'exact opaque RGB scanlines');
expect(substr($png, -8, 4) === 'IEND', 'no appended data');

expect(npc_portrait_validate_geometry([]) === '', 'geometry explicit unavailable');
$geometry = array_fill(0, 1024, 0x112233);
$geometry[0] = -1;
$rgba = npc_portrait_validate_geometry($geometry);
expect($rgba === '00000000' . str_repeat('112233ff', 1023), 'geometry fixed RGBA and transparency');
foreach ([null, ['image'=>'data:image/png'], array_fill(0,1023,0), array_fill(0,1025,0),
    array_fill(0,1024,-2), array_fill(0,1024,16777216), array_fill(0,1024,1.1), array_fill(0,1024,'1'), array_fill(0,1024,true)] as $bad)
    expect(npc_portrait_validate_geometry($bad) === null, 'reject noncanonical geometry numbers');
expect(npc_portrait_png_geometry(str_repeat('1',8192)) === null, 'reject noncanonical alpha');
expect(npc_portrait_png_geometry(str_repeat('1',8193)) === null, 'reject extra bytes');
$png = npc_portrait_png_geometry($rgba);
expect(is_string($png) && unpack('Nw/Nh', substr($png,16,8)) === ['w'=>32,'h'=>32], 'fixed geometry 32x32');
expect(ord($png[25]) === 6 && substr($png,37,4) === 'IDAT', 'fixed RGBA and no metadata');
$compressedLength = unpack('N',substr($png,33,4))[1];
$scanlines = gzuncompress(substr($png,41,$compressedLength));
expect($scanlines === "\0\0\0\0\0" . str_repeat("\x11\x22\x33\xff",31) . str_repeat("\0".str_repeat("\x11\x22\x33\xff",32),31), 'exact RGBA scanlines');
expect(substr($png,-8,4) === 'IEND', 'no appended data');
