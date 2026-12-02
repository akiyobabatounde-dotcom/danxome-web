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
const EVENTS=['open','mission_start','mission_win','mission_loss','battle_win','battle_loss','inf_end','daily_end','profile','season_end'];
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
if(!in_array('iph',$db->query("PRAGMA table_info(runs)")->fetchAll(PDO::FETCH_COLUMN,1)))foreach(["ALTER TABLE runs ADD COLUMN wt TEXT","ALTER TABLE runs ADD COLUMN taps INTEGER","ALTER TABLE runs ADD COLUMN untr INTEGER","ALTER TABLE runs ADD COLUMN wd INTEGER","ALTER TABLE runs ADD COLUMN warn TEXT","ALTER TABLE runs ADD COLUMN iph TEXT","ALTER TABLE players ADD COLUMN iph TEXT"] as $sql){try{$db->exec($sql);}catch(Exception $e){}}

// Tournoi de lancement (19 déc. 2026, amphi Etisalat) : session ouverte et fermée par l'organisateur depuis l'écran de régie
function kvget($db,$k,$d=''){$q=$db->prepare("SELECT v FROM kv WHERE k=?");$q->execute([$k]);$v=$q->fetchColumn();return $v===false?$d:$v;}
function kvset($db,$k,$v){$db->prepare("INSERT INTO kv(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v")->execute([$k,(string)$v]);}
function tstate($db){return ['round'=>(int)kvget($db,'t_round','0'),'start'=>(int)kvget($db,'t_start','0'),'end'=>(int)kvget($db,'t_end','0'),'code'=>kvget($db,'t_code','')];}
function topen($t){return $t['round']>0&&$t['end']===0;}
function isadmin($in){return hash_equals(ADMIN_HASH,hash('sha256',(string)($in['key']??'')));}
const T_GRACE=180; // secondes laissées après la fermeture pour finir la partie en cours
function s1done($save){$d=json_decode((string)$save,true);if(!is_array($d))return false;$a=json_decode((string)($d['danxome_succes']??''),true);return is_array($a)&&!empty($a['saison']);}
// limitation de débit : 90 requêtes par minute et par appareil (IP hachée, jamais stockée en clair)
$m=intdiv(time(),60);$h=hash('sha256',($_SERVER['REMOTE_ADDR']??'').'|'.date('Y-m-d').'|danxome');
$db->prepare("INSERT INTO rate(h,m,n) VALUES(?,?,1) ON CONFLICT(h,m) DO UPDATE SET n=n+1")->execute([$h,$m]);
$q=$db->prepare("SELECT n FROM rate WHERE h=? AND m=?");$q->execute([$h,$m]);if((int)$q->fetchColumn()>90)fail('trop de requêtes',429);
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
switch($a){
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
        $flag='';
        if((int)$r['started']<DEFI_START||$now>DEFI_END)$flag='hors_periode';
        elseif(!$s1)$flag='saison1';
        elseif(in_array($p['pkey'],ORGA,true))$flag='organisateur';
        elseif(!isset($in['taps']))$flag='ancienne_version';
        elseif($bot)$flag='robot';
        elseif($v>0&&$dur<$v*DEFI_MIN_S)$flag='trop_rapide';
        $db->prepare("UPDATE runs SET ended=?,value=?,waves=?,s1=?,flag=?,taps=?,untr=?,wd=?,warn=? WHERE rid=?")->execute([$now,$v,json_encode($w),$s1?1:0,$flag,$taps,$untr,$wd,implode(' · ',array_merge($bot,$warn)),$rid]);
        if($flag===''&&$v>0)$db->prepare("INSERT INTO scores(player,mode,period,value,at) VALUES(?,'defi','d1',?,?) ON CONFLICT(player,mode,period) DO UPDATE SET value=excluded.value,at=excluded.at WHERE excluded.value>scores.value")->execute([$p['id'],$v,$now]);
        $db->prepare("INSERT INTO scores(player,mode,period,value,at) VALUES(?,?,?,?,?) ON CONFLICT(player,mode,period) DO UPDATE SET value=excluded.value,at=excluded.at WHERE excluded.value>scores.value")->execute([$p['id'],'inf','all',$v,time()]);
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
  }
  elseif($mode==='jour'){if($v<0||$v>3000||!preg_match('/^\d{1,8}$/',$per))fail('score invalide');}
  else fail('mode inconnu');
  $db->prepare("INSERT INTO scores(player,mode,period,value,at) VALUES(?,?,?,?,?) ON CONFLICT(player,mode,period) DO UPDATE SET value=excluded.value,at=excluded.at WHERE excluded.value>scores.value")->execute([$p['id'],$mode,$per,$v,time()]);
  out(['ok'=>true]);
