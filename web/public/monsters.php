<?php
// Monster finder (?monstruos): search, detail (grades, drops) and a SPAWN group builder.
// Stats/grades/drops come from the server (monsters, drops); names and races in Spanish from the client lang files (data/monsters.json).
$MD = json_decode(file_get_contents(__DIR__ . '/data/monsters.json'), true);
$MONS = $MD['monsters']; $RACES = $MD['races']; $SUPER = $MD['superraces'];

// "3@0;0;0;0;0;15;20|6@..." + pdvs/points/exps => [[level, pv, pa, pm, xp, [resN, resT, resF, resW, resA], dodgeAP, dodgeMP], ...]
function monsterGrades($m) {
	$pdv = explode('|', $m['pdvs']); $pts = explode('|', $m['points']); $xp = explode('|', $m['exps']); $out = [];
	foreach (explode('|', $m['grades']) as $i => $g) {
		if (!str_contains($g, '@')) continue;
		[$lvl, $r] = explode('@', $g, 2); $r = array_map('intval', explode(';', $r));
		[$pa, $pm] = array_map('intval', explode(';', $pts[$i] ?? '0;0') + [0, 0]);
		$out[] = [(int)$lvl, (int)($pdv[$i] ?? 0), $pa, $pm, (int)($xp[$i] ?? 0), array_slice($r + [0, 0, 0, 0, 0], 0, 5), $r[5] ?? 0, $r[6] ?? 0];
	}
	return $out;
}
function monsterName($id, $fallback = '') { global $MONS; return $MONS[$id][0] ?? ($fallback !== '' ? $fallback : "Monstruo #$id"); }
function raceName($race) { global $RACES; return $RACES[$race][0] ?? 'Sin clasificar'; }
function addButton($id, $levels) {
	return '<button type="button" class="plus addmob" data-id="' . (int)$id . '" data-name="' . e(monsterName($id)) . '" data-levels="' . e(implode(',', $levels)) . '" title="Añadir al grupo">＋</button>';
}

$f = ['q' => trim($_GET['q'] ?? ''), 'race' => $_GET['race'] ?? '', 'lmin' => $_GET['lmin'] ?? '', 'lmax' => $_GET['lmax'] ?? '',
	'boss' => !empty($_GET['boss']), 'archi' => !empty($_GET['archi']), 'sort' => $_GET['sort'] ?? 'level'];
