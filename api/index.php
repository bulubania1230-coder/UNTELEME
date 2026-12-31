<?php
ini_set('display_errors','0');
function crash($m){if(!headers_sent()){http_response_code(500);header('Content-Type: application/json');}echo json_encode(['ok'=>false,'error'=>'PHP: '.substr($m,0,200)]);}
set_exception_handler(function($e){crash($e->getMessage().' (line '.$e->getLine().')');});
register_shutdown_function(function(){$e=error_get_last();if($e&&in_array($e['type'],[E_ERROR,E_PARSE,E_COMPILE_ERROR]))crash($e['message'].' (line '.$e['line'].')');});
const CHUNK = 4000000;
// PRIVATE repo me hi rakhna. Ye keys kisi ko mat dena.
const DB_URL = 'https://apks-5c4b8-default-rtdb.firebaseio.com';
const DB_SECRET = 'ytyw8IlhJAYW0bbVnIaiP234p41yRRi0qNEyncXq';
const APP_KEY = 'DDyHBxFR17hBdl48NRQWir2R2OOXXmXHbNIYd2Pu';
function out($d,$c=200){http_response_code($c);header('Content-Type: application/json');echo json_encode($d);exit;}
function fail($m,$c=400){out(['ok'=>false,'error'=>$m],$c);}
function fb($method,$path,$body=null,$head=[]){
  static $h; $h=$h?:curl_init(); curl_reset($h);
  $secret=DB_SECRET;$url=DB_URL;
  curl_setopt_array($h,[CURLOPT_URL=>"$url/untele/$path.json?auth=".urlencode($secret),CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_HTTPHEADER=>$head]);
  if($body!==null) curl_setopt($h,CURLOPT_POSTFIELDS,json_encode($body));
  $r=curl_exec($h);$c=curl_getinfo($h,CURLINFO_HTTP_CODE);
  if($c==412) return false;
  if($r===false||$c!=200) fail('Firebase error '.$c.': '.($c==401?'DB_SECRET galat ya delete ho gaya':($c==404?'DB_URL galat':substr((string)($r?:curl_error($h)),0,120))),500);
  return json_decode($r,true);
}
function db($cmd,$k,$v=null,...$o){
  switch($cmd){
    case 'GET': $x=fb('GET',$k); if(is_array($x)) return (($x['exp']??0)>time())?$x['v']:null; return $x;
    case 'SET':
      if(($o[0]??'')==='NX') return fb('PUT',$k,$v,['if-match: null_etag'])!==false;
      return fb('PUT',$k,($o[0]??'')==='EX'?['v'=>$v,'exp'=>time()+$o[1]]:$v);
    case 'DEL': return fb('DELETE',$k);
    case 'INCR': fb('PUT',$k,['.sv'=>['increment'=>1]]); return (int)fb('GET',$k);
  }
}
function get($k){$v=db('GET',$k);return $v?json_decode($v,true):null;}
function put($k,$v){db('SET',$k,json_encode($v));}
function key32(){return hash('sha256',APP_KEY,true);}
function enc($s){$iv=random_bytes(12);$c=openssl_encrypt($s,'aes-256-gcm',key32(),1,$iv,$tag);return base64_encode($iv.$tag.$c);}
function dec($s){$b=base64_decode($s);return openssl_decrypt(substr($b,28),'aes-256-gcm',key32(),1,substr($b,0,12),substr($b,12,16));}
function tg($token,$method,$p=[]){
  $h=curl_init("https://api.telegram.org/bot$token/$method");
  curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>1,CURLOPT_POSTFIELDS=>$p,CURLOPT_TIMEOUT=>50]);
  return json_decode((string)curl_exec($h),true)?:['ok'=>false,'description'=>'Telegram se connect nahi hua'];
}
function bots($u){return $u['bots']??(!empty($u['bot'])?[['bot'=>$u['bot'],'chat'=>$u['chat'],'title'=>$u['title']??'','botname'=>$u['botname']??'']]:[]);}
function setBots($u,$l){
  foreach(['bot','chat','title','botname'] as $x){if($l)$u[$x]=$l[0][$x];else unset($u[$x]);}
  $u['bots']=$l;put('u:'.$u['name'],$u);
}
function sendChunk($u,$name){
  $f=$_FILES['file']??null;
  if(!$f||$f['error']||$f['size']>CHUNK) fail('File nahi mili ya 4 MB se badi hai');
  if(empty($u['bot'])) fail('Pehle Telegram bot connect karo');
  $l=bots($u);$i=isset($_POST['i'])?abs((int)$_POST['i']):random_int(0,999);$b=$l[$i%count($l)];
  $r=tg(dec($b['bot']),'sendDocument',['chat_id'=>$b['chat'],'disable_content_type_detection'=>'true',
    'document'=>new CURLFile($f['tmp_name'],'application/octet-stream',$name)]);
  if(!$r['ok']) out(['ok'=>false,'error'=>$r['description'],'retry'=>$r['parameters']['retry_after']??0],400);
  $m=$r['result'];$d=$m['document']??$m['video']??$m['animation']??$m['audio']??$m['sticker']??null;
  if(!$d) fail('Telegram ne file save nahi ki');
  return ['id'=>$b['bot'].'~'.$d['file_id'],'size'=>$f['size'],'bots'=>count($l)];
}
function saveFile($u,$name,$parts){
  $id=bin2hex(random_bytes(12));
  $name=mb_substr(basename(str_replace(["\r","\n",'"','\\'],'_',$name)),0,150)?:'file';
  $f=['id'=>$id,'name'=>$name,'size'=>array_sum(array_column($parts,'size')),'parts'=>array_column($parts,'id'),'bot'=>$u['bot'],'time'=>time()];
  put("f:$id",$f);fb('POST','uf:'.$u['name'],['id'=>$id,'name'=>$name,'size'=>$f['size'],'time'=>$f['time']]);
  $l='https://'.$_SERVER['HTTP_HOST']."/d/$id";return ['ok'=>true,'id'=>$id,'link'=>$l,'url'=>$l];
}
function logit($n,$m){fb('POST',"log:$n",['m'=>$m,'t'=>time()]);}
function files($n){
  $r=[];foreach(array_reverse(array_values(fb('GET',"uf:$n")?:[])) as $f){$f['link']='https://'.$_SERVER['HTTP_HOST'].'/d/'.$f['id'];$r[]=$f;}
  return $r;
}
function stream($f,$n){
  $x=$f['parts'][$n]??'';$box=$f['bot'];if(strpos($x,'~')!==false)[$box,$x]=explode('~',$x,2);
  $t=dec($box);$r=tg($t,'getFile',['file_id'=>$x]);
  if(!$r['ok']) fail('File available nahi hai',404);
  $h=curl_init("https://api.telegram.org/file/bot$t/".$r['result']['file_path']);
  curl_setopt($h,CURLOPT_RETURNTRANSFER,1);$data=curl_exec($h);
  if($data===false||curl_getinfo($h,CURLINFO_HTTP_CODE)!=200) fail('Download fail',502);
  header('Content-Type: application/octet-stream');header('X-Content-Type-Options: nosniff');
  header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($f['name']));
  echo $data;exit;
}
function login($name){
  $s=bin2hex(random_bytes(32));db('SET',"s:$s",$name,'EX',2592000);
  setcookie('sid',$s,['expires'=>time()+2592000,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
  out(['ok'=>true]);
}

$a=$_GET['a']??'';$id=preg_replace('/[^a-f0-9]/','',$_GET['id']??'');
$in=json_decode(file_get_contents('php://input'),true)?:[];

if(preg_match('#/api/(v1|upload)(/|\?|$)#',$_SERVER['REQUEST_URI']??'')) $a='v1';

if($a==='d'||$a==='part'){
  $f=get("f:$id");if(!$f) fail('Link galat hai',404);
  if($a==='part') stream($f,(int)($_GET['n']??0));
  if(count($f['parts'])==1) stream($f,0);
  $j=json_encode(['id'=>$id,'n'=>count($f['parts']),'name'=>$f['name']],JSON_HEX_TAG|JSON_HEX_AMP);
  header('Content-Type: text/html; charset=utf-8');
  echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>body{font-family:system-ui;text-align:center;padding:40px 16px;color:#17356b;background:linear-gradient(160deg,#e3f2ff,#fff,#ffe3f1)}button{font:inherit;padding:14px 30px;border:0;border-radius:14px;color:#fff;background:linear-gradient(90deg,#1f6fe5,#ff5fa8)}</style><main class="card center"><h2>UNTELE ❄️</h2><p>'.htmlspecialchars($f['name']).'</p><button id="go">⬇️ Download</button><p id="s"></p></main><script>const F='.$j.';
async function part(i){for(let t=0;;t++){try{const r=await fetch(`/api/index.php?a=part&id=${F.id}&n=${i}`);if(!r.ok)throw 0;return await r.blob()}catch(e){if(t>5)throw e;await new Promise(r=>setTimeout(r,3000*(t+1)))}}}
go.onclick=async()=>{let w;try{if(window.showSaveFilePicker)w=await (await showSaveFilePicker({suggestedName:F.name})).createWritable()}catch(e){if(e.name==="AbortError")return}
go.disabled=true;try{const b=[];for(let i=0;i<F.n;i++){s.textContent="Download "+Math.floor(i/F.n*100)+"%";const p=await part(i);if(w)await w.write(p);else b.push(p)}
if(w)await w.close();else{const l=document.createElement("a");l.href=URL.createObjectURL(new Blob(b));l.download=F.name;l.textContent="Save nahi hua? Yahan dabao";s.after(l);l.click()}s.textContent="Download 100% ✅"}catch(e){s.textContent="Fail hua, dobara try karo";go.disabled=false}}</script>';
  exit;
}

if($a==='v1'){
  header('Access-Control-Allow-Origin: *');header('Access-Control-Allow-Headers: *, Authorization');header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
  if($_SERVER['REQUEST_METHOD']==='OPTIONS') exit;
  $k='';
  foreach(['HTTP_X_API_KEY','HTTP_API_KEY','HTTP_APIKEY','HTTP_UPLOAD_KEY','HTTP_X_UPLOAD_KEY','HTTP_KEY','HTTP_AUTHORIZATION'] as $h) if(!$k) $k=$_SERVER[$h]??'';
  foreach(['key','api_key','apikey','apiKey','upload_key','uploadKey','token'] as $h) if(!$k) $k=$_POST[$h]??$_GET[$h]??$in[$h]??'';
  $k=is_string($k)&&preg_match('/ut_[a-f0-9]{48}/',$k,$m)?$m[0]:'';
  if(!$k) fail('API key nahi mili. Header X-API-Key me ya URL me ?key=ut_... bhejo',401);
  $n=preg_match('/^ut_[a-f0-9]{48}$/',$k)?db('GET',"k:$k"):null;
  if(empty($_FILES['file'])&&$_FILES) $_FILES['file']=reset($_FILES);
  if(!$n) fail('Galat API key',401);
  $u=get("u:$n");$do=$_GET['do']??'';
  if($do==='info'){$l=files($n);out(['ok'=>true,'user'=>$n,'connected'=>!empty($u['bot']),'bot'=>$u['botname']??'','channel'=>$u['title']??'','files'=>count($l),'bytes'=>array_sum(array_column($l,'size'))]);}
  if($do==='chunk') out(['ok'=>true]+sendChunk($u,preg_replace('/[^\w.\- ]/u','_',$_POST['name']??'file')));
  if($do==='finish'){
    $p=$in['parts']??[];
    if(!$p||count($p)>537||empty($u['bot'])) fail('Upload adhura hai');
    out(saveFile($u,(string)($in['name']??'file'),$p));
  }
  if($_SERVER['REQUEST_METHOD']==='POST'){
    // bina multipart wale app: poori body hi file hai, naam ?name= se
    if(empty($_FILES)&&!$in&&($raw=file_get_contents('php://input'))!==''){
      $tmp=tempnam('/tmp','u');file_put_contents($tmp,$raw);
      $_FILES['file']=['tmp_name'=>$tmp,'name'=>(string)($_GET['name']??'file.bin'),'size'=>strlen($raw),'error'=>0];
    }
    if(empty($_FILES['file'])) fail('File nahi mili: multipart/form-data me field "file" bhejo, ek request me 4 MB tak');
    $p=sendChunk($u,basename($_FILES['file']['name']??'file'));
    out(saveFile($u,$_FILES['file']['name'],[$p]));
  }
  out(['ok'=>true,'files'=>files($n)]);
}

if($_SERVER['REQUEST_METHOD']==='POST'&&($_SERVER['HTTP_X_APP']??'')!=='1') fail('Not allowed',403);

if($a==='register'||$a==='login'){
  if($_SERVER['REQUEST_METHOD']!=='POST') fail('POST only',405);
  $n=strtolower(trim($in['username']??''));$p=(string)($in['password']??'');
  if(!preg_match('/^[a-z0-9_]{3,20}$/',$n)||strlen($p)<8) fail('Username 3-20 (a-z, 0-9, _) aur password 8+ letters ka ho');
  $rk='rl:'.hash('sha256',$_SERVER['HTTP_X_FORWARDED_FOR']??'').'_'.floor(time()/600);
  if(db('INCR',$rk)>20) fail('Bahut baar try kiya, 10 minute ruko',429);
  if($a==='register'){
    $k='ut_'.bin2hex(random_bytes(24));
    $u=['name'=>$n,'pass'=>password_hash($p,PASSWORD_DEFAULT),'key'=>$k];
    if(!db('SET',"u:$n",json_encode($u),'NX')) fail('Ye username pehle se liya hua hai');
    db('SET',"k:$k",$n);login($n);
  }
  $u=get("u:$n");
  if(!$u||!password_verify($p,$u['pass'])) fail('Username ya password galat',401);
  login($n);
}

$s=preg_replace('/[^a-f0-9]/','',(string)($_COOKIE['sid']??''));$n=$s?db('GET',"s:$s"):null;
if(!$n) fail('Login karo',401);
$u=get("u:$n");

if($a==='me') out(['bots'=>array_map(function($b){return ['bot'=>$b['botname'],'channel'=>$b['title']];},bots($u)),'log'=>array_slice(array_reverse(array_values(fb('GET',"log:$n")?:[])),0,8),'ok'=>true,'name'=>$n,'key'=>$u['key'],'channel'=>$u['title']??'','bot'=>$u['botname']??'']);
if($a==='files') out(['ok'=>true,'files'=>files($n)]);
if($_SERVER['REQUEST_METHOD']!=='POST') fail('POST only',405);
if($a==='logout'){db('DEL',"s:$s");out(['ok'=>true]);}
if($a==='newkey'){
  db('DEL','k:'.$u['key']);$u['key']='ut_'.bin2hex(random_bytes(24));
  put("u:$n",$u);db('SET','k:'.$u['key'],$n);out(['ok'=>true]);
}
if($a==='disconnect'){$l=bots($u);array_splice($l,(int)($in['i']??0),1);setBots($u,$l);logit($n,'Bot disconnect hua');out(['ok'=>true]);}
if($a==='connect'){
  $t=trim($in['token']??'');$c=trim($in['chat']??'');
  if(!preg_match('/^\d+:[\w-]{30,}$/',$t)) fail('Bot token galat hai');
  $me=tg($t,'getMe');if(!$me['ok']) fail('Bot token galat hai');
  $chat=tg($t,'getChat',['chat_id'=>$c]);if(!$chat['ok']) fail('Channel nahi mila. Bot ko admin banaya?');
  if($chat['result']['type']!=='channel') fail('Ye channel nahi hai');
  $m=tg($t,'getChatMember',['chat_id'=>$c,'user_id'=>$me['result']['id']]);
  if(!$m['ok']||$m['result']['status']!=='administrator'||empty($m['result']['can_post_messages'])) fail('Bot ko admin banao aur Post Messages ON karo');
  $name=$me['result']['username'];
  $l=array_values(array_filter(bots($u),function($b)use($name){return $b['botname']!==$name;}));
  if(count($l)>=3) fail('Sirf 3 bot connect ho sakte hain, pehle ek disconnect karo');
  $l[]=['bot'=>enc($t),'chat'=>$chat['result']['id'],'title'=>$chat['result']['title'],'botname'=>$name];
  setBots($u,$l);logit($n,'Bot @'.$name.' connect hua');out(['ok'=>true]);
}
fail('Not found',404);