case 'top':
  $mode=(string)($in['mode']??'inf');$per=$mode==='inf'?'all':(string)($in['period']??'');$city=(string)($in['city']??'');$lim=max(1,min(50,(int)($in['limit']??20)));
  if(!in_array($mode,['inf','jour'],true))fail('mode inconnu');
  $sql="SELECT p.pseudo,p.city,s.value,(p.pkey IN ('".implode("','",ORGA)."')) orga FROM scores s JOIN players p ON p.id=s.player WHERE s.mode=? AND s.period=?";$args=[$mode,$per];
  if($city!==''){if(!in_array($city,CITIES,true))fail('Ville inconnue.');$sql.=" AND p.city=?";$args[]=$city;}
  $sql.=" ORDER BY s.value DESC,s.at ASC LIMIT $lim";$q=$db->prepare($sql);$q->execute($args);
  $me=null;
  if(!empty($in['id'])&&preg_match('/^[a-f0-9]{16}$/',$in['id'])){
    $q2=$db->prepare("SELECT value FROM scores WHERE player=? AND mode=? AND period=?");$q2->execute([$in['id'],$mode,$per]);$v=$q2->fetchColumn();
    if($v!==false){$q3=$db->prepare("SELECT COUNT(*) FROM scores WHERE mode=? AND period=? AND value>?");$q3->execute([$mode,$per,$v]);$me=['value'=>(int)$v,'rank'=>(int)$q3->fetchColumn()+1];}
  }
  $t=$db->prepare("SELECT COUNT(*) FROM scores WHERE mode=? AND period=?");$t->execute([$mode,$per]);
  out(['ok'=>true,'top'=>$q->fetchAll(PDO::FETCH_ASSOC),'me'=>$me,'total'=>(int)$t->fetchColumn()]);
case 'run':
  $p=auth($db,$in);$rid=bin2hex(random_bytes(12));
  $q=$db->prepare("SELECT COUNT(*) FROM runs WHERE player=? AND started>?");$q->execute([$p['id'],time()-3600]);
  if((int)$q->fetchColumn()>=30)fail('Trop de parties en une heure. Fais une pause et reviens plus tard.',429);
  $db->prepare("DELETE FROM runs WHERE player=? AND ended IS NULL AND started<?")->execute([$p['id'],time()-6*3600]);
  $db->prepare("INSERT INTO runs(rid,player,started,wt,iph) VALUES(?,?,?,'[]',?)")->execute([$rid,$p['id'],time(),$h]);
  out(['ok'=>true,'rid'=>$rid]);
