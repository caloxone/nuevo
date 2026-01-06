<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

session_start();
$raw = file_get_contents('php://input');
$data = json_decode($raw ? $raw : '{}', true);
$pin = isset($data['pin']) ? (string)$data['pin'] : '';

if ($pin === ADMIN_PIN) {
  $_SESSION['is_admin'] = true;
  echo json_encode(array("ok"=>true));
  exit;
}
echo json_encode(array("ok"=>false));
