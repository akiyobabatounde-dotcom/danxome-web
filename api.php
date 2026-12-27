<?php
/* Danxomè : L'Héritage des Rois — API des profils légers, classements,
   sauvegardes et statistiques anonymes. © 2026 Blessmax Digital.
   Données minimales : pseudo + ville choisis par le joueur. Aucun e-mail,
   téléphone ni mot de passe. L'adresse IP n'est jamais stockée en clair. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
// CORS : autorise le jeu servi depuis jeudanxome.com (GitHub Pages)
$o=$_SERVER['HTTP_ORIGIN']??'';if(in_array($o,['https://jeudanxome.com','https://www.jeudanxome.com'],true)){header('Access-Control-Allow-Origin: '.$o);header('Vary: Origin');header('Access-Control-Allow-Methods: GET, POST, OPTIONS');header('Access-Control-Allow-Headers: Content-Type');header('Access-Control-Max-Age: 86400');}
if(($_SERVER['REQUEST_METHOD']??'')==='OPTIONS'){http_response_code(204);exit;}
// Batailles 3D : bataille.html n'est pas dans la liste du script de mise à jour du serveur ;
// l'API la récupère elle-même depuis le dépôt public à chaque nouvelle version (une seule fois).
(function(){$d=__DIR__;$v=trim((string)@file_get_contents($d.'/version.txt'));if($v==='')return;
  $mk=$d.'/.b3d_version';if(@file_get_contents($mk)===$v&&is_file($d.'/bataille.html'))return;
  if(is_file($d.'/.b3d_lock')&&time()-filemtime($d.'/.b3d_lock')<120)return;@touch($d.'/.b3d_lock');
  $ctx=stream_context_create(['http'=>['timeout'=>20],'https'=>['timeout'=>20]]);
  $h=@file_get_contents('https://raw.githubusercontent.com/akiyobabatounde-dotcom/danxome-web/main/bataille.html?v='.$v,false,$ctx);
  if($h!==false&&strlen($h)>1000000&&strpos($h,'Batailles 3D')!==false){@file_put_contents($d.'/bataille.html.tmp',$h);@rename($d.'/bataille.html.tmp',$d.'/bataille.html');@file_put_contents($mk,$v);}
  @unlink($d.'/.b3d_lock');})();
// Fichier de vérification Android (Digital Asset Links) servi pour /.well-known/assetlinks.json (voir .htaccess)
if (isset($_GET['assetlinks'])) {
  header('Cache-Control: public, max-age=3600');
  echo '[{"relation":["delegate_permission/common.handle_all_urls"],"target":{"namespace":"android_app","package_name":"com.blessmax.danxome","sha256_cert_fingerprints":["5A:43:ED:8E:70:1E:FF:63:4C:A8:BB:A1:0F:1F:30:06:A6:1A:BC:B6:2C:05:47:C0:A3:FC:12:AF:DE:E8:D2:B1"]}}]';
  exit;
}
// Clé admin : empreinte stockée hors du dépôt public (fichier data/admin.hash sur le serveur)
$__ah=@file_get_contents(dirname(__DIR__).'/data/admin.hash');
define('ADMIN_HASH',($__ah&&preg_match('/^[a-f0-9]{64}$/',trim($__ah)))?trim($__ah):str_repeat('0',64));
const CITIES=['Abomey','Cotonou','Porto-Novo','Ouidah','Parakou','Abomey-Calavi','Bohicon','Natitingou','Djougou','Lokossa','Kandi','Savalou','Dassa-Zoumè','Comè','Allada','Pobè','Malanville','Savè','Kétou','Grand-Popo','Autre ville','Hors du Bénin'];
const EVENTS=['open','mission_start','mission_win','mission_loss','battle_win','battle_loss','inf_end','daily_end','profile','season_end','push_sub','push_click'];
function out($a,$code=200){http_response_code($code);echo json_encode($a,JSON_UNESCAPED_UNICODE);exit;}
function fail($m,$code=400){out(['ok'=>false,'error'=>$m],$code);}
$dir=dirname(__DIR__).'/data';if(!is_dir($dir))@mkdir($dir,0700,true);
try{$db=new PDO('sqlite:'.$dir.'/danxome.sqlite');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);}catch(Exception $e){fail('base indisponible',500);}
$db->exec("PRAGMA journal_mode=WAL;
CREATE TABLE IF NOT EXISTS players(id TEXT PRIMARY KEY,token TEXT,code TEXT UNIQUE,pseudo TEXT,pkey TEXT UNIQUE,city TEXT,created INTEGER,save TEXT,save_at INTEGER);
CREATE TABLE IF NOT EXISTS scores(player TEXT,mode TEXT,period TEXT,value INTEGER,at INTEGER,PRIMARY KEY(player,mode,period));
CREATE INDEX IF NOT EXISTS sc_top ON scores(mode,period,value DESC);
CREATE TABLE IF NOT EXISTS stats(day TEXT,ev TEXT,k TEXT,n INTEGER,PRIMARY KEY(day,ev,k));
CREATE TABLE IF NOT EXISTS rate(h TEXT,m INTEGER,n INTEGER,PRIMARY KEY(h,m));
CREATE TABLE IF NOT EXISTS runs(rid TEXT PRIMARY KEY,player TEXT,started INTEGER,ended INTEGER,value INTEGER,waves TEXT,s1 INTEGER,flag TEXT);
CREATE INDEX IF NOT EXISTS runs_p ON runs(player,started);
CREATE TABLE IF NOT EXISTS kv(k TEXT PRIMARY KEY,v TEXT);
CREATE TABLE IF NOT EXISTS tcode(player TEXT,at INTEGER);
CREATE TABLE IF NOT EXISTS tournoi(player TEXT PRIMARY KEY,prenom TEXT,wa TEXT,univ TEXT,consent INTEGER,at INTEGER,joined INTEGER DEFAULT 0);");
// Défi 5 000 F : du ven. 27 nov. 2026 0h au dim. 6 déc. 2026 21h (heure du Bénin)
const ORGA=['bless','bless229','luxe229']; // comptes de l'organisateur : hors concours
const DEFI_START=1795734000;const DEFI_END=1796587200;const DEFI_MIN_S=8; // secondes minimum par vague
const T3D=1796789900; // Garde éternelle passée en 3D (9 déc. 2026)
if(!in_array('iph',$db->query("PRAGMA table_info(runs)")->fetchAll(PDO::FETCH_COLUMN,1)))foreach(["ALTER TABLE runs ADD COLUMN wt TEXT","ALTER TABLE runs ADD COLUMN taps INTEGER","ALTER TABLE runs ADD COLUMN untr INTEGER","ALTER TABLE runs ADD COLUMN wd INTEGER","ALTER TABLE runs ADD COLUMN warn TEXT","ALTER TABLE runs ADD COLUMN iph TEXT","ALTER TABLE players ADD COLUMN iph TEXT"] as $sql){try{$db->exec($sql);}catch(Exception $e){}}

// Tournoi de lancement (19 déc. 2026, amphi Etisalat) : session ouverte et fermée par l'organisateur depuis l'écran de régie
function kvget($db,$k,$d=''){$q=$db->prepare("SELECT v FROM kv WHERE k=?");$q->execute([$k]);$v=$q->fetchColumn();return $v===false?$d:$v;}
function kvset($db,$k,$v){$db->prepare("INSERT INTO kv(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v")->execute([$k,(string)$v]);}
function tstate($db){return ['round'=>(int)kvget($db,'t_round','0'),'start'=>(int)kvget($db,'t_start','0'),'end'=>(int)kvget($db,'t_end','0'),'code'=>kvget($db,'t_code',''),'live'=>(int)kvget($db,'t_live','0')];}
function topen($t){return $t['round']>0&&$t['end']===0;}
function isadmin($in){return hash_equals(ADMIN_HASH,hash('sha256',(string)($in['key']??'')));}
const T_GRACE=180; // secondes laissées après la fermeture pour finir la partie en cours
function chaps($save){$d=json_decode((string)$save,true);if(!is_array($d))return 0;$n=0;foreach(['0','1','2','a0','a1','h0','g0','g1','g2'] as $k){if((int)($d['danxome_cour_s'.$k]??0)>0)$n++;}return $n;}
function s1done($save){$d=json_decode((string)$save,true);if(!is_array($d))return false;$a=json_decode((string)($d['danxome_succes']??''),true);return is_array($a)&&!empty($a['saison']);}
// limitation de débit : 90 requêtes par minute et par appareil (IP hachée, jamais stockée en clair)
$m=intdiv(time(),60);$h=hash('sha256',($_SERVER['REMOTE_ADDR']??'').'|'.date('Y-m-d').'|danxome');
// le Ludo en ligne interroge le serveur toutes les 1,5 s : compteur séparé, plus large (joueurs derrière le même WiFi)
$__lu=strpos((string)((json_decode(file_get_contents('php://input')?:'[]',true)['a'])??($_GET['a']??'')),'lu_')===0;if($__lu)$h=hash('sha256',$h.'|ludo');
$db->prepare("INSERT INTO rate(h,m,n) VALUES(?,?,1) ON CONFLICT(h,m) DO UPDATE SET n=n+1")->execute([$h,$m]);
$q=$db->prepare("SELECT n FROM rate WHERE h=? AND m=?");$q->execute([$h,$m]);if((int)$q->fetchColumn()>($__lu?600:90))fail('trop de requêtes',429);
if(random_int(0,50)===0)$db->prepare("DELETE FROM rate WHERE m<?")->execute([$m-5]);
$in=json_decode(file_get_contents('php://input')?:'[]',true)?:[];$in=array_merge($_GET,$in);
$a=$in['a']??'';
function norm($s){$s=mb_strtolower($s,'UTF-8');$s=strtr($s,['0'=>'o','1'=>'i','3'=>'e','4'=>'a','5'=>'s','7'=>'t','8'=>'b','@'=>'a','$'=>'s']);return preg_replace('/[^a-z]/','',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$s)?:$s);}
function badword($p){$n=norm($p);foreach(['merde','putain','pute','connard','connasse','salope','encule','nique','batard','bite','couille','fuck','shit','bitch','nazi','hitler','pede','negre','nigga','nigger','admin','blessmax','danxome'] as $w){if(strpos($n,$w)!==false)return true;}return false;}
function auth($db,$in){$id=$in['id']??'';$tk=$in['token']??'';if(!preg_match('/^[a-f0-9]{16}$/',$id)||!preg_match('/^[a-f0-9]{32}$/',$tk))fail('profil invalide',401);
  $q=$db->prepare("SELECT * FROM players WHERE id=?");$q->execute([$id]);$p=$q->fetch(PDO::FETCH_ASSOC);
  if(!$p||!hash_equals($p['token'],hash('sha256',$tk)))fail('profil invalide',401);return $p;}
function newcode(){$al='ABCDEFGHJKMNPQRSTUVWXYZ23456789';$c='';for($i=0;$i<8;$i++)$c.=$al[random_int(0,strlen($al)-1)];return 'DAN-'.substr($c,0,4).'-'.substr($c,4);}
function addstat($db,$ev,$k){$db->prepare("INSERT INTO stats(day,ev,k,n) VALUES(?,?,?,1) ON CONFLICT(day,ev,k) DO UPDATE SET n=n+1")->execute([date('Y-m-d'),$ev,$k]);}
// ---- Appareil utilisé pour chaque partie (anti-triche) : modèle, système, navigateur ; aucune donnée personnelle ----
if(!in_array('dev',$db->query("PRAGMA table_info(runs)")->fetchAll(PDO::FETCH_COLUMN,1))){try{$db->exec("ALTER TABLE runs ADD COLUMN dev TEXT");}catch(Exception $e){}}
function devlabel($in){$ua=substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,400);$d=is_array($in['dev']??null)?$in['dev']:[];
  $cl=function($v,$n=40){return substr(trim(preg_replace('/[^\p{L}\p{N} ._\-\/()]/u','',(string)$v)),0,$n);};
  $os='Autre';$ver='';
  if(preg_match('/Android\s*([\d.]+)?/',$ua,$m)){$os='Android';$ver=$m[1]??'';}
  elseif(preg_match('/iPhone|iPad|iPod/',$ua,$m)){$os=$m[0]==='iPad'?'iPad':'iPhone';if(preg_match('/OS (\d+)[_.](\d+)/',$ua,$m2))$ver=$m2[1].'.'.$m2[2];}
  elseif(strpos($ua,'Windows')!==false)$os='Windows';elseif(strpos($ua,'Macintosh')!==false)$os='Mac';elseif(strpos($ua,'CrOS')!==false)$os='Chromebook';elseif(strpos($ua,'Linux')!==false)$os='Linux';
  if(!empty($d['pv'])&&$os==='Android')$ver=$cl($d['pv'],12);
  $br='Navigateur';foreach(['wv'=>'App Android','SamsungBrowser'=>'Samsung Internet','OPR'=>'Opera','Opera'=>'Opera','Edg'=>'Edge','Firefox'=>'Firefox','FxiOS'=>'Firefox','CriOS'=>'Chrome','Chrome'=>'Chrome','Safari'=>'Safari'] as $k=>$v){if($k==='wv'?preg_match('/; wv\)/',$ua):strpos($ua,$k.'/')!==false){$br=$v;break;}}
  $model=$cl($d['m']??'');if($model===''&&preg_match('/Android [\d.]+; ([^;)]+)/',$ua,$m)&&strlen(trim($m[1]))>1&&trim($m[1])!=='K')$model=$cl($m[1]);
  $tp=(int)($d['tp']??-1);$mob=!empty($d['mob'])||preg_match('/Mobi|Android|iPhone|iPad/',$ua);
  $pc=in_array($os,['Windows','Mac','Linux','Chromebook'],true)&&!$mob&&$tp<=0;
  $l=($pc?'💻 PC · ':'📱 ').$os.($ver!==''?' '.$ver:'').($model!==''?' · '.$model:'').' · '.$br;
  if(!empty($d['sw'])&&!empty($d['sh']))$l.=' · écran '.(int)$d['sw'].'×'.(int)$d['sh'];
  if(!empty($d['wd']))$l.=' · 🤖 automatisé';
  return [$l,$pc];}
// ---- Notifications « Le saviez-vous ? » : une anecdote d'histoire chaque soir vers 19 h (heure du Bénin) ----
// Aucune donnée personnelle : on garde seulement l'adresse technique d'envoi fournie par le navigateur.
// La clé privée VAPID est créée sur le serveur (data/vapid.pem) et ne figure jamais dans le dépôt public.
const ANEC=[["Les Gedevi d'abord", "Avant le Danxomè, le plateau d'Abomey était habité par les Gedevi. Les gens venus d'Allada, vers 1600, ont dû négocier leur place."], ["« Dans le ventre de Dan »", "Selon la tradition, le chef Dan se moqua : « Faut-il m'ouvrir le ventre pour t'y bâtir une maison ? » Le palais fut bâti sur lui : Dan-xo-mè."], ["Un nom peut-être réinventé", "L'historienne Edna Bay pense que l'explication « ventre de Dan » a pu être construite après coup. Même l'histoire d'un nom se discute !"], ["Qui a tué Dan ?", "Les récits ne s'accordent pas : selon les versions, c'est Dakodonou, Houégbadja ou Akaba qui aurait vaincu le chef Dan."], ["L'ancêtre venu d'Allada", "Selon la tradition, une querelle de succession à Allada poussa Do-Aklin à s'installer avec les siens sur le plateau d'Abomey, vers 1600."], ["Le vrai premier roi ?", "Vers 1645, Houégbadja fait d'Abomey le cœur du pouvoir et organise le royaume. Beaucoup le considèrent comme le premier vrai roi."], ["Le premier palais", "Houégbadja bâtit le premier palais d'Abomey. Chaque roi suivant construisit le sien à côté : douze palais pour douze rois."], ["12 rois, 47 hectares", "De 1625 à 1900, douze rois se succèdent à Abomey. Leurs palais couvrent 47 hectares et sont au patrimoine mondial de l'UNESCO depuis 1985."], ["L'histoire écrite sur les murs", "Les bas-reliefs colorés des palais d'Abomey racontent les légendes et les batailles du royaume. Des familles d'artisans comme les Hountondji les réalisaient."], ["Des palais en danger", "Abîmés par une tornade en 1984, les palais d'Abomey furent inscrits sur la liste du patrimoine en péril. Restaurés, ils en sont sortis en 2007."], ["Les jumeaux royaux", "Akaba et Hangbè étaient jumeaux, enfants de Houégbadja. Le garçon né après eux reçut le nom de Dosu… le futur roi Agaja."], ["Le caméléon patient", "L'emblème d'Akaba est le caméléon, qui avance lentement mais sûrement. On le voit encore sur la place Goho, à l'entrée d'Abomey."], ["La campagne de l'Ouémé", "Akaba mène ses grandes guerres dans la vallée de l'Ouémé. Il y meurt vers 1716 : variole, poison ou combat, selon les récits."], ["Hangbè, la reine effacée", "Après la mort d'Akaba, sa jumelle Hangbè gouverne le royaume. Son nom fut longtemps retiré de la liste officielle des rois."], ["Hangbè et les Agojié", "Selon une tradition reprise par le gouvernement béninois, Hangbè aurait créé le corps des Agojié, réorganisé plus tard par Guézo. Les historiens en débattent."], ["La statue de l'Amazone", "Inaugurée le 30 juillet 2022 à Cotonou, la statue de 30 m rend hommage aux Agojié, les femmes guerrières du Danxomè."], ["Dosu devient Agaja", "En 1718, Dosu l'emporte sur Agbo Sassa, le fils d'Akaba, et devient le roi Agaja. (Certaines sources font commencer son règne en 1708.)"], ["Le piège d'Allada", "En 1724, Agaja propose son armée dans une querelle de succession à Allada… puis la retourne contre la ville et s'en empare."], ["Trois jours de combat", "Le 30 mars 1724, l'armée d'Agaja entre dans Allada. Après trois jours de bataille, le roi est tué et le palais incendié."], ["En route vers la mer", "En avril 1724, Agaja prend Godomey, sur la route de la côte. Le Danxomè se rapproche de l'Atlantique."], ["Abomey brûlée", "En 1726, l'armée d'Oyo envahit le Danxomè et brûle Abomey. Agaja et ses troupes se cachent dans les marais jusqu'à son départ."], ["Un roi administrateur", "Une fois son territoire en sécurité, Agaja s'attache à réorganiser le royaume : il crée une administration placée sous le contrôle du roi."], ["Savi, 1727", "En 1727, Agaja prend Savi, capitale du royaume de Ouidah. Le roi Huffon s'enfuit : le Danxomè atteint la mer."], ["Un témoin anglais", "En avril 1727, le capitaine anglais William Snelgrave rencontre Agaja. Son journal est l'un des plus anciens témoignages écrits sur le roi."], ["Le navire d'Agaja", "Pour rappeler l'arrivée du Danxomè à la mer et sa rencontre avec les Européens, Agaja prit un navire européen comme emblème."], ["Un royaume doublé", "Entre 1724 et 1727, Agaja a plus que doublé le territoire du Danxomè et lui a ouvert la côte atlantique."], ["Une page sombre", "Maître de Ouidah, le Danxomè entre au cœur de la traite atlantique, qui déporta des millions d'Africains. Les historiens débattent encore du rôle d'Agaja."], ["La terre brûlée", "Face à la cavalerie d'Oyo, Agaja cache son trésor, détruit les vivres et vide les villes. Affamée, l'armée ennemie finit par repartir."], ["Le tribut de 1730", "Après les invasions de 1728, 1729 et 1730, Agaja accepte de payer tribut à Oyo. Le Danxomè le restera jusqu'en 1823."], ["Le sacrifice de Hwanjile", "Selon la tradition, Oyo exigea un fils d'Agaja. Seule Hwanjile accepta de laisser partir le sien : Tegbessou, futur roi. Suite en Saison 2…"]];
const ANEC_START='2026-12-05';const PUSH_H1=19;const PUSH_H2=22;
const PUSH_HOSTS='/^(fcm\.googleapis\.com|android\.googleapis\.com|updates\.push\.services\.mozilla\.com|[a-z0-9.\-]*push\.apple\.com|[a-z0-9.\-]*notify\.windows\.com|[a-z0-9.\-]*push\.services\.mozilla\.com)$/';
$db->exec("CREATE TABLE IF NOT EXISTS push_subs(endpoint TEXT PRIMARY KEY,created INTEGER,fails INTEGER DEFAULT 0);
CREATE TABLE IF NOT EXISTS push_log(day TEXT PRIMARY KEY,at INTEGER,n INTEGER DEFAULT 0,ok INTEGER DEFAULT 0,gone INTEGER DEFAULT 0,num INTEGER);");
function bj_day(){return gmdate('Y-m-d',time()+3600);}
function anec_today(){$n=intdiv(strtotime(bj_day().' 00:00:00 UTC')-strtotime(ANEC_START.' 00:00:00 UTC'),86400);$n=(($n%count(ANEC))+count(ANEC))%count(ANEC);return [$n,ANEC[$n]];}
function b64u($s){return rtrim(strtr(base64_encode($s),'+/','-_'),'=');}
function vapid_keys(){$f=dirname(__DIR__).'/data/vapid.pem';
  if(!is_file($f)){$k=openssl_pkey_new(['curve_name'=>'prime256v1','private_key_type'=>OPENSSL_KEYTYPE_EC]);if(!$k)return null;openssl_pkey_export($k,$pem);
    $h=@fopen($f,'x');if($h){fwrite($h,$pem);fclose($h);@chmod($f,0600);}}
  $k=openssl_pkey_get_private((string)@file_get_contents($f));if(!$k)return null;$d=openssl_pkey_get_details($k);if(empty($d['ec']['x']))return null;
  return [$k,"\x04".str_pad($d['ec']['x'],32,"\0",STR_PAD_LEFT).str_pad($d['ec']['y'],32,"\0",STR_PAD_LEFT)];}
function der2raw($der){$o=2;if(ord($der[1])&0x80)$o+=ord($der[1])&0x7f;$out='';for($i=0;$i<2;$i++){$o++;$l=ord($der[$o]);$o++;$v=substr($der,$o,$l);$o+=$l;$out.=str_pad(ltrim($v,"\0"),32,"\0",STR_PAD_LEFT);}return $out;}
function vapid_jwt($k,$aud){$h=b64u(json_encode(['typ'=>'JWT','alg'=>'ES256']));$c=b64u(json_encode(['aud'=>$aud,'exp'=>time()+12*3600,'sub'=>'mailto:contact@blessmaxdigital.com'],JSON_UNESCAPED_SLASHES));
  if(!openssl_sign("$h.$c",$sig,$k,OPENSSL_ALGO_SHA256))return null;return "$h.$c.".b64u(der2raw($sig));}
function push_ok_endpoint($e){$u=parse_url((string)$e);return strlen((string)$e)<1000&&($u['scheme']??'')==='https'&&preg_match(PUSH_HOSTS,strtolower($u['host']??''));}
// Envoi sans contenu : le service worker du jeu récupère lui-même l'anecdote du jour (pas de chiffrement de données nécessaire)
function push_send($db,$endpoints){$vk=vapid_keys();if(!$vk)return [0,0];[$k,$pub]=$vk;$jwts=[];$ok=0;$gone=0;
  foreach(array_chunk($endpoints,50) as $chunk){$mh=curl_multi_init();$hs=[];
    foreach($chunk as $e){$u=parse_url($e);$aud=$u['scheme'].'://'.$u['host'];$jwts[$aud]=$jwts[$aud]??vapid_jwt($k,$aud);if(!$jwts[$aud])continue;
      $ch=curl_init($e);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>8,
        CURLOPT_HTTPHEADER=>['TTL: 43200','Urgency: normal','Topic: anecdote','Authorization: vapid t='.$jwts[$aud].', k='.b64u($pub),'Content-Length: 0']]);
      curl_multi_add_handle($mh,$ch);$hs[$e]=$ch;}
    do{$st=curl_multi_exec($mh,$run);if($run)curl_multi_select($mh,1);}while($run&&$st==CURLM_OK);
    foreach($hs as $e=>$ch){$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_multi_remove_handle($mh,$ch);curl_close($ch);
      if($code>=200&&$code<300){$ok++;$db->prepare("UPDATE push_subs SET fails=0 WHERE endpoint=?")->execute([$e]);}
      elseif($code===404||$code===410){$gone++;$db->prepare("DELETE FROM push_subs WHERE endpoint=?")->execute([$e]);}
      else{$db->prepare("UPDATE push_subs SET fails=fails+1 WHERE endpoint=?")->execute([$e]);}}
    curl_multi_close($mh);}
  $db->exec("DELETE FROM push_subs WHERE fails>=6");return [$ok,$gone];}
// Déclenchement automatique : la première requête reçue entre 19 h et 22 h (heure du Bénin) envoie l'anecdote du jour, une seule fois par jour
function push_maybe($db){$hb=(int)gmdate('G',time()+3600);if($hb<PUSH_H1||$hb>=PUSH_H2)return;$day=bj_day();
  $q=$db->prepare("INSERT OR IGNORE INTO push_log(day,at) VALUES(?,?)");$q->execute([$day,time()]);if($q->rowCount()!==1)return;
  if(function_exists('fastcgi_finish_request'))@fastcgi_finish_request();ignore_user_abort(true);@set_time_limit(240);
  $eps=$db->query("SELECT endpoint FROM push_subs")->fetchAll(PDO::FETCH_COLUMN);[$n]=anec_today();
  [$ok,$gone]=$eps?push_send($db,$eps):[0,0];
  $db->prepare("UPDATE push_log SET n=?,ok=?,gone=?,num=? WHERE day=?")->execute([count($eps),$ok,$gone,$n+1,$day]);}
register_shutdown_function(function()use($db){try{push_maybe($db);}catch(Throwable $e){}});
switch($a){
case 'vapid':
  $vk=vapid_keys();if(!$vk)fail('notifications indisponibles',503);out(['ok'=>true,'key'=>b64u($vk[1])]);
case 'psub':
  $e=(string)($in['endpoint']??'');if(!push_ok_endpoint($e))fail('abonnement invalide');
  $q=$db->prepare("INSERT OR IGNORE INTO push_subs(endpoint,created) VALUES(?,?)");$q->execute([$e,time()]);if($q->rowCount())addstat($db,'push_sub','');out(['ok'=>true]);
case 'punsub':
  $db->prepare("DELETE FROM push_subs WHERE endpoint=?")->execute([(string)($in['endpoint']??'')]);out(['ok'=>true]);
case 'anecdote':
  [$n,$x]=anec_today();out(['ok'=>true,'n'=>$n+1,'title'=>$x[0],'body'=>$x[1]]);
case 'ptest':
  if(!isadmin($in))fail('clé invalide',403);$e=(string)($in['endpoint']??'');if(!push_ok_endpoint($e))fail('abonnement invalide');
  $db->prepare("INSERT OR IGNORE INTO push_subs(endpoint,created) VALUES(?,?)")->execute([$e,time()]);[$ok,$gone]=push_send($db,[$e]);out(['ok'=>$ok===1,'envoye'=>$ok,'expire'=>$gone]);

case 'register':
  $p=trim(preg_replace('/\s+/u',' ',(string)($in['pseudo']??'')));$c=(string)($in['city']??'');
  if(!preg_match('/^[\p{L}\p{N} _\-]{3,16}$/u',$p))fail('Le pseudo doit faire 3 à 16 lettres ou chiffres.');
  if(badword($p))fail('Ce pseudo n\'est pas autorisé. Choisis-en un autre.');
  if(!in_array($c,CITIES,true))fail('Ville inconnue.');
  $pk=mb_strtolower($p,'UTF-8');$q=$db->prepare("SELECT 1 FROM players WHERE pkey=?");$q->execute([$pk]);if($q->fetch())fail('Ce pseudo est déjà pris. Choisis-en un autre.');
  $id=bin2hex(random_bytes(8));$tk=bin2hex(random_bytes(16));
  for($i=0;$i<5;$i++){$code=newcode();$q=$db->prepare("SELECT 1 FROM players WHERE code=?");$q->execute([$code]);if(!$q->fetch())break;}
  $db->prepare("INSERT INTO players(id,token,code,pseudo,pkey,city,created,iph) VALUES(?,?,?,?,?,?,?,?)")->execute([$id,hash('sha256',$tk),$code,$p,$pk,$c,time(),$h]);
  addstat($db,'profile',$c);
  out(['ok'=>true,'id'=>$id,'token'=>$tk,'code'=>$code,'pseudo'=>$p,'city'=>$c]);
case 'city':
  $p=auth($db,$in);$c=(string)($in['city']??'');if(!in_array($c,CITIES,true))fail('Ville inconnue.');
  $db->prepare("UPDATE players SET city=? WHERE id=?")->execute([$c,$p['id']]);out(['ok'=>true]);
case 'score':
  $p=auth($db,$in);$mode=(string)($in['mode']??'');$v=(int)($in['value']??0);$per=(string)($in['period']??'all');
  if($mode==='inf'){if($v<0||$v>400)fail('score invalide');$per='all';
    // partie de la Garde éternelle enregistrée dans l'historique (chronométrée par le serveur)
    $rid=(string)($in['rid']??'');
    if(preg_match('/^[a-f0-9]{24}$/',$rid)){
      $q=$db->prepare("SELECT * FROM runs WHERE rid=? AND player=? AND ended IS NULL");$q->execute([$rid,$p['id']]);$r=$q->fetch(PDO::FETCH_ASSOC);
      if($r){$now=time();$dur=$now-(int)$r['started'];$s1=s1done($p['save'])||!empty($in['s1']);
        $w=$in['waves']??[];$w=is_array($w)?array_slice(array_map('intval',$w),0,400):[];
        $taps=max(0,(int)($in['taps']??0));$untr=max(0,(int)($in['untr']??0));$wd=!empty($in['wd'])?1:0;
        $wt=json_decode((string)($r['wt']??'[]'),true)?:[];
        // anti-robot : chaque vague est horodatée par le serveur pendant la partie
        $bot=[];$warn=[];
        if($wd)$bot[]='navigateur automatisé';
        if($v>0&&$taps<$v)$bot[]='trop peu de vrais touchers ('.$taps.' pour '.$v.' vagues)';
        if($untr>3&&$untr>$taps/4)$bot[]='actions simulées par script ('.$untr.')';
        if($v>1&&count($wt)<floor(($v-1)*0.8))$bot[]='vagues non vues par le serveur ('.count($wt).'/'.($v-1).')';
        elseif($v>1&&count($wt)<$v-1)$warn[]='vagues manquées, réseau ? ('.count($wt).'/'.($v-1).')';
        $gaps=[];$prev=0;foreach($wt as $t){$gaps[]=$t-$prev;$prev=$t;}
        if(count($gaps)>=3){$mn=min($gaps);if($mn<4)$warn[]='vague jouée en '.$mn.' s';}
        if(count($gaps)>=8){$avg=array_sum($gaps)/count($gaps);$var=0;foreach($gaps as $g)$var+=($g-$avg)*($g-$avg);$cv=$avg>0?sqrt($var/count($gaps))/$avg:0;if($cv<0.12)$warn[]='rythme trop régulier';}
        // appareil : partie jouée sur ordinateur = à vérifier
        if(strpos((string)($r['dev']??''),'💻')===0)$warn[]='jouée sur ordinateur';
        // rythme inhabituel : beaucoup plus rapide que ses parties précédentes
        if($v>=8){$q2=$db->prepare("SELECT ended-started d,value v FROM runs WHERE player=? AND rid!=? AND ended IS NOT NULL AND value>=8 ORDER BY started DESC LIMIT 20");$q2->execute([$p['id'],$rid]);
          $sv=array_map(function($x){return $x['d']/$x['v'];},$q2->fetchAll(PDO::FETCH_ASSOC));
          if(count($sv)>=3){sort($sv);$med=$sv[intdiv(count($sv),2)];$cur=$dur/$v;if($cur<0.55*$med)$warn[]='rythme inhabituel : '.round($cur).' s/vague contre '.round($med).' habituellement';}}
        $flag='';
        if((int)$r['started']<DEFI_START||$now>DEFI_END)$flag='hors_periode';
        elseif(!$s1)$flag='saison1';
        elseif(in_array($p['pkey'],ORGA,true))$flag='organisateur';
        elseif(!isset($in['taps']))$flag='ancienne_version';
        elseif($bot)$flag='robot';
        elseif($v>0&&$dur<$v*DEFI_MIN_S)$flag='trop_rapide';
        $db->prepare("UPDATE runs SET ended=?,value=?,waves=?,s1=?,flag=?,taps=?,untr=?,wd=?,warn=? WHERE rid=?")->execute([$now,$v,json_encode($w),$s1?1:0,$flag,$taps,$untr,$wd,implode(' · ',array_merge($bot,$warn)),$rid]);
        if($flag===''&&$v>0)$db->prepare("INSERT INTO scores(player,mode,period,value,at) VALUES(?,'defi','d1',?,?) ON CONFLICT(player,mode,period) DO UPDATE SET value=excluded.value,at=excluded.at WHERE excluded.value>scores.value")->execute([$p['id'],$v,$now]);
        $db->prepare("INSERT INTO scores(player,mode,period,value,at) VALUES(?,?,?,?,?) ON CONFLICT(player,mode,period) DO UPDATE SET value=excluded.value,at=excluded.at WHERE excluded.value>scores.value OR scores.value>400")->execute([$p['id'],'inf','all',$v,time()]);
        // Tournoi en salle : partie commencée pendant la session, joueur inscrit et présent (code de la salle)
        $tf='';$T=tstate($db);
        if($T['round']>0&&(int)$r['started']>=$T['start']&&($T['end']===0||((int)$r['started']<=$T['end']&&$now<=$T['end']+T_GRACE))){
          $q=$db->prepare("SELECT joined FROM tournoi WHERE player=?");$q->execute([$p['id']]);$jn=$q->fetchColumn();
          if($jn===false)$tf='non_inscrit';elseif((int)$jn!==$T['round'])$tf='code_salle';
          elseif(in_array($p['pkey'],ORGA,true))$tf='organisateur';elseif($bot)$tf='robot';elseif($v>0&&$dur<$v*DEFI_MIN_S)$tf='trop_rapide';
          if($tf===''&&$v>0)$db->prepare("INSERT INTO scores(player,mode,period,value,at) VALUES(?,'tournoi',?,?,?) ON CONFLICT(player,mode,period) DO UPDATE SET value=excluded.value,at=excluded.at WHERE excluded.value>scores.value")->execute([$p['id'],'t'.$T['round'],$v,$now]);
          if($tf==='')$tf='ok';
        }
        out(['ok'=>true,'defi'=>$flag===''?'ok':$flag,'tournoi'=>$tf,'dur'=>$dur]);
      }
    }
    out(['ok'=>true,'ignored'=>'sans_partie']); // anciens records 2D gardés sur le téléphone : plus comptés au classement
  }
  elseif($mode==='jour'){if($v<0||$v>3000||!preg_match('/^\d{1,8}$/',$per))fail('score invalide');}
  elseif($mode==='b3d'){ // Batailles 3D (campagne historique) : partie chronométrée par le serveur
    $per='all';$won=max(0,min(9,(int)($in['won']??0)));$rid=(string)($in['rid']??'');
    if($v<0||$v>1000*($won+1))fail('score invalide');
    if(!preg_match('/^[a-f0-9]{24}$/',$rid))fail('partie inconnue');
    $q=$db->prepare("SELECT started FROM runs WHERE rid=? AND player=? AND ended IS NULL");$q->execute([$rid,$p['id']]);$st=$q->fetchColumn();
    if($st===false)fail('partie inconnue');$dur=time()-(int)$st;
    $db->prepare("UPDATE runs SET ended=?,value=?,flag=? WHERE rid=?")->execute([time(),$v,'b3d',$rid]);
    if($dur<25*$won+10)fail('partie trop rapide');
    if(in_array($p['pkey'],ORGA,true)){out(['ok'=>true,'orga'=>true]);}
  }
  else fail('mode inconnu');
  $db->prepare("INSERT INTO scores(player,mode,period,value,at) VALUES(?,?,?,?,?) ON CONFLICT(player,mode,period) DO UPDATE SET value=excluded.value,at=excluded.at WHERE excluded.value>scores.value")->execute([$p['id'],$mode,$per,$v,time()]);
  out(['ok'=>true]);
case 'top':
  $mode=(string)($in['mode']??'inf');$per=($mode==='inf'||$mode==='b3d')?'all':(string)($in['period']??'');$city=(string)($in['city']??'');$lim=max(1,min(50,(int)($in['limit']??20)));
  if(!in_array($mode,['inf','jour','b3d'],true))fail('mode inconnu');
  $sql="SELECT p.pseudo,p.city,s.value,(p.pkey IN ('".implode("','",ORGA)."')) orga FROM scores s JOIN players p ON p.id=s.player WHERE s.mode=? AND s.period=?".($mode==='inf'?' AND s.value<=400':'');$args=[$mode,$per];
  if($city!==''){if(!in_array($city,CITIES,true))fail('Ville inconnue.');$sql.=" AND p.city=?";$args[]=$city;}
  $sql.=" ORDER BY s.value DESC,s.at ASC LIMIT $lim";$q=$db->prepare($sql);$q->execute($args);
  $me=null;
  if(!empty($in['id'])&&preg_match('/^[a-f0-9]{16}$/',$in['id'])){
    $q2=$db->prepare("SELECT value FROM scores WHERE player=? AND mode=? AND period=?");$q2->execute([$in['id'],$mode,$per]);$v=$q2->fetchColumn();if($mode==='inf'&&$v!==false&&(int)$v>400)$v=false;
    if($v!==false){$q3=$db->prepare("SELECT COUNT(*) FROM scores WHERE mode=? AND period=? AND value>?".($mode==='inf'?' AND value<=400':''));$q3->execute([$mode,$per,$v]);$me=['value'=>(int)$v,'rank'=>(int)$q3->fetchColumn()+1];}
  }
  $t=$db->prepare("SELECT COUNT(*) FROM scores WHERE mode=? AND period=?".($mode==='inf'?' AND value<=400':''));$t->execute([$mode,$per]);
  out(['ok'=>true,'top'=>$q->fetchAll(PDO::FETCH_ASSOC),'me'=>$me,'total'=>(int)$t->fetchColumn()]);
case 'run':
  $p=auth($db,$in);$rid=bin2hex(random_bytes(12));
  $q=$db->prepare("SELECT COUNT(*) FROM runs WHERE player=? AND started>?");$q->execute([$p['id'],time()-3600]);
  if((int)$q->fetchColumn()>=30)fail('Trop de parties en une heure. Fais une pause et reviens plus tard.',429);
  $db->prepare("DELETE FROM runs WHERE player=? AND ended IS NULL AND started<?")->execute([$p['id'],time()-6*3600]);
  [$dl]=devlabel($in);$db->prepare("INSERT INTO runs(rid,player,started,wt,iph,dev) VALUES(?,?,?,'[]',?,?)")->execute([$rid,$p['id'],time(),$h,$dl]);
  out(['ok'=>true,'rid'=>$rid]);
case 'wave':
  $p=auth($db,$in);$rid=(string)($in['rid']??'');$n=(int)($in['n']??0);
  $q=$db->prepare("SELECT started,wt FROM runs WHERE rid=? AND player=? AND ended IS NULL");$q->execute([$rid,$p['id']]);$r=$q->fetch(PDO::FETCH_ASSOC);
  if(!$r)out(['ok'=>false]);
  $wt=json_decode((string)$r['wt'],true)?:[];
  if(count($wt)<400&&$n===count($wt)+2){$wt[]=time()-(int)$r['started'];$db->prepare("UPDATE runs SET wt=? WHERE rid=?")->execute([json_encode($wt),$rid]);}
  // Classement du tournoi / du live en direct : vagues tenues pendant la partie en cours
  $T=tstate($db);$held=$n-1;
  if($held>0&&topen($T)&&(int)$r['started']>=$T['start']&&!in_array($p['pkey'],ORGA,true)){
    $q=$db->prepare("SELECT joined FROM tournoi WHERE player=?");$q->execute([$p['id']]);$jn=$q->fetchColumn();
    if($jn!==false&&(int)$jn===$T['round'])$db->prepare("INSERT INTO scores(player,mode,period,value,at) VALUES(?,'tournoi',?,?,?) ON CONFLICT(player,mode,period) DO UPDATE SET value=excluded.value,at=excluded.at WHERE excluded.value>scores.value")->execute([$p['id'],'t'.$T['round'],$held,time()]);
  }
  out(['ok'=>true]);
case 'defi':
  $db->exec("DELETE FROM scores WHERE mode='defi' AND player IN (SELECT id FROM players WHERE pkey IN ('".implode("','",ORGA)."'))");
  $r=['ok'=>true,'start'=>DEFI_START,'end'=>DEFI_END,'now'=>time()];
  $r['top']=$db->query("SELECT p.pseudo,p.city,s.value FROM scores s JOIN players p ON p.id=s.player WHERE s.mode='defi' AND s.period='d1' ORDER BY s.value DESC,s.at ASC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
  $r['total']=(int)$db->query("SELECT COUNT(*) FROM scores WHERE mode='defi' AND period='d1'")->fetchColumn();
  $r['me']=null;
  if(!empty($in['id'])&&preg_match('/^[a-f0-9]{16}$/',$in['id'])){
    $q=$db->prepare("SELECT pseudo,city,created,save FROM players WHERE id=?");$q->execute([$in['id']]);$pl=$q->fetch(PDO::FETCH_ASSOC);
    if($pl){$me=['orga'=>in_array(mb_strtolower($pl['pseudo'],'UTF-8'),ORGA,true),'pseudo'=>$pl['pseudo'],'city'=>$pl['city'],'created'=>(int)$pl['created'],'s1'=>s1done($pl['save']),'value'=>null,'rank'=>null];
      $q=$db->prepare("SELECT value,at FROM scores WHERE player=? AND mode='defi' AND period='d1'");$q->execute([$in['id']]);$sc=$q->fetch(PDO::FETCH_ASSOC);
      if($sc){$q=$db->prepare("SELECT COUNT(*) FROM scores WHERE mode='defi' AND period='d1' AND (value>? OR (value=? AND at<?))");$q->execute([$sc['value'],$sc['value'],$sc['at']]);$me['value']=(int)$sc['value'];$me['rank']=(int)$q->fetchColumn()+1;}
      $q=$db->prepare("SELECT COUNT(*) FROM runs WHERE player=? AND ended IS NOT NULL AND started>=?");$q->execute([$in['id'],DEFI_START]);$me['parties']=(int)$q->fetchColumn();
      $r['me']=$me;}
  }
  out($r);
case 'joueur':
  if(!hash_equals(ADMIN_HASH,hash('sha256',(string)($in['key']??''))))fail('clé invalide',403);
  $s=mb_strtolower(trim((string)($in['q']??'')),'UTF-8');if($s==='')fail('pseudo vide');
  $q=$db->prepare("SELECT id,pseudo,city,created,save,save_at,iph FROM players WHERE pkey LIKE ? ORDER BY (pkey=?) DESC,created LIMIT 10");$q->execute(['%'.$s.'%',$s]);$L=[];
  foreach($q->fetchAll(PDO::FETCH_ASSOC) as $i=>$pl){
    $d=json_decode((string)$pl['save'],true)?:[];$ago=json_decode((string)($d['danxome_agojie']??''),true)?:[];
    $q3=$db->prepare("SELECT pseudo FROM players WHERE iph=? AND id!=? AND iph IS NOT NULL");$q3->execute([$pl['iph']??'',$pl['id']]);
    $j=['meme_connexion'=>$q3->fetchAll(PDO::FETCH_COLUMN),'pseudo'=>$pl['pseudo'],'city'=>$pl['city'],'created'=>(int)$pl['created'],'save_at'=>(int)$pl['save_at'],'s1'=>s1done($pl['save']),'inf_save'=>(int)($ago['inf']??0),'parties_garde'=>(int)($ago['games']??0)];
    $q2=$db->prepare("SELECT mode,period,value,at FROM scores WHERE player=? AND mode IN ('inf','defi')");$q2->execute([$pl['id']]);$j['scores']=$q2->fetchAll(PDO::FETCH_ASSOC);
    if($i<3){$q2=$db->prepare("SELECT started,ended,value,s1,flag,waves,wt,taps,untr,wd,warn,dev FROM runs WHERE player=? ORDER BY started DESC LIMIT 300");$q2->execute([$pl['id']]);$j['parties']=$q2->fetchAll(PDO::FETCH_ASSOC);}
    $L[]=$j;}
  out(['ok'=>true,'joueurs'=>$L]);
case 'save':
  $p=auth($db,$in);$d=(string)($in['data']??'');if(strlen($d)>300000)fail('sauvegarde trop grande');json_decode($d);if(json_last_error())fail('sauvegarde invalide');
  $db->prepare("UPDATE players SET save=?,save_at=? WHERE id=?")->execute([$d,time(),$p['id']]);out(['ok'=>true,'at'=>time()]);
case 'load':
  $code=strtoupper(trim((string)($in['code']??'')));if(!preg_match('/^DAN-[A-Z0-9]{4}-[A-Z0-9]{4}$/',$code))fail('Code invalide. Il ressemble à DAN-XXXX-XXXX.');
  $q=$db->prepare("SELECT * FROM players WHERE code=?");$q->execute([$code]);$p=$q->fetch(PDO::FETCH_ASSOC);if(!$p)fail('Aucun profil avec ce code.',404);
  $tk=bin2hex(random_bytes(16));$db->prepare("UPDATE players SET token=? WHERE id=?")->execute([hash('sha256',$tk),$p['id']]);
  out(['ok'=>true,'id'=>$p['id'],'token'=>$tk,'code'=>$p['code'],'pseudo'=>$p['pseudo'],'city'=>$p['city'],'data'=>$p['save'],'at'=>(int)$p['save_at']]);
case 'stat':
  $ev=(string)($in['ev']??'');$k=substr(preg_replace('/[^A-Za-z0-9_\-]/','',(string)($in['k']??'')),0,24);
  if(!in_array($ev,EVENTS,true))fail('évènement inconnu');addstat($db,$ev,$k);out(['ok'=>true]);
case 'stats':
  if(!hash_equals(ADMIN_HASH,hash('sha256',(string)($in['key']??''))))fail('clé invalide',403);
  $r=['ok'=>true];
  $r['joueurs']=(int)$db->query("SELECT COUNT(*) FROM players")->fetchColumn();
  $r['joueurs_par_ville']=$db->query("SELECT city,COUNT(*) n FROM players GROUP BY city ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC);
  $r['par_jour']=$db->query("SELECT day,ev,SUM(n) n FROM stats WHERE day>=date('now','-30 day') GROUP BY day,ev ORDER BY day DESC,ev")->fetchAll(PDO::FETCH_ASSOC);
  $r['missions']=$db->query("SELECT ev,k,SUM(n) n FROM stats WHERE ev IN ('mission_win','mission_loss','battle_win','battle_loss') GROUP BY ev,k ORDER BY k,ev")->fetchAll(PDO::FETCH_ASSOC);
  $r['ouvertures_total']=(int)$db->query("SELECT COALESCE(SUM(n),0) FROM stats WHERE ev='open'")->fetchColumn();
  out($r);
case 'admin':
  if(!hash_equals(ADMIN_HASH,hash('sha256',(string)($in['key']??''))))fail('clé invalide',403);
  $T="'unixepoch','+1 hour'"; // heure du Bénin
  $r=['ok'=>true,'now'=>time()];
  $r['joueurs']=(int)$db->query("SELECT COUNT(*) FROM players")->fetchColumn();
  $r['avec_sauvegarde']=(int)$db->query("SELECT COUNT(*) FROM players WHERE save_at IS NOT NULL")->fetchColumn();
  $r['actifs_7j']=(int)$db->query("SELECT COUNT(*) FROM players WHERE save_at>=".(time()-7*86400))->fetchColumn();
  $r['aujourdhui']=(int)$db->query("SELECT COUNT(*) FROM players WHERE date(created,$T)=date('now','+1 hour')")->fetchColumn();
  $r['inscrits_par_jour']=$db->query("SELECT date(created,$T) day,COUNT(*) n FROM players GROUP BY day ORDER BY day")->fetchAll(PDO::FETCH_ASSOC);
  $r['villes']=$db->query("SELECT city,COUNT(*) n FROM players GROUP BY city ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC);
  $r['activite_par_jour']=$db->query("SELECT day,ev,SUM(n) n FROM stats WHERE day>=date('now','-60 day') GROUP BY day,ev ORDER BY day")->fetchAll(PDO::FETCH_ASSOC);
  $r['totaux']=$db->query("SELECT ev,SUM(n) n FROM stats GROUP BY ev")->fetchAll(PDO::FETCH_KEY_PAIR);
  $r['missions']=$db->query("SELECT k,ev,SUM(n) n FROM stats WHERE ev IN ('mission_start','mission_win','mission_loss','battle_win','battle_loss') GROUP BY k,ev ORDER BY k")->fetchAll(PDO::FETCH_ASSOC);
  $r['classement_inf']=$db->query("SELECT p.pseudo,p.city,s.value,s.at,(p.pkey IN ('".implode("','",ORGA)."')) orga FROM scores s JOIN players p ON p.id=s.player WHERE s.mode='inf' AND s.period='all' AND s.value<=400 ORDER BY s.value DESC,s.at ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
  $r['classement_jour']=$db->query("SELECT p.pseudo,p.city,s.value,s.period,(p.pkey IN ('".implode("','",ORGA)."')) orga FROM scores s JOIN players p ON p.id=s.player WHERE s.mode='jour' AND s.period=(SELECT MAX(period) FROM scores WHERE mode='jour') ORDER BY s.value DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
  $r['defi']=['start'=>DEFI_START,'end'=>DEFI_END];
  $r['classement_defi']=$db->query("SELECT p.pseudo,p.city,s.value,s.at,(SELECT COUNT(*) FROM runs WHERE player=p.id AND started>=".DEFI_START." AND ended IS NOT NULL) parties,(SELECT COUNT(*) FROM runs WHERE player=p.id AND flag IN ('trop_rapide','robot')) suspects,(SELECT COUNT(*) FROM runs WHERE player=p.id AND started>=".DEFI_START." AND flag='' AND warn!='') alertes,(SELECT COUNT(*) FROM players p2 WHERE p2.iph=p.iph AND p2.iph IS NOT NULL) meme_connexion FROM scores s JOIN players p ON p.id=s.player WHERE s.mode='defi' AND s.period='d1' ORDER BY s.value DESC,s.at ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
  $r['parties_suspectes']=$db->query("SELECT p.pseudo,p.city,r.started,r.ended,r.value,r.flag,r.warn FROM runs r JOIN players p ON p.id=r.player WHERE r.flag IN ('trop_rapide','robot') OR (r.warn!='' AND r.started>=".DEFI_START.") ORDER BY r.started DESC LIMIT 80")->fetchAll(PDO::FETCH_ASSOC);
  $r['parties_defi']=(int)$db->query("SELECT COUNT(*) FROM runs WHERE ended IS NOT NULL AND started>=".DEFI_START)->fetchColumn();
  // liste des joueurs : jamais le jeton ni le code de sauvegarde
  $r['liste']=$db->query("SELECT p.pseudo,p.city,p.created,p.save_at,(p.pkey IN ('".implode("','",ORGA)."')) orga,(SELECT value FROM scores WHERE player=p.id AND mode='inf' AND period='all' AND value<=400) inf,(SELECT COUNT(*) FROM scores WHERE player=p.id AND mode='jour') defis FROM players p ORDER BY p.created DESC LIMIT 5000")->fetchAll(PDO::FETCH_ASSOC);
  $r['push']=['abonnes'=>(int)$db->query("SELECT COUNT(*) FROM push_subs")->fetchColumn(),'envois'=>$db->query("SELECT * FROM push_log ORDER BY day DESC LIMIT 14")->fetchAll(PDO::FETCH_ASSOC)];
  out($r);
case 'tinfo':
  $T=tstate($db);$r=['ok'=>true,'now'=>time(),'live'=>$T['live'],'open'=>topen($T),'round'=>$T['round'],'start'=>$T['start'],'end'=>$T['end']];
  $r['inscrits']=(int)$db->query("SELECT COUNT(*) FROM tournoi")->fetchColumn();$r['me']=null;
  if(!empty($in['id'])&&preg_match('/^[a-f0-9]{16}$/',$in['id'])){$q=$db->prepare("SELECT prenom,univ,(wa!='') wa,joined FROM tournoi WHERE player=?");$q->execute([$in['id']]);$m=$q->fetch(PDO::FETCH_ASSOC);
    if($m)$r['me']=['inscrit'=>true,'prenom'=>$m['prenom'],'univ'=>$m['univ'],'wa'=>(bool)$m['wa'],'present'=>$T['round']>0&&(int)$m['joined']===$T['round']];}
  out($r);
case 'tinscr':
  $p=auth($db,$in);
  $pn=trim(preg_replace('/\s+/u',' ',(string)($in['prenom']??'')));if(!preg_match('/^[\p{L}\' \-]{2,30}$/u',$pn))fail('Indique ton prénom (2 à 30 lettres).');
  $un=trim(preg_replace('/\s+/u',' ',(string)($in['univ']??'')));if(mb_strlen($un,'UTF-8')>60)fail('Université, filière ou profession : 60 caractères au maximum.');
  $wa=preg_replace('/[^0-9+]/','',(string)($in['wa']??''));$ok=!empty($in['consent']);
  if($wa!==''){if(!preg_match('/^\+?[0-9]{8,15}$/',$wa))fail('Numéro WhatsApp invalide. Exemple : 01 46 97 25 65');if(!$ok)fail('Coche la case pour accepter d\'être contacté sur WhatsApp, ou laisse le numéro vide.');}
  $db->prepare("INSERT INTO tournoi(player,prenom,wa,univ,consent,at) VALUES(?,?,?,?,?,?) ON CONFLICT(player) DO UPDATE SET prenom=excluded.prenom,wa=excluded.wa,univ=excluded.univ,consent=excluded.consent")->execute([$p['id'],$pn,$wa,$un,$wa!==''?1:0,time()]);
  out(['ok'=>true,'pseudo'=>$p['pseudo'],'inscrits'=>(int)$db->query("SELECT COUNT(*) FROM tournoi")->fetchColumn()]);
case 'tjoin':
  $p=auth($db,$in);$T=tstate($db);if(!topen($T))fail('Le tournoi n\'est pas ouvert pour le moment.');
  $q=$db->prepare("SELECT 1 FROM tournoi WHERE player=?");$q->execute([$p['id']]);if(!$q->fetch())fail('Inscris-toi d\'abord au tournoi (formulaire ci-dessus).');
  if(false){$q=$db->prepare("SELECT save FROM players WHERE id=?");$q->execute([$p['id']]);$nc=chaps((string)$q->fetchColumn());if($nc<3)fail('Pour participer au défi, joue d\'abord au moins 3 chapitres de la Saison 1 (tu en as '.$nc.'). L\'histoire du Danxomè avant tout !');}
  $c=preg_replace('/\D/','',(string)($in['code']??''));
  $q=$db->prepare("SELECT COUNT(*) FROM tcode WHERE player=? AND at>?");$q->execute([$p['id'],time()-600]);if((int)$q->fetchColumn()>=8)fail('Trop d\'essais. Demande le code à l\'organisateur.',429);
  if(!hash_equals($T['code'],$c)){$db->prepare("INSERT INTO tcode(player,at) VALUES(?,?)")->execute([$p['id'],time()]);fail('Code incorrect. Vérifie le code annoncé (écran ou live).');}
  $db->prepare("UPDATE tournoi SET joined=? WHERE player=?")->execute([$T['round'],$p['id']]);out(['ok'=>true,'pseudo'=>$p['pseudo']]);
case 'tlive':
  $T=tstate($db);$per='t'.$T['round'];$r=['ok'=>true,'now'=>time(),'open'=>topen($T),'start'=>$T['start'],'end'=>$T['end'],'grace'=>T_GRACE];
  $r['inscrits']=(int)$db->query("SELECT COUNT(*) FROM tournoi")->fetchColumn();
  $q=$db->prepare("SELECT COUNT(*) FROM tournoi WHERE joined=?");$q->execute([$T['round']]);$r['presents']=$T['round']?(int)$q->fetchColumn():0;
  $q=$db->prepare("SELECT p.pseudo,p.city,s.value FROM scores s JOIN players p ON p.id=s.player WHERE s.mode='tournoi' AND s.period=? ORDER BY s.value DESC,s.at ASC LIMIT 20");$q->execute([$per]);$r['top']=$T['round']?$q->fetchAll(PDO::FETCH_ASSOC):[];
  if(isadmin($in))$r['code']=$T['code'];
  out($r);
case 'tctl':
  if(!isadmin($in))fail('clé invalide',403);$op=(string)($in['op']??'');$T=tstate($db);
  if($op==='open'||$op==='open_live'){$now=time();kvset($db,'t_live',$op==='open_live'?'1':'0');kvset($db,'t_round',$now);kvset($db,'t_start',$now);kvset($db,'t_end',0);kvset($db,'t_code',str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT));}
  elseif($op==='close'){if(topen($T))kvset($db,'t_end',time());}
  elseif($op==='code'){if(topen($T))kvset($db,'t_code',str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT));}
  elseif($op==='purge_wa'){$db->exec("UPDATE tournoi SET wa='',consent=0");}
  elseif($op==='reset_inf'){ // ancien classement 2D archivé (récupérable), classement 3D reconstruit depuis les parties
    $tag='arch'.gmdate('Ymd_His');
    $n0=(int)$db->query("SELECT COUNT(*) FROM scores WHERE mode='inf' AND period='all'")->fetchColumn();
    $db->prepare("UPDATE scores SET period=? WHERE mode='inf' AND period='all'")->execute([$tag]);
    $db->prepare("INSERT INTO scores(player,mode,period,value,at) SELECT player,'inf','all',MAX(value),MAX(ended) FROM runs WHERE ended IS NOT NULL AND value>0 AND value<=400 AND (flag IS NULL OR flag!='b3d') AND started>=? GROUP BY player")->execute([T3D]);
    $n1=(int)$db->query("SELECT COUNT(*) FROM scores WHERE mode='inf' AND period='all'")->fetchColumn();
    kvset($db,'inf_reset',$tag);
    out(['ok'=>true,'archive'=>$tag,'avant'=>$n0,'apres'=>$n1]);}
  else fail('opération inconnue');
  out(['ok'=>true]+tstate($db));
case 'tadmin':
  if(!isadmin($in))fail('clé invalide',403);$T=tstate($db);$per='t'.$T['round'];
  $r=['ok'=>true,'state'=>$T+['open'=>topen($T)]];
  $r['inscrits']=$db->query("SELECT p.pseudo,p.city,t.prenom,t.univ,t.wa,t.at,t.joined FROM tournoi t JOIN players p ON p.id=t.player ORDER BY t.at DESC")->fetchAll(PDO::FETCH_ASSOC);
  $q=$db->prepare("SELECT p.pseudo,p.city,t.prenom,t.univ,t.wa,s.value,s.at FROM scores s JOIN players p ON p.id=s.player LEFT JOIN tournoi t ON t.player=p.id WHERE s.mode='tournoi' AND s.period=? ORDER BY s.value DESC,s.at ASC LIMIT 100");$q->execute([$per]);$r['classement']=$q->fetchAll(PDO::FETCH_ASSOC);
  $q=$db->prepare("SELECT p.pseudo,r.started,r.ended,r.value,r.warn FROM runs r JOIN players p ON p.id=r.player WHERE r.started>=? AND r.warn!='' ORDER BY r.started DESC LIMIT 80");$q->execute([$T['start']?:time()]);$r['alertes']=$q->fetchAll(PDO::FETCH_ASSOC);
  out($r);
// ---- Ludo Danxomè en ligne : parties privées avec code, invitations, mode équipe, tournois (26 déc. 2026) ----
case 'lu_new': case 'lu_join': case 'lu_get': case 'lu_go': case 'lu_roll': case 'lu_put': case 'lu_quit': case 'lu_invite': case 'lu_inbox':
case 'lu_tnew': case 'lu_tjoin': case 'lu_tget': case 'lu_tgo':
  $db->exec("CREATE TABLE IF NOT EXISTS lurooms(code TEXT PRIMARY KEY,data TEXT,ver INTEGER,upd INTEGER);
  CREATE TABLE IF NOT EXISTS luinv(to_id TEXT,code TEXT,from_p TEXT,at INTEGER,PRIMARY KEY(to_id,code));
  CREATE TABLE IF NOT EXISTS lutour(code TEXT PRIMARY KEY,data TEXT,ver INTEGER,upd INTEGER);");
  if(random_int(0,200)===0){$db->prepare("DELETE FROM lurooms WHERE upd<?")->execute([time()-3*86400]);$db->prepare("DELETE FROM luinv WHERE at<?")->execute([time()-86400]);$db->prepare("DELETE FROM lutour WHERE upd<?")->execute([time()-14*86400]);}
  $lucode=function($tbl,$len=6)use($db){$al='ABCDEFGHJKMNPQRSTUVWXYZ23456789';for($t=0;$t<20;$t++){$c='';for($i=0;$i<$len;$i++)$c.=$al[random_int(0,strlen($al)-1)];$q=$db->prepare("SELECT 1 FROM $tbl WHERE code=?");$q->execute([$c]);if(!$q->fetch())return $c;}fail('Réessaie.',500);};
  $luload=function($code)use($db){$c=strtoupper(preg_replace('/[^A-Za-z0-9]/','',(string)$code));$q=$db->prepare("SELECT data,ver FROM lurooms WHERE code=?");$q->execute([$c]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)fail('Code de partie introuvable. Vérifie le code.');$d=json_decode($r['data'],true);$d['code']=$c;$d['ver']=(int)$r['ver'];return $d;};
  $lusave=function(&$R)use($db){$R['ver']=($R['ver']??0)+1;$c=$R['code'];$d=$R;unset($d['code'],$d['ver']);$db->prepare("INSERT INTO lurooms(code,data,ver,upd) VALUES(?,?,?,?) ON CONFLICT(code) DO UPDATE SET data=excluded.data,ver=excluded.ver,upd=excluded.upd")->execute([$c,json_encode($d,JSON_UNESCAPED_UNICODE),$R['ver'],time()]);};
  $tload=function($code)use($db){$c=strtoupper(preg_replace('/[^A-Za-z0-9]/','',(string)$code));$q=$db->prepare("SELECT data,ver FROM lutour WHERE code=?");$q->execute([$c]);$r=$q->fetch(PDO::FETCH_ASSOC);if(!$r)fail('Code de tournoi introuvable.');$d=json_decode($r['data'],true);$d['code']=$c;$d['ver']=(int)$r['ver'];return $d;};
  $tsave=function(&$T)use($db){$T['ver']=($T['ver']??0)+1;$c=$T['code'];$d=$T;unset($d['code'],$d['ver']);$db->prepare("INSERT INTO lutour(code,data,ver,upd) VALUES(?,?,?,?) ON CONFLICT(code) DO UPDATE SET data=excluded.data,ver=excluded.ver,upd=excluded.upd")->execute([$c,json_encode($d,JSON_UNESCAPED_UNICODE),$T['ver'],time()]);};
  $STALE=45;$now=time();
  $seatsfor=function($nb){return $nb===2?[0,2]:($nb===3?[0,1,2]:[0,1,2,3]);};
  $absent=function($s)use($now,$STALE){return !empty($s['left'])||($now-(int)($s['hb']??0))>$STALE;};
  $pub=function($R)use($absent){foreach($R['seats'] as &$s){$s['off']=$absent($s);unset($s['hb']);}unset($s);return $R;};
  // nouveau match de tournoi : salle à 2 avec les joueurs déjà placés
  $tmatch=function(&$T,$ri,$mi)use($db,$lucode,$lusave){$m=&$T['rounds'][$ri][$mi];$c=$lucode('lurooms');
    $R=['code'=>$c,'ver'=>0,'nb'=>2,'team'=>false,'status'=>'wait','host'=>$m['a']['id'],'seats'=>[['k'=>0,'id'=>$m['a']['id'],'pseudo'=>$m['a']['pseudo'],'city'=>$m['a']['city']??'','hb'=>0],['k'=>2,'id'=>$m['b']['id'],'pseudo'=>$m['b']['pseudo'],'city'=>$m['b']['city']??'','hb'=>0]],'state'=>null,'die'=>null,'tour'=>$T['code'],'tr'=>$ri,'tm'=>$mi];
    $lusave($R);$m['room']=$c;};
  $tadvance=function(&$T)use($tmatch){ // passe au tour suivant quand tous les matchs ont un vainqueur
    $ri=count($T['rounds'])-1;$cur=$T['rounds'][$ri];foreach($cur as $m)if(empty($m['w']))return;
    $win=array_map(function($m){return $m['w']==='a'?$m['a']:$m['b'];},$cur);
    if(count($win)===1){$T['status']='over';$T['champion']=$win[0];return;}
    $nx=[];for($i=0;$i<count($win);$i+=2){if(!isset($win[$i+1]))$nx[]=['a'=>$win[$i],'b'=>null,'w'=>'a','bye'=>true];else $nx[]=['a'=>$win[$i],'b'=>$win[$i+1],'w'=>null];}
    $T['rounds'][]=$nx;foreach($nx as $mi=>$m)if(empty($m['bye']))$tmatch($T,$ri+1,$mi);
    };
  $p=auth($db,$in);$me=$p['id'];

  if($a==='lu_new'){$nb=(int)($in['nb']??2);if(!in_array($nb,[2,3,4],true))$nb=2;$team=!empty($in['team'])&&$nb===4;
    $R=['code'=>$lucode('lurooms'),'ver'=>0,'nb'=>$nb,'team'=>$team,'status'=>'wait','host'=>$me,'seats'=>[['k'=>0,'id'=>$me,'pseudo'=>$p['pseudo'],'city'=>$p['city'],'hb'=>$now]],'state'=>null,'die'=>null];
    $lusave($R);addstat($db,'open','ludo_web');out(['ok'=>true,'room'=>$pub($R),'me'=>$me]);}
  if($a==='lu_inbox'){$q=$db->prepare("SELECT code,from_p,at FROM luinv WHERE to_id=? AND at>? ORDER BY at DESC LIMIT 8");$q->execute([$me,$now-1800]);$res=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $iv){$q2=$db->prepare("SELECT data FROM lurooms WHERE code=?");$q2->execute([$iv['code']]);$d=json_decode((string)$q2->fetchColumn(),true);if($d&&$d['status']==='wait')$res[]=['code'=>$iv['code'],'from'=>$iv['from_p'],'nb'=>$d['nb'],'team'=>!empty($d['team']),'n'=>count($d['seats'])];}
    out(['ok'=>true,'inv'=>$res]);}
  if($a==='lu_tnew'){$nm=trim(preg_replace('/\s+/u',' ',(string)($in['name']??'')));if(!preg_match('/^[\p{L}\p{N} \'’\-_.!]{3,40}$/u',$nm))fail('Nom du tournoi : 3 à 40 lettres ou chiffres.');if(badword($nm))fail('Ce nom n\'est pas autorisé.');
    $mx=(int)($in['max']??8);if(!in_array($mx,[4,8,16],true))$mx=8;
    $T=['code'=>$lucode('lutour',5),'ver'=>0,'name'=>$nm,'max'=>$mx,'owner'=>$me,'ownerp'=>$p['pseudo'],'status'=>'wait','players'=>[['id'=>$me,'pseudo'=>$p['pseudo'],'city'=>$p['city']]],'rounds'=>[],'at'=>$now];
    $tsave($T);out(['ok'=>true,'t'=>$T,'me'=>$me]);}
  if($a==='lu_tjoin'||$a==='lu_tget'||$a==='lu_tgo'){$T=$tload($in['code']??'');
    if($a==='lu_tjoin'){$in_=false;foreach($T['players'] as $x)if($x['id']===$me)$in_=true;
      if(!$in_){if($T['status']!=='wait')fail('Ce tournoi a déjà commencé.');if(count($T['players'])>=$T['max'])fail('Ce tournoi est complet.');$T['players'][]=['id'=>$me,'pseudo'=>$p['pseudo'],'city'=>$p['city']];$tsave($T);}}
    if($a==='lu_tgo'){if($T['owner']!==$me)fail('Seul l\'organisateur peut lancer le tournoi.',403);if($T['status']!=='wait')fail('Le tournoi a déjà commencé.');if(count($T['players'])<2)fail('Il faut au moins 2 joueurs.');
      $pl=$T['players'];shuffle($pl);$r0=[];for($i=0;$i<count($pl);$i+=2){if(!isset($pl[$i+1]))$r0[]=['a'=>$pl[$i],'b'=>null,'w'=>'a','bye'=>true];else $r0[]=['a'=>$pl[$i],'b'=>$pl[$i+1],'w'=>null];}
      $T['rounds']=[$r0];$T['status']='play';foreach($r0 as $mi=>$m)if(empty($m['bye']))$tmatch($T,0,$mi);$tadvance($T);$tsave($T);}
    out(['ok'=>true,'t'=>$T,'me'=>$me]);}

  $R=$luload($in['code']??'');$si=-1;foreach($R['seats'] as $i=>$s)if($s['id']===$me)$si=$i;
  if($a==='lu_join'){
    if($si<0){if($R['status']!=='wait')fail('Cette partie a déjà commencé.');if(!empty($R['tour']))fail('Cette partie est un match de tournoi.');$S=$seatsfor((int)$R['nb']);if(count($R['seats'])>=count($S))fail('Cette partie est complète.');
      $used=array_column($R['seats'],'k');$k=null;foreach($S as $x)if(!in_array($x,$used,true)){$k=$x;break;}
      $R['seats'][]=['k'=>$k,'id'=>$me,'pseudo'=>$p['pseudo'],'city'=>$p['city'],'hb'=>$now];$db->prepare("DELETE FROM luinv WHERE to_id=? AND code=?")->execute([$me,$R['code']]);$lusave($R);}
    else{$R['seats'][$si]['hb']=$now;unset($R['seats'][$si]['left']);$lusave($R);}
    out(['ok'=>true,'room'=>$pub($R),'me'=>$me]);}
  if($si<0)fail('Tu ne fais pas partie de cette partie.',403);
  $wasoff=$absent($R['seats'][$si]);$R['seats'][$si]['hb']=$now;
  // l'hôte absent est remplacé par le premier joueur présent
  $hs=-1;foreach($R['seats'] as $i=>$s)if($s['id']===$R['host'])$hs=$i;
  if($hs<0||$absent($R['seats'][$hs])){$R['host']=$me;$wasoff=true;}
  $amhost=$R['host']===$me;
  $actor=function()use(&$R,$me,$amhost,$absent){$st=$R['state'];if(!$st||!isset($st['players'][$st['cur']]))return false;$uid=$st['players'][$st['cur']]['uid']??'';if($uid===$me)return true;
    foreach($R['seats'] as $s)if($s['id']===$uid)return $amhost&&$absent($s);return $amhost;};
  if($a==='lu_get'){$v=(int)($in['v']??-1);if($wasoff)$lusave($R);else $db->prepare("UPDATE lurooms SET data=?,upd=? WHERE code=?")->execute([json_encode(array_diff_key($R,['code'=>1,'ver'=>1]),JSON_UNESCAPED_UNICODE),$now,$R['code']]);
    if($v===$R['ver'])out(['ok'=>true,'same'=>true,'ver'=>$R['ver'],'host'=>$R['host'],'off'=>array_map(function($s)use($absent){return $absent($s);},$R['seats'])]);out(['ok'=>true,'room'=>$pub($R),'me'=>$me]);}
  if($a==='lu_invite'){if($R['status']!=='wait')fail('La partie a déjà commencé.');$pk=mb_strtolower(trim((string)($in['pseudo']??'')),'UTF-8');
    $q=$db->prepare("SELECT id,pseudo FROM players WHERE pkey=?");$q->execute([$pk]);$to=$q->fetch(PDO::FETCH_ASSOC);if(!$to)fail('Aucun joueur avec ce pseudo. Vérifie l\'orthographe.');if($to['id']===$me)fail('C\'est ton propre pseudo.');
    $q=$db->prepare("SELECT COUNT(*) FROM luinv WHERE from_p=? AND at>?");$q->execute([$p['pseudo'],$now-600]);if((int)$q->fetchColumn()>=12)fail('Trop d\'invitations. Attends quelques minutes.',429);
    $db->prepare("INSERT INTO luinv(to_id,code,from_p,at) VALUES(?,?,?,?) ON CONFLICT(to_id,code) DO UPDATE SET at=excluded.at")->execute([$to['id'],$R['code'],$p['pseudo'],$now]);out(['ok'=>true,'pseudo'=>$to['pseudo']]);}
  if($a==='lu_quit'){$R['seats'][$si]['left']=1;if($R['status']==='wait'&&empty($R['tour'])){array_splice($R['seats'],$si,1);if(!$R['seats']){$db->prepare("DELETE FROM lurooms WHERE code=?")->execute([$R['code']]);out(['ok'=>true]);}if($R['host']===$me)$R['host']=$R['seats'][0]['id'];}
    $lusave($R);out(['ok'=>true]);}
  if($a==='lu_go'){if(!$amhost)fail('Seul l\'hôte lance la partie.',403);if($R['status']!=='wait')fail('La partie a déjà commencé.');if(count($R['seats'])<2)fail('Il faut au moins 2 joueurs.');
    $st=$in['state']??null;if(!is_array($st)||!isset($st['players']))fail('état invalide');$st['seq']=1;$R['state']=$st;$R['status']='play';$R['die']=null;$lusave($R);out(['ok'=>true,'room'=>$pub($R),'me'=>$me]);}
  if($R['status']!=='play')fail('La partie n\'est pas en cours.');
  if($a==='lu_roll'){if(!$actor())fail('Ce n\'est pas ton tour.',403);if($R['die']!==null)out(['ok'=>true,'die'=>$R['die']]);$R['die']=random_int(1,6);$R['state']['ld']=$R['die'];$lusave($R);out(['ok'=>true,'die'=>$R['die']]);}
  if($a==='lu_put'){if(!$actor())fail('Ce n\'est pas ton tour.',403);$st=$in['state']??null;if(!is_array($st)||!isset($st['players']))fail('état invalide');
    if((int)($st['seq']??0)!==(int)($R['state']['seq']??0)+1)out(['ok'=>false,'conflict'=>true,'room'=>$pub($R),'me'=>$me]);
    if(!empty($in['used'])){if($R['die']===null)fail('Lance d\'abord le dé.');$R['die']=null;}
    $R['state']=$st;
    if(!empty($st['over'])){$R['status']='over';
      if(!empty($R['tour'])){$T=$tload($R['tour']);$m=&$T['rounds'][$R['tr']][$R['tm']];if(empty($m['w'])){$wu=$st['players'][(int)($st['winner']??0)]['uid']??'';$m['w']=($wu===$m['a']['id'])?'a':'b';$tadvance($T);$tsave($T);}unset($m);}}
    $lusave($R);out(['ok'=>true,'ver'=>$R['ver']]);}
  fail('action inconnue',404);
default: fail('action inconnue',404);
}
