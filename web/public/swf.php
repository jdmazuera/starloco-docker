<?php
// Serves a client item/monster SWF cropped to its main drawing: the client files use a 550x400 stage with the
// art off-centre (or tiny), so we move the depth-1 shape to the origin and shrink the stage to its bounds.
$kind = $_GET['k'] ?? ''; $gfx = (int)($_GET['g'] ?? 0);
$path = $kind === 'item' ? '/var/www/dofus/items/' . (int)($_GET['t'] ?? 0) . "/$gfx.swf" : ($kind === 'mob' ? "/var/www/dofus/monsters/$gfx.swf" : '');
$swf = $path && is_file($path) ? file_get_contents($path) : false;
if ($swf === false) { http_response_code(404); exit; }
if (str_starts_with($swf, 'CWS')) $swf = 'FWS' . substr($swf, 3, 5) . gzuncompress(substr($swf, 8));
header('Content-Type: application/x-shockwave-flash');
header('Cache-Control: public, max-age=86400');

function readBits($s, &$bit, $n, $signed = false) {
	$v = 0;
	for ($i = 0; $i < $n; $i++, $bit++) $v = ($v << 1) | ((ord($s[$bit >> 3]) >> (7 - ($bit & 7))) & 1);
	return $signed && $n && ($v >> ($n - 1)) ? $v - (1 << $n) : $v;
}
function readRect($s, $off) { $bit = $off * 8; $n = readBits($s, $bit, 5); $r = []; for ($i = 0; $i < 4; $i++) $r[] = readBits($s, $bit, $n, true); return [$r, ($bit + 7) >> 3]; }
function writeBits(array $fields) { // [[value, nbits], ...] => bytes
	$bits = '';
	foreach ($fields as [$v, $n]) $bits .= $n ? substr(str_pad(decbin($v & ((1 << $n) - 1)), $n, '0', STR_PAD_LEFT), -$n) : '';
	$bits = str_pad($bits, (int)ceil(strlen($bits) / 8) * 8, '0');
	return implode('', array_map(fn($b) => chr(bindec($b)), str_split($bits, 8)));
}
function nbits(...$vals) { $n = 1; foreach ($vals as $v) while ($v >= (1 << ($n - 1)) || $v < -(1 << ($n - 1))) $n++; return $n; }
function tag($code, $body) { $l = strlen($body); return $l < 63 ? pack('v', $code << 6 | $l) . $body : pack('vV', $code << 6 | 63, $l) . $body; }

[, $pos] = readRect($swf, 8); $pos += 4;
$tags = []; $bounds = [];
while ($pos < strlen($swf)) {
	$h = unpack('v', $swf, $pos)[1]; $pos += 2; $code = $h >> 6; $len = $h & 63;
	if ($len == 63) { $len = unpack('V', $swf, $pos)[1]; $pos += 4; }
	$body = substr($swf, $pos, $len); $pos += $len;
	if (in_array($code, [2, 22, 32, 83])) $bounds[unpack('v', $body)[1]] = readRect($body, 2)[0]; // DefineShape1-4: id, bounds
	$tags[] = [$code, $body];
	if ($code == 0) break;
}
// MATRIX at byte $off => [[sx, sy, r0, r1, tx, ty] (scales/rotations in 16.16, translate in twips), end byte]
function readMatrix($s, $off) {
	$bit = $off * 8; $m = [65536, 65536, 0, 0, 0, 0];
	if (readBits($s, $bit, 1)) { $n = readBits($s, $bit, 5); $m[0] = readBits($s, $bit, $n, true); $m[1] = readBits($s, $bit, $n, true); }
	if (readBits($s, $bit, 1)) { $n = readBits($s, $bit, 5); $m[2] = readBits($s, $bit, $n, true); $m[3] = readBits($s, $bit, $n, true); }
	$n = readBits($s, $bit, 5); $m[4] = readBits($s, $bit, $n, true); $m[5] = readBits($s, $bit, $n, true);
	return [$m, ($bit + 7) >> 3];
}
function writeMatrix($m) {
	$f = [];
	if ($m[0] != 65536 || $m[1] != 65536) { $n = nbits($m[0], $m[1]); array_push($f, [1, 1], [$n, 5], [$m[0], $n], [$m[1], $n]); } else $f[] = [0, 1];
	if ($m[2] || $m[3]) { $n = nbits($m[2], $m[3]); array_push($f, [1, 1], [$n, 5], [$m[2], $n], [$m[3], $n]); } else $f[] = [0, 1];
	$n = nbits($m[4], $m[5]); array_push($f, [$n, 5], [$m[4], $n], [$m[5], $n]);
	return writeBits($f);
}

// top-level PlaceObject2 tags that place a shape with a matrix: crop to the union of their (scaled) bounds
$places = []; $box = null;
foreach ($tags as $i => [$code, $body]) {
	if ($code != 26 || (ord($body[0]) & 0x06) != 0x06 || str_contains($body, "_mcMask\0")) continue;
	$char = unpack('v', $body, 3)[1];
	[$m, $mend] = readMatrix($body, 5);
	$places[$i] = [$m, $mend];
	if (!isset($bounds[$char])) continue;
	[$a, $b, $c, $d] = $bounds[$char];
	foreach ([[$a, $c], [$a, $d], [$b, $c], [$b, $d]] as [$x, $y]) { // corners through the matrix
		$X = $x * $m[0] / 65536 + $y * $m[3] / 65536 + $m[4]; $Y = $x * $m[2] / 65536 + $y * $m[1] / 65536 + $m[5];
		$box = $box ? [min($box[0], $X), max($box[1], $X), min($box[2], $Y), max($box[3], $Y)] : [$X, $X, $Y, $Y];
	}
}
if (!$box) { echo $swf; exit; }

$pad = 100; // twips
$tx = (int)round($pad - $box[0]); $ty = (int)round($pad - $box[2]);
$w = (int)ceil($box[1] - $box[0]) + 2 * $pad; $h = (int)ceil($box[3] - $box[2]) + 2 * $pad;
foreach ($places as $i => [$m, $mend]) {
	$m[4] += $tx; $m[5] += $ty;
	$tags[$i][1] = substr($tags[$i][1], 0, 5) . writeMatrix($m) . substr($tags[$i][1], $mend);
}
$out = '';
foreach ($tags as [$code, $body]) {
	if ($code == 26 && str_contains($body, "_mcMask\0")) continue; // the client's mask clip would show as a plain shape
	$out .= tag($code, $body);
}
$rn = nbits($w, $h) + 1;
$body = writeBits([[$rn, 5], [0, $rn], [$w, $rn], [0, $rn], [$h, $rn]]) . substr($swf, readRect($swf, 8)[1], 4) . $out;
echo 'FWS' . $swf[3] . pack('V', 8 + strlen($body)) . $body;
