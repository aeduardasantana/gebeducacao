<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function resposta(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
const GEB_ENDPOINT = 'https://script.google.com/macros/s/AKfycby_LcmRiab_MX_Ck9VPeWHuXWgjRJnf5MN2sNHYkU6C_3VgV7uy53chhp9DDVggyzqmJg/exec';
const GEB_ORIGIN = 'https://gebeducacao.grupoeduardabispo.com.br';
function gebSecret(): string {
    $env = getenv('GEB_PROXY_SECRET');
    if (is_string($env) && preg_match('/^[a-zA-Z0-9-]{64,256}$/D', $env)) return $env;
    if (!preg_match('~^(.+)/public_html(?:/|$)~', __DIR__, $m)) return '';
    $root = realpath($m[1].'/public_html');
    $file = realpath($m[1].'/.geb-educacao/oportunidades/proxy.key');
    if (!$root || !$file || strpos($file, $root.DIRECTORY_SEPARATOR) === 0 || !is_file($file)) return '';
    $key = trim((string) @file_get_contents($file, false, null, 0, 512));
    return preg_match('/^[a-zA-Z0-9-]{64,256}$/D', $key) ? $key : '';
}
function gebHttp(string $url, ?string $body): array {
    $curl = curl_init($url);
    if ($curl === false) throw new RuntimeException('transport');
    $opts = [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>false,
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>35,
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS];
    if ($body !== null) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = $body;
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json', 'Accept: application/json'];
    }
    curl_setopt_array($curl,$opts);
    $data=curl_exec($curl);
    $status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);
    $redirect=(string)curl_getinfo($curl,CURLINFO_REDIRECT_URL);
    curl_close($curl);
    if (!is_string($data) || strlen($data)>65536) throw new RuntimeException('transport');
    return [$status,$data,$redirect];
}
function gebCall(array $payload, string $secret): array {
    $json=json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $ts=(string)(int)floor(microtime(true)*1000);
    $env=json_encode(['payload'=>$json,'timestamp'=>$ts,'signature'=>hash_hmac('sha256',$ts.'.'.$json,$secret)],JSON_THROW_ON_ERROR);
    [$status,$data,$location]=gebHttp(GEB_ENDPOINT,$env);
    if (in_array($status,[301,302,303],true)) {
        $parts=parse_url($location);
        if (!$parts || ($parts['scheme']??'')!=='https' || ($parts['host']??'')!=='script.googleusercontent.com' ||
            isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) throw new RuntimeException('redirect');
        // O Google ContentService entrega a resposta por GET, sem reenviar o corpo assinado.
        [$status,$data]=gebHttp($location,null);
    }
    if ($status!==200) throw new RuntimeException('upstream');
    $result=json_decode($data,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($result)) throw new RuntimeException('response');
    return $result;
}
$method=$_SERVER['REQUEST_METHOD']??'';
if (!in_array($method,['GET','POST'],true)) {header('Allow: GET, POST');resposta(405,['ok'=>false]);}
if ($method==='POST' && ($_SERVER['HTTP_ORIGIN']??'')!==GEB_ORIGIN) resposta(403,['ok'=>false]);
$secret=gebSecret();
if ($secret==='' || !function_exists('curl_init')) resposta(503,['ok'=>false,'ready'=>false]);
try {
    if ($method==='GET') {
        $r=gebCall(['action'=>'health'],$secret);
        if (($r['ok']??false)!==true) resposta(503,['ok'=>false,'ready'=>false]);
        resposta(200,['ok'=>true,'ready'=>($r['ready']??false)===true,'version'=>$r['version']??'']);
    }
    if (stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0) resposta(415,['ok'=>false]);
    $raw=file_get_contents('php://input',false,null,0,8193);
    if (!is_string($raw)||strlen($raw)>8192) resposta(413,['ok'=>false]);
    $d=json_decode($raw,true);
    if (!is_array($d)) resposta(400,['ok'=>false]);
    $nome=is_string($d['nome']??null)?trim($d['nome']):'';
    $tel=$d['whatsapp']??'';$nivel=$d['nivel']??'';$rid=$d['requestId']??'';
    $keys=['eja','tecnicos','profissionalizantes','tecnico-competencia','graduacao','pos-mba','mestrado','doutorado','pos-doutorado'];
    if (strlen($nome)<2||strlen($nome)>400||!preg_match('//u',$nome)||preg_match('/[\x00-\x1f\x7f]/',$nome)||
        !is_string($tel)||!preg_match('/^55[1-9][0-9]9[0-9]{8}$/D',$tel)||
        !is_string($nivel)||!in_array($nivel,$keys,true)||!is_string($rid)||!preg_match('/^[a-f0-9-]{16,64}$/iD',$rid)||
        ($d['aceite']??null)!==true||($d['versaoAviso']??'')!=='2026-12-02-v1'||!empty($d['website'])) resposta(422,['ok'=>false]);
    $source=[];
    foreach (['utm_source','utm_medium','utm_campaign','utm_content','utm_term'] as $k) {
        $v=$d['origem'][$k]??null;
        if (is_string($v)) $source[$k]=substr($v,0,200);
    }
    $payload=['nome'=>$nome,'whatsapp'=>$tel,'nivel'=>$nivel,'aceite'=>true,'versaoAviso'=>'2026-12-02-v1','origem'=>$source,'requestId'=>$rid];
    $result=gebCall($payload,$secret);
    if (($result['ok']??false)!==true) resposta(503,['ok'=>false]);
    $url=$result['groupUrl']??'';
    if (!is_string($url)||!preg_match('~^https://chat\.whatsapp\.com/[A-Za-z0-9_-]+(?:\?[^\s#]*)?$~D',$url)) resposta(502,['ok'=>false]);
    resposta(200,['ok'=>true,'groupUrl'=>$url,'eventId'=>$result['eventId']??'']);
} catch (Throwable $error) {
    // Não registrar payload, telefone, convites ou segredo.
    resposta(503,['ok'=>false,'ready'=>false]);
}
