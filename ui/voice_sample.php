<?php
// Read-only local sample playback. Never calls a voice service or serves arbitrary paths.
require __DIR__ . '/common.php';
require_once __DIR__ . '/../lib/npc_voices.php';
$name = $_GET['name'] ?? '';
if (!is_string($name) || !preg_match(NPC_VOICE_SAMPLE_PATTERN,$name)) { http_response_code(404); exit; }
$config = ui_config();
$db = $config !== null ? ui_database($config) : null;
if ($db === null || schema_problem($db) !== null) { http_response_code(404); exit; }
$r = @pg_query_params($db,'SELECT bytes,sha256 FROM ex_voice_samples WHERE name=$1',[$name]);
$row = $r === false ? false : pg_fetch_assoc($r);
$dir = npc_voice_samples_dir();
$path = $dir . '/' . $name . '.wav';
if (!$row || is_link($dir) || is_link($path) || !is_file($path) || @filesize($path)!==(int)$row['bytes'] || (int)$row['bytes']>NPC_VOICE_MAX_SAMPLE_BYTES) { http_response_code(404); exit; }
$data = @file_get_contents($path,false,null,0,NPC_VOICE_MAX_SAMPLE_BYTES+1);
if ($data === false || hash('sha256',$data)!==$row['sha256'] || npc_voice_sniff($data)!=='wav') { http_response_code(404); exit; }
session_write_close();
header('Content-Type: audio/wav');
header('Content-Length: ' . strlen($data));
header('Content-Disposition: inline; filename="' . $name . '.wav"');
echo $data;
