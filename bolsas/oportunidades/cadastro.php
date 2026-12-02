<?php
// Endpoint anterior desativado: a LP utiliza POST nativo para o Apps Script.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
http_response_code(410);
echo json_encode(['ok'=>false,'code'=>'ENDPOINT_DESATIVADO']);
