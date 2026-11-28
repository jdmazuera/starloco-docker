<?php
// Item ID finder (?buscar): public, read-only search over the game's item templates.
// Level, stats and set come from the server (item_template); names/types/sets in Spanish from the client lang files (data/).
require_once __DIR__ . '/items_lib.php';

$f = [
	'q' => trim($_GET['q'] ?? ''), 'type' => $_GET['type'] ?? 'equip',
	'lmin' => $_GET['lmin'] ?? '', 'lmax' => $_GET['lmax'] ?? '',
	'set' => !empty($_GET['set']), 'sort' => $_GET['sort'] ?? 'level',
	'st' => array_slice((array)($_GET['st'] ?? []), 0, 4), 'sv' => (array)($_GET['sv'] ?? []),
];
$wantStats = [];
foreach ($f['st'] as $k => $id) if (isset($FILTERS[(int)$id])) $wantStats[(int)$id] = max(0, (int)($f['sv'][$k] ?? 0));


$detail = null;
if (isset($_GET['ver'])) {
	$q = $jiva->prepare('SELECT * FROM item_template WHERE id = ?');
	$q->execute([(int)$_GET['ver']]);
	$detail = $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
$back = $_GET; unset($back['ver']); $backUrl = '?' . http_build_query($back);
$results = []; $total = 0; $searched = !$detail && count($back) > 1;
if ($searched) {
	$where = []; $args = [];
	if ($f['type'] === 'equip') $where[] = 'type IN (' . implode(',', array_map('intval', array_keys($EQUIP))) . ')';
	elseif ($f['type'] === 'weapon') $where[] = 'type IN (' . implode(',', WEAPON_TYPES) . ')';
	elseif ($f['type'] !== 'all') { $where[] = 'type = ?'; $args[] = (int)$f['type']; }
	if ($f['lmin'] !== '') { $where[] = 'level >= ?'; $args[] = (int)$f['lmin']; }
	if ($f['lmax'] !== '') { $where[] = 'level <= ?'; $args[] = (int)$f['lmax']; }
	if ($f['set']) $where[] = 'panoplie > 0';
	$q = $jiva->prepare('SELECT id, type, level, statsTemplate, panoplie FROM item_template' . ($where ? ' WHERE ' . implode(' AND ', $where) : ''));
	$q->execute($args);
	$needle = mb_strtolower($f['q']);
	foreach ($q as $r) {
		$r['name'] = itemInfo($r['id'])[0];
		$r['setName'] = $r['panoplie'] > 0 ? ($SETS[$r['panoplie']] ?? 'Panoplia #' . $r['panoplie']) : '';
		if ($needle !== '' && $needle !== (string)$r['id'] && !str_contains(mb_strtolower($r['name'] . ' ' . $r['setName']), $needle)) continue;
		$r['stats'] = templateStats($r['statsTemplate']);
		foreach ($wantStats as $id => $min) if (!isset($r['stats'][$id]) || $r['stats'][$id][1] < $min) continue 2;
		$results[] = $r;
	}
	$firstStat = array_key_first($wantStats);
	$keys = [
		'level' => fn($r) => [$r['level'], $r['name']], 'level_desc' => fn($r) => [-$r['level'], $r['name']],
		'name' => fn($r) => [$r['name']], 'id' => fn($r) => [(int)$r['id']],
		'stat' => fn($r) => [-($r['stats'][$firstStat][1] ?? 0), $r['level']],
	];
	$key = $keys[$f['sort']] ?? $keys['level'];
	usort($results, fn($a, $b) => [(string)$a['id'] !== $needle, $key($a)] <=> [(string)$b['id'] !== $needle, $key($b)]); // exact ID first
	$total = count($results);
	$results = array_slice($results, 0, 200);
}
$typeOptions = $TYPES; asort($typeOptions);
?>
<?php if ($detail): [$dname, , $dgfx] = itemInfo($detail['id']); $dset = $detail['panoplie'] > 0 ? (int)$detail['panoplie'] : 0; ?>
<section>
	<a href="<?= e($backUrl) ?>" style="float:right">← Volver a la búsqueda</a>
	<h2><?= e($dname) ?></h2>
	<p style="color:#aaa">ID <button type="button" class="copy" data-id="<?= (int)$detail['id'] ?>" title="Copiar ID"><?= (int)$detail['id'] ?></button>
		· <?= e($TYPES[$detail['type']] ?? 'Tipo ' . $detail['type']) ?> · Nivel <?= (int)$detail['level'] ?></p>
	<div class="item-img"><embed type="application/x-shockwave-flash" src="swf.php?k=item&amp;t=<?= (int)$detail['type'] ?>&amp;g=<?= (int)$dgfx ?>" width="120" height="120"></div>
	<?php $desc = json_decode(file_get_contents(__DIR__ . '/data/item_desc.json'), true)[$detail['id']] ?? ''; if ($desc): ?><p class="desc"><?= e($desc) ?></p><?php endif; ?>
	<?php if ($players): ?><div class="givebox"><?php giveForm($players); ?><button form="give" name="item" value="<?= (int)$detail['id'] ?>">＋ Añadir al personaje</button></div><?php endif; ?>
	<h3>Efectos</h3>
	<table>
		<?php $any = false; foreach (templateStats($detail['statsTemplate']) as $id => [$min, $max]): $l = statLine($id, $min, $max, $detail['type']); if (!$l) continue; $any = true; ?>
		<tr><td class="ico"><?= $l[0] ?></td><td><?= e($l[1]) ?></td></tr>
		<?php endforeach; if (!$any): ?><tr><td>Sin efectos conocidos.</td></tr><?php endif; ?>
	</table>
	<?php $w = explode(';', (string)$detail['armesInfos']); if (count($w) >= 6): ?>
	<h3>Arma</h3>
	<p>⭐ <?= (int)$w[0] ?> PA · 🎯 Alcance <?= (int)$w[1] ?><?= $w[2] != $w[1] ? '–' . (int)$w[2] : '' ?>
		· 💥 Crítico 1/<?= (int)$w[3] ?> (+<?= (int)$w[5] ?>) · 💀 Fallo 1/<?= (int)$w[4] ?><?= !empty($w[6]) ? ' · A dos manos' : '' ?></p>
	<?php endif; ?>
	<h3>Otros datos</h3>
	<p><?php if ($detail['conditions'] !== ''): ?>Condiciones: <?= e(conditionsText($detail['conditions'])) ?><br><?php endif; ?>
		Peso: <?= (int)$detail['pod'] ?> pods · Precio de venta a PNJ: <?= (int)$detail['prix'] ?> kamas</p>
	<?php if ($dset):
		$q = $jiva->prepare('SELECT id, type, level FROM item_template WHERE panoplie = ? ORDER BY level, id'); $q->execute([$dset]); ?>
	<h3>Panoplia: <a href="?sets=1&amp;ver=<?= $dset ?>"><?= e($SETS[$dset] ?? "#$dset") ?></a> <small>(bonus y set completo)</small></h3>
	<ul class="setlist"><?php foreach ($q as $si): ?>
		<li><?= (int)$si['id'] === (int)$detail['id'] ? '<b>' . e(itemInfo($si['id'])[0]) . '</b>' : '<a href="' . e($backUrl . '&ver=' . (int)$si['id']) . '">' . e(itemInfo($si['id'])[0]) . '</a>' ?>
			<small><?= e($TYPES[$si['type']] ?? '') ?> · nv. <?= (int)$si['level'] ?></small></li>
	<?php endforeach; ?></ul>
	<?php endif; ?>
</section>
<script>window.RufflePlayer = window.RufflePlayer || {}; window.RufflePlayer.config = { splashScreen: false, unmuteOverlay: 'hidden', contextMenu: 'off', backgroundColor: '#2b2720' };</script>
<script src="https://cdn.jsdelivr.net/npm/@ruffle-rs/ruffle@0.8.0-nightly.2026.11.8/ruffle.js"></script>
<?php else: ?>
<section>
	<a href="./" style="float:right">← Volver</a>
	<h2>🔍 Buscar objetos</h2>
	<form method="get" class="search">
		<input type="hidden" name="buscar" value="1">
		<label>Nombre, ID o panoplia <input name="q" value="<?= e($f['q']) ?>" placeholder="ej. jalató, 2414…"></label>
		<div class="grid">
			<label>Tipo <select name="type">
				<option value="equip"<?= $f['type'] === 'equip' ? ' selected' : '' ?>>Todo el equipo</option>
				<option value="weapon"<?= $f['type'] === 'weapon' ? ' selected' : '' ?>>Todas las armas</option>
				<option value="all"<?= $f['type'] === 'all' ? ' selected' : '' ?>>Cualquier objeto</option>
				<optgroup label="Tipo concreto"><?php foreach ($typeOptions as $id => $n): ?><option value="<?= (int)$id ?>"<?= $f['type'] === (string)$id ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></optgroup>
			</select></label>
			<label>Nivel mín <input type="number" name="lmin" min="1" max="200" value="<?= e($f['lmin']) ?>"></label>
			<label>Nivel máx <input type="number" name="lmax" min="1" max="200" value="<?= e($f['lmax']) ?>"></label>
			<label>Ordenar por <select name="sort">
				<?php foreach (['level' => 'Nivel ↑', 'level_desc' => 'Nivel ↓', 'name' => 'Nombre', 'id' => 'ID', 'stat' => 'Mayor valor del 1er atributo'] as $k => $n): ?>
				<option value="<?= $k ?>"<?= $f['sort'] === $k ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
			</select></label>
		</div>
		<label style="margin-top:12px">Atributos que debe dar <small>(todos a la vez; el valor es el mínimo de la tirada máxima)</small></label>
		<?php foreach ($wantStats + ['' => ''] as $sid => $smin): ?>
		<div class="add statrow">
			<select name="st[]" aria-label="Atributo"><option value="">+ Atributo…</option>
				<?php foreach ($FILTERS as $id => $label): ?><option value="<?= $id ?>"<?= $id === $sid ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
			</select>
			<input type="number" name="sv[]" min="0" max="9999" value="<?= $smin ?: '' ?>" placeholder="≥" style="width:90px" aria-label="Valor mínimo">
		</div>
		<?php endforeach; ?>
		<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="set" value="1" style="width:auto;margin:0"<?= $f['set'] ? ' checked' : '' ?>> Solo objetos de panoplia</label>
		<button>Buscar</button> <a href="?buscar=1" style="margin-left:8px">Limpiar</a>
	</form>
</section>
<?php if ($searched): ?>
<section>
	<?php giveForm($players); ?>
	<h3 style="margin-top:0"><?= $total ?> objeto<?= $total == 1 ? '' : 's' ?><?= $total > 200 ? ' · mostrando 200, afina los filtros' : '' ?></h3>
	<table class="results">
		<tr><th>ID</th><th>Objeto</th><th>Nv.</th><th>Atributos</th><?= $players ? '<th></th>' : '' ?></tr>
		<?php foreach ($results as $r): ?>
		<tr>
			<td><button type="button" class="copy" data-id="<?= (int)$r['id'] ?>" title="Copiar ID"><?= (int)$r['id'] ?></button></td>
			<td><a href="<?= e($backUrl . '&ver=' . (int)$r['id']) ?>"><?= e($r['name']) ?></a><br><small><?= e($TYPES[$r['type']] ?? 'Tipo ' . $r['type']) ?><?= $r['setName'] ? ' · <a href="?sets=1&amp;ver=' . (int)$r['panoplie'] . '">' . e($r['setName']) . '</a>' : '' ?></small></td>
			<td><?= (int)$r['level'] ?></td>
			<td class="preview"><?php foreach ($r['stats'] as $id => [$min, $max]): $l = statLine($id, $min, $max, $r['type']); if (!$l) continue; ?>
				<span title="<?= e($l[1]) ?>"<?= isset($wantStats[$id]) ? ' class="hit"' : '' ?>><?= $l[0] ?><?= $l[2] ?></span>
			<?php endforeach; ?></td>
			<?php if ($players): ?><td><button form="give" name="item" value="<?= (int)$r['id'] ?>" class="plus" title="Añadir al personaje">＋</button></td><?php endif; ?>
		</tr>
		<?php endforeach; ?>
	</table>
</section>
<?php endif; ?>
<?php endif; ?>
<script>
// a picked attribute adds a new empty row; IDs copy on click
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