case 'wave':
  $p=auth($db,$in);$rid=(string)($in['rid']??'');$n=(int)($in['n']??0);
  $q=$db->prepare("SELECT started,wt FROM runs WHERE rid=? AND player=? AND ended IS NULL");$q->execute([$rid,$p['id']]);$r=$q->fetch(PDO::FETCH_ASSOC);
  if(!$r)out(['ok'=>false]);
  $wt=json_decode((string)$r['wt'],true)?:[];
  if(count($wt)<400&&$n===count($wt)+2){$wt[]=time()-(int)$r['started'];$db->prepare("UPDATE runs SET wt=? WHERE rid=?")->execute([json_encode($wt),$rid]);}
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
    if($i<3){$q2=$db->prepare("SELECT started,ended,value,s1,flag,waves,wt,taps,untr,wd,warn FROM runs WHERE player=? ORDER BY started DESC LIMIT 300");$q2->execute([$pl['id']]);$j['parties']=$q2->fetchAll(PDO::FETCH_ASSOC);}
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
  $r['classement_inf']=$db->query("SELECT p.pseudo,p.city,s.value,s.at,(p.pkey IN ('".implode("','",ORGA)."')) orga FROM scores s JOIN players p ON p.id=s.player WHERE s.mode='inf' ORDER BY s.value DESC,s.at ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
  $r['classement_jour']=$db->query("SELECT p.pseudo,p.city,s.value,s.period,(p.pkey IN ('".implode("','",ORGA)."')) orga FROM scores s JOIN players p ON p.id=s.player WHERE s.mode='jour' AND s.period=(SELECT MAX(period) FROM scores WHERE mode='jour') ORDER BY s.value DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
  $r['defi']=['start'=>DEFI_START,'end'=>DEFI_END];
  $r['classement_defi']=$db->query("SELECT p.pseudo,p.city,s.value,s.at,(SELECT COUNT(*) FROM runs WHERE player=p.id AND started>=".DEFI_START." AND ended IS NOT NULL) parties,(SELECT COUNT(*) FROM runs WHERE player=p.id AND flag IN ('trop_rapide','robot')) suspects,(SELECT COUNT(*) FROM runs WHERE player=p.id AND started>=".DEFI_START." AND flag='' AND warn!='') alertes,(SELECT COUNT(*) FROM players p2 WHERE p2.iph=p.iph AND p2.iph IS NOT NULL) meme_connexion FROM scores s JOIN players p ON p.id=s.player WHERE s.mode='defi' AND s.period='d1' ORDER BY s.value DESC,s.at ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
  $r['parties_suspectes']=$db->query("SELECT p.pseudo,p.city,r.started,r.ended,r.value,r.flag,r.warn FROM runs r JOIN players p ON p.id=r.player WHERE r.flag IN ('trop_rapide','robot') OR (r.warn!='' AND r.started>=".DEFI_START.") ORDER BY r.started DESC LIMIT 80")->fetchAll(PDO::FETCH_ASSOC);
  $r['parties_defi']=(int)$db->query("SELECT COUNT(*) FROM runs WHERE ended IS NOT NULL AND started>=".DEFI_START)->fetchColumn();
  // liste des joueurs : jamais le jeton ni le code de sauvegarde
  $r['liste']=$db->query("SELECT p.pseudo,p.city,p.created,p.save_at,(p.pkey IN ('".implode("','",ORGA)."')) orga,(SELECT value FROM scores WHERE player=p.id AND mode='inf') inf,(SELECT COUNT(*) FROM scores WHERE player=p.id AND mode='jour') defis FROM players p ORDER BY p.created DESC LIMIT 5000")->fetchAll(PDO::FETCH_ASSOC);
  out($r);
case 'tinfo':
  $T=tstate($db);$r=['ok'=>true,'now'=>time(),'open'=>topen($T),'round'=>$T['round'],'start'=>$T['start'],'end'=>$T['end']];
  $r['inscrits']=(int)$db->query("SELECT COUNT(*) FROM tournoi")->fetchColumn();$r['me']=null;
  if(!empty($in['id'])&&preg_match('/^[a-f0-9]{16}$/',$in['id'])){$q=$db->prepare("SELECT prenom,univ,(wa!='') wa,joined FROM tournoi WHERE player=?");$q->execute([$in['id']]);$m=$q->fetch(PDO::FETCH_ASSOC);
    if($m)$r['me']=['inscrit'=>true,'prenom'=>$m['prenom'],'univ'=>$m['univ'],'wa'=>(bool)$m['wa'],'present'=>$T['round']>0&&(int)$m['joined']===$T['round']];}
  out($r);
case 'tinscr':
  $p=auth($db,$in);
  $pn=trim(preg_replace('/\s+/u',' ',(string)($in['prenom']??'')));if(!preg_match('/^[\p{L}\' \-]{2,30}$/u',$pn))fail('Indique ton prénom (2 à 30 lettres).');
  $un=trim(preg_replace('/\s+/u',' ',(string)($in['univ']??'')));if(mb_strlen($un,'UTF-8')>60)fail('Université ou filière : 60 caractères au maximum.');
  $wa=preg_replace('/[^0-9+]/','',(string)($in['wa']??''));$ok=!empty($in['consent']);
  if($wa!==''){if(!preg_match('/^\+?[0-9]{8,15}$/',$wa))fail('Numéro WhatsApp invalide. Exemple : 01 46 97 25 65');if(!$ok)fail('Coche la case pour accepter d\'être contacté sur WhatsApp, ou laisse le numéro vide.');}
  $db->prepare("INSERT INTO tournoi(player,prenom,wa,univ,consent,at) VALUES(?,?,?,?,?,?) ON CONFLICT(player) DO UPDATE SET prenom=excluded.prenom,wa=excluded.wa,univ=excluded.univ,consent=excluded.consent")->execute([$p['id'],$pn,$wa,$un,$wa!==''?1:0,time()]);
  out(['ok'=>true,'pseudo'=>$p['pseudo'],'inscrits'=>(int)$db->query("SELECT COUNT(*) FROM tournoi")->fetchColumn()]);
case 'tjoin':
  $p=auth($db,$in);$T=tstate($db);if(!topen($T))fail('Le tournoi n\'est pas ouvert pour le moment.');
  $q=$db->prepare("SELECT 1 FROM tournoi WHERE player=?");$q->execute([$p['id']]);if(!$q->fetch())fail('Inscris-toi d\'abord au tournoi (formulaire ci-dessus).');
  $c=preg_replace('/\D/','',(string)($in['code']??''));
  $q=$db->prepare("SELECT COUNT(*) FROM tcode WHERE player=? AND at>?");$q->execute([$p['id'],time()-600]);if((int)$q->fetchColumn()>=8)fail('Trop d\'essais. Demande le code à l\'organisateur.',429);
  if(!hash_equals($T['code'],$c)){$db->prepare("INSERT INTO tcode(player,at) VALUES(?,?)")->execute([$p['id'],time()]);fail('Code incorrect. Regarde l\'écran de la salle.');}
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
  if($op==='open'){$now=time();kvset($db,'t_round',$now);kvset($db,'t_start',$now);kvset($db,'t_end',0);kvset($db,'t_code',str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT));}
  elseif($op==='close'){if(topen($T))kvset($db,'t_end',time());}
  elseif($op==='code'){if(topen($T))kvset($db,'t_code',str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT));}
  elseif($op==='purge_wa'){$db->exec("UPDATE tournoi SET wa='',consent=0");}
  else fail('opération inconnue');
  out(['ok'=>true]+tstate($db));
case 'tadmin':
  if(!isadmin($in))fail('clé invalide',403);$T=tstate($db);$per='t'.$T['round'];
  $r=['ok'=>true,'state'=>$T+['open'=>topen($T)]];
  $r['inscrits']=$db->query("SELECT p.pseudo,p.city,t.prenom,t.univ,t.wa,t.at,t.joined FROM tournoi t JOIN players p ON p.id=t.player ORDER BY t.at DESC")->fetchAll(PDO::FETCH_ASSOC);
  $q=$db->prepare("SELECT p.pseudo,p.city,t.prenom,t.univ,t.wa,s.value,s.at FROM scores s JOIN players p ON p.id=s.player LEFT JOIN tournoi t ON t.player=p.id WHERE s.mode='tournoi' AND s.period=? ORDER BY s.value DESC,s.at ASC LIMIT 100");$q->execute([$per]);$r['classement']=$q->fetchAll(PDO::FETCH_ASSOC);
  $q=$db->prepare("SELECT p.pseudo,r.started,r.ended,r.value,r.warn FROM runs r JOIN players p ON p.id=r.player WHERE r.started>=? AND r.warn!='' ORDER BY r.started DESC LIMIT 80");$q->execute([$T['start']?:time()]);$r['alertes']=$q->fetchAll(PDO::FETCH_ASSOC);
  out($r);
default: fail('action inconnue',404);
}
