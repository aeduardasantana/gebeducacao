<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function resposta(int $codigo, array $dados): void {
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','POST'], true)) {
    header('Allow: GET, POST');
    resposta(405,['ok'=>false]);
}
$keys = ['eja','tecnicos','profissionalizantes','tecnico-competencia','graduacao','pos-mba','mestrado','doutorado','pos-doutorado'];
// Configuração e dados exclusivamente fora de public_html.
if (!preg_match('~^(.+)/public_html(?:/|$)~', __DIR__, $m)) {
    resposta(503,['ok'=>false,'ready'=>false]);
}
$dir = realpath($m[1].'/.geb-educacao/oportunidades');
$public = realpath($m[1].'/public_html');
if ($dir === false || $public === false || $dir === $public ||
    strpos($dir,$public.DIRECTORY_SEPARATOR) === 0 || !is_writable($dir)) {
    resposta(503,['ok'=>false,'ready'=>false]);
}
$config = $dir.'/grupos.json';
$grupos = is_file($config) && !is_link($config) ? json_decode((string)@file_get_contents($config),true) : null;
if (!is_array($grupos)) resposta(503,['ok'=>false,'ready'=>false]);
foreach ($keys as $key) {
    $url = $grupos[$key] ?? null;
    if (!is_string($url) || !preg_match('~^https://chat\.whatsapp\.com/[A-Za-z0-9_-]+(?:\?[^\s]*)?$~D',$url)) {
        resposta(503,['ok'=>false,'ready'=>false]);
    }
}
$file = $dir.'/contatos.jsonl';
if (is_link($file) || (file_exists($file) && (!is_file($file) || !is_writable($file)))) {
    resposta(503,['ok'=>false,'ready'=>false]);
}
if ($method === 'GET') resposta(200,['ok'=>true,'ready'=>true]);
if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== 'https://gebeducacao.grupoeduardabispo.com.br') {
    resposta(403,['ok'=>false]);
}
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) resposta(415,['ok'=>false]);
$raw = file_get_contents('php://input',false,null,0,8193);
if ($raw === false || strlen($raw)>8192) resposta(413,['ok'=>false]);
$d = json_decode($raw,true);
if (!is_array($d)) resposta(400,['ok'=>false]);
$nome = is_string($d['nome'] ?? null) ? trim($d['nome']) : '';
$tel = $d['whatsapp'] ?? '';
$nivel = $d['nivel'] ?? '';
if (strlen($nome)<2 || strlen($nome)>400 || !preg_match('//u',$nome) || preg_match('/[\x00-\x1f\x7f]/',$nome) ||
    !is_string($tel) || !preg_match('/^55[1-9][0-9]9[0-9]{8}$/D',$tel) ||
    !is_string($nivel) || !in_array($nivel,$keys,true) || ($d['aceite'] ?? null)!==true ||
    ($d['versaoAviso'] ?? '') !== '2026-12-02-v1' || !empty($d['website'])) {
    resposta(422,['ok'=>false]);
}
$origem=[];
foreach (['utm_source','utm_medium','utm_campaign','utm_content','utm_term'] as $key) {
    $value=$d['origem'][$key] ?? null;
    if (is_string($value)) $origem[$key]=substr($value,0,200);
}
$registro=['id'=>bin2hex(random_bytes(16)), 'dataHora'=>gmdate('c'),'nome'=>$nome,'whatsapp'=>$tel,
    'nivel'=>$nivel,'aceite'=>true,'versaoAviso'=>'2026-12-02-v1','origem'=>$origem];
$line=json_encode($registro,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE)."\n";
umask(0077);
$fp=@fopen($file,'c+b');
if (!$fp) resposta(503,['ok'=>false]);
if (!flock($fp,LOCK_EX)) {fclose($fp);resposta(503,['ok'=>false]);}
@chmod($file,0600);
$ok=false;
if (fseek($fp,0,SEEK_END)===0) {
    $start=ftell($fp);
    if ($start!==false) {
        $ok=fwrite($fp,$line)===strlen($line) && fflush($fp);
        if ($ok && function_exists('fsync')) $ok=fsync($fp);
        if (!$ok) {@ftruncate($fp,$start);@fflush($fp);}
    }
}
flock($fp,LOCK_UN);
fclose($fp);
if (!$ok) resposta(503,['ok'=>false]);
resposta(200,['ok'=>true,'groupUrl'=>$grupos[$nivel]]);
