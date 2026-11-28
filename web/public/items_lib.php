<?php
// Shared by the item, set and monster finders: Spanish item data, stat filters and helpers (included once).
$TYPES = json_decode(file_get_contents(__DIR__ . '/data/item_types.json'), true);
$SETS = json_decode(file_get_contents(__DIR__ . '/data/itemsets.json'), true);
// stat filter options: equipment stats + on-hit weapon effects
$FILTERS = [];
foreach ($STATS as $id => [$icon, $text]) $FILTERS[$id] = $icon . ' ' . str_replace('#', 'X', $text);
foreach (WEAPON_EFFECTS as $id => $label) $FILTERS[$id] ??= $label . ' (arma)';
asort($FILTERS);

// "7d#1#32#0#1d50+0,..." => [id => [min, max]] (fixed values store max = 0)
function templateStats($str) {
	$out = [];
	foreach (explode(',', (string)$str) as $line) {
		$p = explode('#', $line);
		if (count($p) < 3 || !preg_match('/^[0-9a-f]+$/i', $p[0])) continue;
		$min = hexdec($p[1]); $out[hexdec($p[0])] = [$min, max($min, hexdec($p[2]))];
	}
	return $out;
}

// one template stat => [icon, full text, value text], or null when it's not a stat we know how to show
function statLine($id, $min, $max, $type) {
	global $STATS;
	$val = $min == $max ? $min : "{$min}–{$max}";
	if (isset(WEAPON_EFFECTS[$id]) && (in_array($type, WEAPON_TYPES) || !isset($STATS[$id]))) { [$icon, $label] = explode(' ', WEAPON_EFFECTS[$id], 2); return [$icon, "$label $val", $val]; }
	if (isset($STATS[$id])) return [$STATS[$id][0], str_replace('#', $val, $STATS[$id][1]), $val];
	return null;
}
// "CS>14&PL>59" => "Fuerza > 14 y Nivel > 59"
function conditionsText($c) {
	$names = ['CS' => 'Fuerza', 'CI' => 'Inteligencia', 'CA' => 'Agilidad', 'CC' => 'Suerte', 'CV' => 'Vitalidad', 'CW' => 'Sabiduría', 'CM' => 'PM', 'CP' => 'PA',
		'Cs' => 'Fuerza base', 'Ci' => 'Inteligencia base', 'Ca' => 'Agilidad base', 'Cc' => 'Suerte base', 'Cv' => 'Vitalidad base', 'Cw' => 'Sabiduría base', 'PL' => 'Nivel', 'PK' => 'Kamas'];
	$t = preg_replace_callback('/\b(C[SIACVWMPsiacvw]|PL|PK)([<>=!~])(\d+)/', fn($m) => $names[$m[1]] . " $m[2] $m[3]", $c);
	$t = preg_replace_callback('/\bPG=(\d+)/', fn($m) => 'Clase: ' . (CLASSES[$m[1]] ?? $m[1]), $t);
	return str_replace(['&', '|'], [' y ', ' o '], $t);
}
// give-to-character form (logged in only): a char picker; item buttons point at it with form="give"
function giveForm($players) {
	if (!$players) return; ?>
	<form method="post" id="give" class="give">
		<input type="hidden" name="action" value="give">
		<label>Añadir a <select name="char"><?php foreach ($players as $p): ?><option value="<?= (int)$p['id'] ?>"<?= (int)($_SESSION['give_char'] ?? 0) === (int)$p['id'] ? ' selected' : '' ?>><?= e($p['name']) ?> (nv. <?= (int)$p['level'] ?>)</option><?php endforeach; ?></select></label>
		<label>Cantidad <input type="number" name="qty" min="1" max="1000" value="1" style="width:80px"></label>
		<label class="check"><input type="checkbox" name="max" value="1"<?= !empty($_SESSION['give_max']) ? ' checked' : '' ?>> Stats al máximo</label>
	</form>
<?php }