$detail = null;
if (isset($_GET['ver'])) {
	$q = $jiva->prepare('SELECT * FROM monsters WHERE id = ?');
	$q->execute([(int)$_GET['ver']]);
	$detail = $q->fetch(PDO::FETCH_ASSOC) ?: null;
}
$back = $_GET; unset($back['ver']); $backUrl = '?' . http_build_query($back);
$results = []; $total = 0; $searched = !$detail && count($back) > 1;
if ($searched) {
	$where = []; $args = [];
	if ($f['boss']) $where[] = 'isBoss = 1';
	if ($f['archi']) $where[] = 'isArchmonster = 1';
	$q = $jiva->query('SELECT id, name, grades, pdvs, points, exps, isBoss, isArchmonster FROM monsters' . ($where ? ' WHERE ' . implode(' AND ', $where) : ''));
	$needle = mb_strtolower($f['q']);
	foreach ($q as $m) {
		$race = $MONS[$m['id']][1] ?? -1;
		if ($f['race'] !== '' && (str_starts_with($f['race'], 's') ? ($RACES[$race][1] ?? 0) != substr($f['race'], 1) : $race != $f['race'])) continue;
		$m['name'] = monsterName($m['id'], $m['name']);
		if ($needle !== '' && $needle !== (string)$m['id'] && !str_contains(mb_strtolower($m['name']), $needle)) continue;
		$m['g'] = monsterGrades($m);
		if (!$m['g']) continue;
		$levels = array_column($m['g'], 0);
		// any grade inside the level range
		if (!array_filter($levels, fn($l) => ($f['lmin'] === '' || $l >= (int)$f['lmin']) && ($f['lmax'] === '' || $l <= (int)$f['lmax']))) continue;
		$m['levels'] = $levels; $m['race'] = $race;
		$results[] = $m;
	}
	$keys = ['level' => fn($m) => [min($m['levels']), $m['name']], 'level_desc' => fn($m) => [-max($m['levels']), $m['name']],
		'name' => fn($m) => [$m['name']], 'id' => fn($m) => [(int)$m['id']], 'pv' => fn($m) => [-max(array_column($m['g'], 1))]];
	$key = $keys[$f['sort']] ?? $keys['level'];
	usort($results, fn($a, $b) => [(string)$a['id'] !== $needle, $key($a)] <=> [(string)$b['id'] !== $needle, $key($b)]);
	$total = count($results);
	$results = array_slice($results, 0, 200);
}
// race options grouped by super race
$raceGroups = [];
foreach ($RACES as $id => [$n, $s]) $raceGroups[$s][$id] = $n;
ksort($raceGroups);
$range = fn($a) => min($a) == max($a) ? min($a) : min($a) . '–' . max($a);
$onlineChar = 0; foreach ($players as $p) if (!empty($p['logged'])) $onlineChar = (int)$p['id'];
?>
<?php if ($detail): $g = monsterGrades($detail); $mgfx = $MONS[$detail['id']][2] ?? $detail['gfxID']; ?>
<section>
	<a href="<?= e($backUrl) ?>" style="float:right">← Volver a la búsqueda</a>
	<h2><?= e(monsterName($detail['id'], $detail['name'])) ?> <?= addButton($detail['id'], array_column($g, 0)) ?></h2>
	<p style="color:#aaa">ID <button type="button" class="copy" data-id="<?= (int)$detail['id'] ?>" title="Copiar ID"><?= (int)$detail['id'] ?></button>
		· <?= e(raceName($MONS[$detail['id']][1] ?? -1)) ?><?= $detail['isBoss'] ? ' · <b class="badge">Jefe</b>' : '' ?><?= $detail['isArchmonster'] ? ' · <b class="badge">Archimonstruo</b>' : '' ?></p>
	<div class="item-img mob-img"><embed type="application/x-shockwave-flash" src="swf.php?k=mob&amp;g=<?= (int)$mgfx ?>" width="180" height="180"></div>
	<p>💰 <?= (int)$detail['minKamas'] ?>–<?= (int)$detail['maxKamas'] ?> kamas · <?= $detail['capturable'] ? '🪤 Capturable' : 'No capturable' ?><?= $detail['aggroDistance'] > 0 ? ' · ⚠️ Agresivo (' . (int)$detail['aggroDistance'] . ' casillas)' : '' ?></p>
	<h3>Grados</h3>
	<div class="scroll"><table>
		<tr><th>Nv.</th><th>💗 PV</th><th>⭐ PA</th><th>👣 PM</th><th>XP</th><th title="Resistencias % neutral / tierra / fuego / agua / aire">⚪🟤🔥💧🌪️ Res.</th><th title="Esquiva PA / PM">🛡️ Esq.</th></tr>
		<?php foreach ($g as [$lvl, $pv, $pa, $pm, $xp, $res, $dpa, $dpm]): ?>
		<tr><td><?= $lvl ?></td><td><?= $pv ?></td><td><?= $pa ?></td><td><?= $pm ?></td><td><?= $xp ?></td><td><?= implode(' / ', $res) ?></td><td><?= $dpa ?> / <?= $dpm ?></td></tr>
		<?php endforeach; ?>
	</table></div>
	<?php $q = $jiva->prepare('SELECT * FROM drops WHERE monsterId = ? ORDER BY percentGrade1 DESC'); $q->execute([$detail['id']]); $drops = $q->fetchAll(PDO::FETCH_ASSOC); if ($drops): ?>
	<h3>Botín</h3>
	<table>
		<tr><th>Objeto</th><th>Probabilidad</th></tr>
		<?php foreach ($drops as $d): $pc = array_map(fn($i) => (float)$d["percentGrade$i"], [1, 2, 3, 4, 5]); $pc = array_slice($pc, 0, max(1, count($g))); ?>
		<tr><td><a href="?buscar=1&amp;type=all&amp;ver=<?= (int)$d['objectId'] ?>"><?= e(itemInfo($d['objectId'])[0]) ?></a>
			<?php if ($d['ceil'] > 0): ?><br><small>Requiere <?= (int)$d['ceil'] ?> de prospección en el grupo</small><?php endif; ?></td>
			<td><?= min($pc) == max($pc) ? (+min($pc)) . '%' : (+min($pc)) . '–' . (+max($pc)) . '%' ?></td></tr>
		<?php endforeach; ?>
	</table>
	<?php endif; ?>
