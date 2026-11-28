<?php
// Set finder (?sets): search item sets by name, level, pieces and the attributes the full set gives.
// Pieces and bonuses come from the server (itemsets, item_template); names in Spanish from the client lang files.
require_once __DIR__ . '/items_lib.php';

$f = ['q' => trim($_GET['q'] ?? ''), 'lmin' => $_GET['lmin'] ?? '', 'lmax' => $_GET['lmax'] ?? '', 'pieces' => (int)($_GET['pieces'] ?? 0),
	'sort' => $_GET['sort'] ?? 'level', 'st' => array_slice((array)($_GET['st'] ?? []), 0, 4), 'sv' => (array)($_GET['sv'] ?? []), 'only' => !empty($_GET['only'])];
$wantStats = [];
foreach ($f['st'] as $k => $id) if (isset($FILTERS[(int)$id])) $wantStats[(int)$id] = max(0, (int)($f['sv'][$k] ?? 0));

// all sets with their pieces and bonuses
$items = []; // template id => row
foreach ($jiva->query('SELECT id, type, level, statsTemplate, panoplie FROM item_template WHERE panoplie > 0') as $r) $items[(int)$r['id']] = $r;
$all = [];
foreach ($jiva->query('SELECT ID, items, bonus FROM itemsets') as $s) {
	$pieces = [];
	foreach (explode(',', $s['items']) as $id) if (isset($items[(int)$id])) $pieces[] = $items[(int)$id];
	if (!$pieces) continue;
	// "118:5,126:5;118:10,..." => [2 pieces => [stat => value], 3 => ...]
	$bonus = [];
	foreach (explode(';', $s['bonus']) as $i => $b) foreach (array_filter(explode(',', $b)) as $kv) {
		[$k, $v] = array_map('intval', explode(':', $kv) + [1 => 0]);
		if ($i + 2 <= count($pieces)) $bonus[$i + 2][$k] = $v;
	}
	$full = $bonus[count($pieces)] ?? ($bonus ? end($bonus) : []);
	// full set: max roll of every piece + full bonus
	$total = $full;
	foreach ($pieces as $p) foreach (templateStats($p['statsTemplate']) as $k => [, $max]) if (isset($STATS[$k])) $total[$k] = ($total[$k] ?? 0) + $max;
	$levels = array_column($pieces, 'level');
	$all[(int)$s['ID']] = ['id' => (int)$s['ID'], 'name' => $SETS[$s['ID']] ?? 'Panoplia #' . $s['ID'], 'pieces' => $pieces, 'bonus' => $bonus,
		'full' => $full, 'total' => $total, 'level' => max($levels), 'minLevel' => min($levels)];
}

