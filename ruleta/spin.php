<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

// 1) Buffer para evitar basura/espacios rompiendo JSON
ob_start();

// 2) Capturar errores en vez de imprimirlos
ini_set('display_errors', '0');
error_reporting(E_ALL);

$collectedErrors = array();

set_error_handler(function($severity, $message, $file, $line) use (&$collectedErrors) {
  // Guardamos el error, pero NO imprimimos nada
  $collectedErrors[] = array(
    "severity" => $severity,
    "message" => $message,
    "file" => basename($file),
    "line" => $line
  );
  return true; // manejado
});

// 3) Capturar fatal errors y responder JSON sí o sí
register_shutdown_function(function() use (&$collectedErrors) {
  $err = error_get_last();
  if ($err && in_array($err['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
    // Limpiar cualquier salida previa
    if (ob_get_length()) ob_clean();
    echo json_encode(array(
      "ok" => false,
      "error" => "Fatal error en spin.php",
      "fatal" => array(
        "type" => $err['type'],
        "message" => $err['message'],
        "file" => basename($err['file']),
        "line" => $err['line']
      ),
      "warnings" => $collectedErrors
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
  }
});

function respond($arr) {
  // Asegurar JSON limpio
  if (ob_get_length()) ob_clean();
  echo json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

/* ===== Asegurar storage ===== */
if (!is_dir(STORAGE_DIR)) {
  @mkdir(STORAGE_DIR, 0777, true);
}

/* ===== Crear settings.json si no existe ===== */
if (!file_exists(SETTINGS_FILE)) {
  $default = array(
    "wheel_numbers" => range(1, 32),
    "winner_number" => 15,
    "mode" => "turns", // turns | probability
    "rules" => array(
      array("min_players"=>1, "max_players"=>14, "win_probability"=>50),
      array("min_players"=>15, "max_players"=>15, "win_probability"=>100)
    ),
    "turns" => array(
      "enabled" => true,
      "win_every" => 10,
      "win_on" => 10,
      "reset_cycle" => true
    )
  );
  @file_put_contents(SETTINGS_FILE, json_encode($default, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/* ===== Crear contador si no existe ===== */
if (!file_exists(TURNS_COUNTER_FILE)) {
  @file_put_contents(TURNS_COUNTER_FILE, json_encode(array("turn"=>0), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/* ===== Leer payload JSON ===== */
$raw = file_get_contents('php://input');
$payload = json_decode($raw ? $raw : '{}', true);
if (!is_array($payload)) $payload = array();

$players = isset($payload['players']) ? (int)$payload['players'] : 1;
if ($players < 1) $players = 1;

$excluded = (isset($payload['excluded']) && is_array($payload['excluded'])) ? $payload['excluded'] : array();
$excluded_int = array();
foreach ($excluded as $x) $excluded_int[] = (int)$x;

/* ===== Leer settings ===== */
$settingsText = @file_get_contents(SETTINGS_FILE);
$settings = json_decode($settingsText ? $settingsText : '{}', true);
if (!is_array($settings)) {
  respond(array("ok"=>false, "error"=>"settings.json inválido o vacío", "warnings"=>$collectedErrors));
}

$numbers = (isset($settings['wheel_numbers']) && is_array($settings['wheel_numbers'])) ? $settings['wheel_numbers'] : range(1, 12);
$winner  = isset($settings['winner_number']) ? (int)$settings['winner_number'] : 7;
$mode    = (isset($settings['mode']) && $settings['mode']==='probability') ? 'probability' : 'turns';
$rules   = (isset($settings['rules']) && is_array($settings['rules'])) ? $settings['rules'] : array();
$turnsCfg = (isset($settings['turns']) && is_array($settings['turns'])) ? $settings['turns'] : array("enabled"=>true,"win_every"=>10,"win_on"=>10,"reset_cycle"=>true);

/* ===== Disponibles ===== */
$available = array();
foreach ($numbers as $n) {
  $n = (int)$n;
  if (!in_array($n, $excluded_int, true)) $available[] = $n;
}
if (count($available) === 0) {
  respond(array("ok"=>false, "error"=>"No quedan números disponibles", "warnings"=>$collectedErrors));
}

/* ===== Probabilidad ===== */
function probabilityForPlayers($players, $rules) {
  foreach ($rules as $r) {
    $min = isset($r['min_players']) ? (int)$r['min_players'] : 1;
    $max = isset($r['max_players']) ? (int)$r['max_players'] : 999999;
    if ($players >= $min && $players <= $max) {
      $p = isset($r['win_probability']) ? (int)$r['win_probability'] : 0;
      if ($p < 0) $p = 0;
      if ($p > 100) $p = 100;
      return $p;
    }
  }
  return 0;
}

/* ===== Turn counter ===== */
$counterText = @file_get_contents(TURNS_COUNTER_FILE);
$counter = json_decode($counterText ? $counterText : '{}', true);
if (!is_array($counter)) $counter = array("turn"=>0);

$counter['turn'] = isset($counter['turn']) ? ((int)$counter['turn'] + 1) : 1;
$currentTurn = (int)$counter['turn'];

/* ===== Decidir si forzar ganador ===== */
$forceWin = false;

if ($mode === 'turns' && !empty($turnsCfg['enabled'])) {
  $winEvery = isset($turnsCfg['win_every']) ? (int)$turnsCfg['win_every'] : 10;
  $winOn    = isset($turnsCfg['win_on']) ? (int)$turnsCfg['win_on'] : $winEvery;
  if ($winEvery < 1) $winEvery = 1;
  if ($winOn < 1) $winOn = 1;
  if ($winOn > $winEvery) $winOn = $winEvery;

  $posInCycle = (($currentTurn - 1) % $winEvery) + 1;
  $forceWin = ($posInCycle === $winOn);
} else {
  $prob = probabilityForPlayers($players, $rules);
  $roll = mt_rand(1, 100);
  $forceWin = ($roll <= $prob);
}

if ($forceWin && !in_array($winner, $available, true)) $forceWin = false;

$chosen = $forceWin ? $winner : $available[mt_rand(0, count($available)-1)];

/* ===== Guardar contador ===== */
@file_put_contents(TURNS_COUNTER_FILE, json_encode($counter, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

respond(array(
  "ok" => true,
  "number" => (int)$chosen,
  "turn" => $currentTurn,
  "forced" => $forceWin,
  "mode" => $mode,
  "warnings" => $collectedErrors
));