</section>
<script>window.RufflePlayer = window.RufflePlayer || {}; window.RufflePlayer.config = { splashScreen: false, unmuteOverlay: 'hidden', contextMenu: 'off', backgroundColor: '#2b2720' };</script>
<script src="https://cdn.jsdelivr.net/npm/@ruffle-rs/ruffle@0.8.0-nightly.2026.11.8/ruffle.js"></script>
<?php else: ?>
<section>
	<a href="./" style="float:right">← Volver</a>
	<h2>👾 Buscar monstruos</h2>
	<form method="get" class="search">
		<input type="hidden" name="monstruos" value="1">
		<label>Nombre o ID <input name="q" value="<?= e($f['q']) ?>" placeholder="ej. jalató, 101…"></label>
		<div class="grid">
			<label>Raza <select name="race"><option value="">Todas</option>
				<?php foreach ($raceGroups as $s => $races): ?>
				<optgroup label="<?= e($SUPER[$s] ?? 'Otros') ?>">
					<?php if (isset($SUPER[$s])): ?><option value="s<?= (int)$s ?>"<?= $f['race'] === "s$s" ? ' selected' : '' ?>>Todas: <?= e($SUPER[$s]) ?></option><?php endif; ?>
					<?php asort($races); foreach ($races as $id => $n): ?><option value="<?= (int)$id ?>"<?= $f['race'] === (string)$id ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
				</optgroup>
				<?php endforeach; ?>
			</select></label>
			<label>Nivel mín <input type="number" name="lmin" min="1" max="2000" value="<?= e($f['lmin']) ?>"></label>
			<label>Nivel máx <input type="number" name="lmax" min="1" max="2000" value="<?= e($f['lmax']) ?>"></label>
			<label>Ordenar por <select name="sort">
				<?php foreach (['level' => 'Nivel ↑', 'level_desc' => 'Nivel ↓', 'name' => 'Nombre', 'id' => 'ID', 'pv' => 'Más vida'] as $k => $n): ?>
				<option value="<?= $k ?>"<?= $f['sort'] === $k ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?>
			</select></label>
		</div>
		<label class="check"><input type="checkbox" name="boss" value="1"<?= $f['boss'] ? ' checked' : '' ?>> Solo jefes</label>
		<label class="check"><input type="checkbox" name="archi" value="1"<?= $f['archi'] ? ' checked' : '' ?>> Solo archimonstruos</label>
		<button>Buscar</button> <a href="?monstruos=1" style="margin-left:8px">Limpiar</a>
	</form>
</section>
<?php if ($searched): ?>
<section>
	<h3 style="margin-top:0"><?= $total ?> monstruo<?= $total == 1 ? '' : 's' ?><?= $total > 200 ? ' · mostrando 200, afina los filtros' : '' ?></h3>
	<table class="results">
		<tr><th>ID</th><th>Monstruo</th><th>Nv.</th><th>PV</th><th></th></tr>
		<?php foreach ($results as $m): ?>
		<tr>
			<td><button type="button" class="copy" data-id="<?= (int)$m['id'] ?>" title="Copiar ID"><?= (int)$m['id'] ?></button></td>
			<td><a href="<?= e($backUrl . '&ver=' . (int)$m['id']) ?>"><?= e($m['name']) ?></a><br><small><?= e(raceName($m['race'])) ?><?= $m['isBoss'] ? ' · Jefe' : '' ?><?= $m['isArchmonster'] ? ' · Archimonstruo' : '' ?></small></td>
			<td><?= $range($m['levels']) ?></td>
			<td><?= $range(array_column($m['g'], 1)) ?></td>
			<td><?= addButton($m['id'], $m['levels']) ?></td>
		</tr>
		<?php endforeach; ?>
	</table>