$detail = isset($_GET['ver']) ? ($all[(int)$_GET['ver']] ?? null) : null;
$back = $_GET; unset($back['ver']); $backUrl = '?' . http_build_query($back);
$searched = !$detail && count($back) > 1;
$results = [];
if ($searched) {
	$needle = mb_strtolower($f['q']);
	foreach ($all as $s) {
		if ($needle !== '' && $needle !== (string)$s['id'] && !str_contains(mb_strtolower($s['name']), $needle)
			&& !array_filter($s['pieces'], fn($p) => str_contains(mb_strtolower(itemInfo($p['id'])[0]), $needle))) continue;
		if ($f['lmin'] !== '' && $s['level'] < (int)$f['lmin']) continue;
		if ($f['lmax'] !== '' && $s['level'] > (int)$f['lmax']) continue;
		if ($f['pieces'] && count($s['pieces']) < $f['pieces']) continue;
		$src = $f['only'] ? $s['full'] : $s['total'];
		foreach ($wantStats as $id => $min) if (($src[$id] ?? 0) < max(1, $min)) continue 2;
		$results[] = $s;
	}
	$firstStat = array_key_first($wantStats);
	$keys = ['level' => fn($s) => [$s['level'], $s['name']], 'level_desc' => fn($s) => [-$s['level'], $s['name']], 'name' => fn($s) => [$s['name']],
		'id' => fn($s) => [$s['id']], 'stat' => fn($s) => [-(($f['only'] ? $s['full'] : $s['total'])[$firstStat] ?? 0), $s['level']]];
	$key = $keys[$f['sort']] ?? $keys['level'];
	usort($results, fn($a, $b) => [(string)$a['id'] !== $needle, $key($a)] <=> [(string)$b['id'] !== $needle, $key($b)]);
}
// [stat => value] => "🟤40 🔥40 …" spans (only stats we know)
function statSpans($stats, $hit = []) {
	global $STATS; $out = '';
	foreach ($stats as $id => $v) if (isset($STATS[$id]))
		$out .= '<span title="' . e(str_replace('#', $v, $STATS[$id][1])) . '"' . (isset($hit[$id]) ? ' class="hit"' : '') . '>' . $STATS[$id][0] . $v . '</span> ';
	return $out;
}
$itemUrl = fn($id) => '?buscar=1&type=all&ver=' . (int)$id;
?>
<?php if ($detail): ?>
<section>
	<a href="<?= e($backUrl) ?>" style="float:right">← Volver a la búsqueda</a>
	<h2><?= e($detail['name']) ?></h2>
	<p style="color:#aaa">ID <button type="button" class="copy" data-id="<?= $detail['id'] ?>" title="Copiar ID"><?= $detail['id'] ?></button>
		· <?= count($detail['pieces']) ?> piezas · Nivel <?= $detail['minLevel'] == $detail['level'] ? $detail['level'] : $detail['minLevel'] . '–' . $detail['level'] ?></p>
	<?php if ($players): ?><div class="givebox"><?php giveForm($players); ?>
		<button form="give" name="set" value="<?= $detail['id'] ?>">＋ Añadir el set completo</button> <small>(la cantidad es por pieza)</small></div><?php endif; ?>
	<h3>Piezas</h3>
	<table class="results">
		<?php foreach ($detail['pieces'] as $p): ?>
		<tr>
			<td><button type="button" class="copy" data-id="<?= (int)$p['id'] ?>" title="Copiar ID"><?= (int)$p['id'] ?></button></td>
			<td><a href="<?= e($itemUrl($p['id'])) ?>"><?= e(itemInfo($p['id'])[0]) ?></a><br><small><?= e($TYPES[$p['type']] ?? '') ?> · nv. <?= (int)$p['level'] ?></small></td>
			<td class="preview"><?php foreach (templateStats($p['statsTemplate']) as $id => [$min, $max]): $l = statLine($id, $min, $max, $p['type']); if ($l): ?><span title="<?= e($l[1]) ?>"><?= $l[0] ?><?= $l[2] ?></span> <?php endif; endforeach; ?></td>
			<?php if ($players): ?><td><button form="give" name="item" value="<?= (int)$p['id'] ?>" class="plus" title="Añadir esta pieza">＋</button></td><?php endif; ?>
		</tr>
		<?php endforeach; ?>
	</table>
	<h3>Bonus del set</h3>
	<table>
		<?php foreach ($detail['bonus'] as $n => $b): ?>
		<tr><td style="white-space:nowrap"><?= $n ?> piezas</td><td class="preview"><?= statSpans($b) ?: '<small>Sin bonus</small>' ?></td></tr>
		<?php endforeach; if (!$detail['bonus']): ?><tr><td>Este set no da bonus.</td></tr><?php endif; ?>
	</table>
	<h3>Set completo <small>(tirada máxima de cada pieza + bonus)</small></h3>
	<p class="preview"><?= statSpans($detail['total']) ?></p>
