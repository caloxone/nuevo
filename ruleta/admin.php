<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
session_start();

if (empty($_SESSION['is_admin'])) {
  http_response_code(403);
  echo "Acceso denegado";
  exit;
}

$settings = json_decode(@file_get_contents(SETTINGS_FILE), true);
if (!is_array($settings)) {
  $settings = [
    "wheel_numbers" => range(1, 12),
    "winner_number" => 7,
    "mode" => "turns",
    "rules" => [],
    "turns" => ["enabled"=>true,"win_every"=>10,"win_on"=>10,"reset_cycle"=>true]
  ];
}

$ok = null; $err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $winner = (int)($_POST['winner_number'] ?? 7);
  $mode = ($_POST['mode'] ?? 'turns') === 'probability' ? 'probability' : 'turns';

  $wheelRaw = trim((string)($_POST['wheel_numbers'] ?? '1,2,3,4,5,6,7,8,9,10,11,12'));
  $wheel = array_values(array_filter(array_map('intval', preg_split('/\s*,\s*/', $wheelRaw))));
  if (count($wheel) < 2) {
    $err = "La ruleta debe tener al menos 2 números.";
  } else {
    // Turnos
    $turnEnabled = isset($_POST['turn_enabled']);
    $winEvery = max(1, (int)($_POST['win_every'] ?? 10));
    $winOn = max(1, (int)($_POST['win_on'] ?? $winEvery));
    if ($winOn > $winEvery) $winOn = $winEvery;
    $resetCycle = isset($_POST['reset_cycle']);

    // Probabilidad
    $mins = $_POST['min_players'] ?? [];
    $maxs = $_POST['max_players'] ?? [];
    $pros = $_POST['win_probability'] ?? [];
    $rules = [];
    for ($i=0; $i<count($mins); $i++) {
      $min = max(1, (int)$mins[$i]);
      $max = (int)$maxs[$i];
      if ($max < $min) $max = $min;
      $pro = (int)$pros[$i];
      if ($pro < 0) $pro = 0;
      if ($pro > 100) $pro = 100;
      $rules[] = ["min_players"=>$min,"max_players"=>$max,"win_probability"=>$pro];
    }

    $new = [
      "wheel_numbers" => $wheel,
      "winner_number" => $winner,
      "mode" => $mode,
      "rules" => $rules,
      "turns" => [
        "enabled" => $turnEnabled,
        "win_every" => $winEvery,
        "win_on" => $winOn,
        "reset_cycle" => $resetCycle
      ]
    ];

    if (!is_dir(__DIR__ . '/storage')) @mkdir(__DIR__ . '/storage', 0777, true);
    $saved = file_put_contents(SETTINGS_FILE, json_encode($new, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    if ($saved === false) $err = "No se pudo guardar settings.json (permisos).";
    else { $ok = "Guardado."; $settings = $new; }
  }
}

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$rules = $settings['rules'] ?? [];
if (count($rules) === 0) {
  $rules = [
    ["min_players"=>1,"max_players"=>14,"win_probability"=>50],
    ["min_players"=>15,"max_players"=>15,"win_probability"=>100]
  ];
}
$turns = $settings['turns'] ?? ["enabled"=>true,"win_every"=>10,"win_on"=>10,"reset_cycle"=>true];
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Admin Ruleta</title>
  <style>
    body{font-family:system-ui,Arial;background:#0b1220;color:#e8eefc;margin:0;display:flex;justify-content:center;}
    .wrap{width:min(820px,96vw);padding:18px;}
    h1{margin:8px 0 12px;}
    .card{background:#121a2b;border:1px solid rgba(255,255,255,.08);border-radius:14px;padding:14px;margin:10px 0;}
    label{display:block;font-size:13px;opacity:.9;margin:10px 0 6px;}
    input,select{width:100%;padding:10px 12px;border-radius:12px;border:1px solid rgba(255,255,255,.12);background:#0e1628;color:#fff;}
    table{width:100%;border-collapse:collapse;margin-top:10px;}
    th,td{padding:10px;border-bottom:1px solid rgba(255,255,255,.08);text-align:left;}
    .row{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
    .btns{display:flex;gap:10px;margin-top:12px;flex-wrap:wrap;}
    button{border:0;border-radius:12px;padding:10px 14px;font-weight:800;cursor:pointer;}
    .save{background:#22c55e;color:#05210f;}
    .add{background:#60a5fa;color:#071427;}
    .logout{background:#ef4444;color:#250707;}
    .msg{padding:10px 12px;border-radius:12px;margin:10px 0;}
    .ok{background:rgba(34,197,94,.15);border:1px solid rgba(34,197,94,.25);}
    .err{background:rgba(239,68,68,.15);border:1px solid rgba(239,68,68,.25);}
    .mini{font-size:12px;opacity:.75}
    .check{display:flex; align-items:center; gap:10px; margin-top:10px;}
    .check input{width:auto;}
  </style>
</head>
<body>
<div class="wrap">
  <h1>Admin — Trampas de la Ruleta</h1>
  <div class="mini">Modo turnos: el turno ganador (ej: cada 10, gana en el #10).</div>

  <?php if ($ok): ?><div class="msg ok"><?= h($ok) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="msg err"><?= h($err) ?></div><?php endif; ?>

  <form method="post" class="card">
    <div class="row">
      <div>
        <label>Número ganador (designado)</label>
        <input name="winner_number" type="number" value="<?= h($settings['winner_number'] ?? 7) ?>">
      </div>
      <div>
        <label>Números de la ruleta (coma)</label>
        <input name="wheel_numbers" value="<?= h(implode(',', $settings['wheel_numbers'] ?? range(1,12))) ?>">
      </div>
    </div>

    <label>Modo de trampa</label>
    <select name="mode">
      <option value="turns" <?= ($settings['mode'] ?? 'turns')==='turns'?'selected':'' ?>>Por turnos (turno ganador)</option>
      <option value="probability" <?= ($settings['mode'] ?? 'turns')==='probability'?'selected':'' ?>>Por probabilidad (según jugadores)</option>
    </select>

    <div class="card" style="margin-top:12px;">
      <h3 style="margin:0 0 10px;">Modo por turnos</h3>
      <div class="check">
        <input type="checkbox" name="turn_enabled" <?= !empty($turns['enabled'])?'checked':'' ?>>
        <div>Activar turnos</div>
      </div>

      <div class="row" style="margin-top:10px;">
        <div>
          <label>Cada cuántos turnos (win_every)</label>
          <input name="win_every" type="number" min="1" value="<?= h($turns['win_every'] ?? 10) ?>">
        </div>
        <div>
          <label>Turno ganador dentro del ciclo (win_on)</label>
          <input name="win_on" type="number" min="1" value="<?= h($turns['win_on'] ?? 10) ?>">
        </div>
      </div>

      <div class="check">
        <input type="checkbox" name="reset_cycle" <?= !empty($turns['reset_cycle'])?'checked':'' ?>>
        <div>Reiniciar ciclo automáticamente</div>
      </div>
    </div>

    <div class="card" style="margin-top:12px;">
      <h3 style="margin:0 0 10px;">Modo por probabilidad</h3>
      <table id="rules">
        <thead><tr><th>Min</th><th>Max</th><th>%</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rules as $r): ?>
          <tr>
            <td><input name="min_players[]" type="number" value="<?= h($r['min_players'] ?? 1) ?>"></td>
            <td><input name="max_players[]" type="number" value="<?= h($r['max_players'] ?? 15) ?>"></td>
            <td><input name="win_probability[]" type="number" min="0" max="100" value="<?= h($r['win_probability'] ?? 50) ?>"></td>
            <td><button type="button" onclick="this.closest('tr').remove()">X</button></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <div class="btns">
        <button type="button" class="add" onclick="addRule()">+ Agregar regla</button>
      </div>
    </div>

    <div class="btns">
      <button type="submit" class="save">Guardar</button>
      <button type="button" class="logout" onclick="logout()">Salir admin</button>
    </div>
  </form>
</div>

<script>
function addRule(){
  const tbody = document.querySelector('#rules tbody');
  const tr = document.createElement('tr');
  tr.innerHTML = `
    <td><input name="min_players[]" type="number" value="1"></td>
    <td><input name="max_players[]" type="number" value="999"></td>
    <td><input name="win_probability[]" type="number" min="0" max="100" value="50"></td>
    <td><button type="button" onclick="this.closest('tr').remove()">X</button></td>
  `;
  tbody.appendChild(tr);
}
async function logout(){
  await fetch('logout.php', {method:'POST'});
  window.location.href = 'index.php';
}
</script>
</body>
</html>