</section>
<?php endif; ?>
<?php endif; ?>

<section id="group" hidden>
	<h3 style="margin-top:0">Grupo a aparecer <small>(máx. 8)</small></h3>
	<table id="group-list"></table>
	<p>Comando para la consola (Ctrl + tecla bajo Esc): <br><code id="group-cmd"></code> <button type="button" id="group-copy" class="plus">Copiar</button></p>
	<?php if ($players): ?>
	<form method="post" class="give" id="spawn">
		<input type="hidden" name="action" value="spawn"><input type="hidden" name="group" id="group-data">
		<label>Personaje <select name="char"><?php foreach ($players as $p): ?><option value="<?= (int)$p['id'] ?>"<?= (int)$p['id'] === $onlineChar ? ' selected' : '' ?>><?= e($p['name']) ?><?= !empty($p['logged']) ? ' 🟢' : '' ?></option><?php endforeach; ?></select></label>
		<button style="margin:0">👾 Aparecer donde está el personaje</button>
	</form>
	<small>El personaje tiene que estar conectado (🟢). El grupo aparece en su celda en unos segundos y desaparece al combatirlo o al reiniciar el servidor.</small>
	<?php else: ?><p><small>Entra con tu cuenta para hacerlos aparecer sin usar la consola.</small></p><?php endif; ?>
	<button type="button" id="group-clear" style="background:#555;color:#eee">Vaciar grupo</button>
</section>
<script>
// Spawn group builder, kept in this browser between pages
const store = { get() { try { return JSON.parse(localStorage.getItem('spawnGroup')) || []; } catch { return []; } },
	set(v) { try { localStorage.setItem('spawnGroup', JSON.stringify(v)); } catch {} } };
let group = store.get();
const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
function render() {
	const box = document.getElementById('group');
	box.hidden = !group.length;
	document.getElementById('group-list').innerHTML = group.map((m, i) => `<tr><td>${esc(m.name)} <small>#${m.id}</small></td><td><select data-i="${i}" aria-label="Nivel">
		<option value="">Cualquier nivel (${m.levels[0]}–${m.levels[m.levels.length - 1]})</option>
		${m.levels.map(l => `<option value="${l}"${m.level == l ? ' selected' : ''}>Nivel ${l}</option>`).join('')}</select></td>
		<td><button type="button" class="plus" data-del="${i}" title="Quitar">✕</button></td></tr>`).join('');
	const data = group.map(m => m.level ? `${m.id},${m.level},${m.level}` : `${m.id},${m.levels[0]},${m.levels[m.levels.length - 1]}`).join(';');
	document.getElementById('group-cmd').textContent = 'SPAWN ' + data;
	const field = document.getElementById('group-data'); if (field) field.value = data;
	store.set(group);
}
document.addEventListener('click', e => {
	const add = e.target.closest('.addmob'), del = e.target.closest('[data-del]');
	if (add) {
		if (group.length >= 8) return alert('Un grupo puede tener como máximo 8 monstruos.');
		group.push({ id: +add.dataset.id, name: add.dataset.name, levels: add.dataset.levels.split(',').map(Number).sort((a, b) => a - b), level: '' });
		render(); add.textContent = '✓'; setTimeout(() => add.textContent = '＋', 800);
	}
	if (del) { group.splice(+del.dataset.del, 1); render(); }
});
document.addEventListener('change', e => { if (e.target.dataset.i !== undefined) { group[+e.target.dataset.i].level = e.target.value; render(); } });
document.getElementById('group-clear').addEventListener('click', () => { group = []; render(); });
document.getElementById('group-copy').addEventListener('click', e => navigator.clipboard?.writeText(document.getElementById('group-cmd').textContent).then(() => { e.target.textContent = '✓'; setTimeout(() => e.target.textContent = 'Copiar', 1200); }));
render();
for (const b of document.querySelectorAll('.copy')) b.addEventListener('click', () => {
	navigator.clipboard?.writeText(b.dataset.id).then(() => { b.textContent = '✓ copiado'; setTimeout(() => b.textContent = b.dataset.id, 1200); });
});
</script>
