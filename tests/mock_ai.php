<?php
// Mock OmniRoute untuk tes lokal. Perilaku diatur lewat tests/tmp/mode.
$mode = trim((string)@file_get_contents(__DIR__ . '/tmp/mode'));
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer testkey') { http_response_code(401); echo '{}'; exit; }
header('Content-Type: application/json');
$say = fn($c) => print(json_encode(['choices' => [['message' => ['content' => $c]]]]));
switch ($mode) {
  case 'ok': $say("```json\n" . json_encode(['saran' => [['barang_id' => 4, 'jumlah' => 2, 'alasan' => 'pensil'], ['barang_id' => 5, 'jumlah' => 1, 'alasan' => 'hapus']], 'ringkasan' => 'Paket praktikum']) . "\n```"); break;
  case 'invented': $say(json_encode(['saran' => [['barang_id' => 999, 'jumlah' => 1, 'alasan' => 'x'], ['barang_id' => 4, 'jumlah' => 1, 'alasan' => 'ok']]])); break;
  case 'overbudget': $say(json_encode(['saran' => [['barang_id' => 9, 'jumlah' => 1], ['barang_id' => 4, 'jumlah' => 50], ['barang_id' => 3, 'jumlah' => 2]]])); break;
  case 'garbage': $say('maaf saya tidak mengerti'); break;
  case 'fail500': http_response_code(500); echo '{"error":"boom secret"}'; break;
  case 'slow': sleep(4); $say('{"saran":[]}'); break;
  case 'onlyinvented': $say(json_encode(['saran' => [['barang_id' => 777, 'jumlah' => 1]]])); break;
  default: http_response_code(500);
}