</section>
<?php else: ?>
<section>
	<a href="./" style="float:right">← Volver</a>
	<h2>🧩 Buscar sets</h2>
	<form method="get" class="search">
		<input type="hidden" name="sets" value="1">
		<label>Nombre del set, de una pieza o ID <input name="q" value="<?= e($f['q']) ?>" placeholder="ej. jalató, aventurero…"></label>
		<div class="grid">
			<label>Nivel mín <input type="number" name="lmin" min="1" max="200" value="<?= e($f['lmin']) ?>"></label>
			<label>Nivel máx <input type="number" name="lmax" min="1" max="200" value="<?= e($f['lmax']) ?>"></label>
			<label>Piezas mín <input type="number" name="pieces" min="2" max="9" value="<?= $f['pieces'] ?: '' ?>"></label>
			<label>Ordenar por <select name="sort">
				<?php foreach (['level' => 'Nivel ↑', 'level_desc' => 'Nivel ↓', 'name' => 'Nombre', 'id' => 'ID', 'stat' => 'Mayor valor del 1er atributo'] as $k => $n): ?>
				<option value="<?= $k ?>"<?= $f['sort'] === $k ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
			</select></label>
		</div>
		<label style="margin-top:12px">Atributos del set completo <small>(todos a la vez; tirada máxima de las piezas + bonus)</small></label>
		<?php foreach ($wantStats + ['' => ''] as $sid => $smin): ?>
		<div class="add statrow">
			<select name="st[]" aria-label="Atributo"><option value="">+ Atributo…</option>
				<?php foreach ($FILTERS as $id => $label): if (!isset($STATS[$id])) continue; ?><option value="<?= $id ?>"<?= $id === $sid ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
			</select>
			<input type="number" name="sv[]" min="0" max="9999" value="<?= $smin ?: '' ?>" placeholder="≥" style="width:90px" aria-label="Valor mínimo">
		</div>
		<?php endforeach; ?>
		<label class="check"><input type="checkbox" name="only" value="1"<?= $f['only'] ? ' checked' : '' ?>> Contar solo el bonus del set (sin las piezas)</label>
		<button>Buscar</button> <a href="?sets=1" style="margin-left:8px">Limpiar</a>
	</form>
</section>
<?php if ($searched): $total = count($results); ?>
<section>
	<h3 style="margin-top:0"><?= $total ?> set<?= $total == 1 ? '' : 's' ?><?= $total > 200 ? ' · mostrando 200, afina los filtros' : '' ?></h3>
	<table class="results">
		<tr><th>ID</th><th>Set</th><th>Nv.</th><th><?= $f['only'] ? 'Bonus completo' : 'Set completo' ?></th></tr>
		<?php foreach (array_slice($results, 0, 200) as $s): ?>
		<tr>
			<td><button type="button" class="copy" data-id="<?= $s['id'] ?>" title="Copiar ID"><?= $s['id'] ?></button></td>
			<td><a href="<?= e($backUrl . '&ver=' . $s['id']) ?>"><?= e($s['name']) ?></a><br><small><?= count($s['pieces']) ?> piezas</small></td>
			<td><?= $s['level'] ?></td>
			<td class="preview"><?= statSpans($f['only'] ? $s['full'] : $s['total'], $wantStats) ?></td>
		</tr>
		<?php endforeach; ?>
	</table>
</section>
<?php endif; ?>
<?php endif; ?>
<script>
document.addEventListener('change', e => {
	const row = e.target.closest('.statrow');
	if (!row || !e.target.value || row.nextElementSibling?.classList.contains('statrow') || document.querySelectorAll('.statrow').length >= 4) return;
	const copy = row.cloneNode(true);
	copy.querySelector('select').selectedIndex = 0; copy.querySelector('input').value = '';
	row.after(copy);
});
for (const b of document.querySelectorAll('.copy')) b.addEventListener('click', () => {
	navigator.clipboard?.writeText(b.dataset.id).then(() => { b.textContent = '✓ copiado'; setTimeout(() => b.textContent = b.dataset.id, 1200); });
});
</script>
