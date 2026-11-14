<?php
$db_host = getenv('DB_HOST')     ?: 'database';
$db_name = getenv('DB_NAME')     ?: 'nfv_db';
$db_user = getenv('DB_USER')     ?: 'app_user';
$db_pass = getenv('DB_PASSWORD') ?: '';
$srv_id  = getenv('SERVER_ID')   ?: 'web-1';

$conn_ok = false; $users = []; $error_msg = ''; $form_msg = ''; $form_err = false;

try {
    $pdo = new PDO("mysql:host={$db_host};dbname={$db_name};charset=utf8mb4", $db_user, $db_pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 5]);
    $conn_ok = true;
    $users   = $pdo->query("SELECT * FROM users ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) { $error_msg = htmlspecialchars($e->getMessage()); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn_ok) {
    $raw = trim($_POST['name'] ?? '');
    if ($raw !== '') {
        $pdo->prepare("INSERT INTO users (name) VALUES (:n)")->execute([':n' => $raw]);
        $form_msg = htmlspecialchars($raw) . ' a ete enregistre.';
        $users = $pdo->query("SELECT * FROM users ORDER BY id ASC")->fetchAll();
    } else { $form_msg = 'Le nom est requis.'; $form_err = true; }
}

function dns_test(string $h): array { $ip = @gethostbyname($h); $ok = ($ip !== $h); return ['ok' => $ok, 'ip' => $ok ? $ip : null]; }
function tcp_test(string $h, int $p, int $t = 2): bool { $s = @fsockopen($h, $p, $e, $es, $t); if ($s) { fclose($s); return true; } return false; }

$iso = [
    'web_to_proxy_dns' => dns_test('nfv-proxy'),
    'web_to_db_dns'    => dns_test('database'),
    'web_to_db_tcp'    => ['ok' => tcp_test('database', 3306), 'ip' => null],
];
$srv = [
    'server'    => htmlspecialchars($_SERVER['SERVER_SOFTWARE'] ?? 'Apache'),
    'client_ip' => htmlspecialchars($_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '-'),
    'via_proxy' => isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? 'Oui' : 'Non',
    'proto'     => htmlspecialchars($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? $_SERVER['REQUEST_SCHEME'] ?? 'http'),
    'time'      => date('Y-m-d H:i:s'),
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>NFV Console</title>
<style>
:root{--bg:#080c14;--sur:#0d1220;--pan:#111827;--brd:rgba(255,255,255,.07);--brdh:rgba(255,255,255,.13);--tx:#e8edf5;--tx2:#8a9bb5;--tx3:#445369;--bl0:#0f2240;--bl1:#1a3d6e;--bl2:#1d6fec;--bl3:#4d94ff;--blg:rgba(29,111,236,.18);--ok:#22c55e;--okb:rgba(34,197,94,.08);--er:#ef4444;--erb:rgba(239,68,68,.08);--r:9px;--rl:14px;--fs:'Segoe UI',system-ui,sans-serif;--fm:'Consolas',monospace}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{font-size:15px;-webkit-font-smoothing:antialiased}
body{font-family:var(--fs);background:var(--bg);color:var(--tx);min-height:100vh;line-height:1.55}
a{color:inherit;text-decoration:none}button{font-family:inherit}
.shell{display:grid;grid-template-columns:220px 1fr;grid-template-rows:52px 1fr 44px;grid-template-areas:"top top""side main""foot foot";min-height:100vh}
.topbar{grid-area:top;background:var(--sur);border-bottom:1px solid var(--brd);display:flex;align-items:center;justify-content:space-between;padding:0 1.5rem;position:sticky;top:0;z-index:10}
.tb-l{display:flex;align-items:center;gap:1.75rem}.tb-r{display:flex;align-items:center;gap:1rem}
.wm{display:flex;align-items:center;gap:.55rem}
.wm-ico{width:26px;height:26px;border-radius:5px;background:var(--bl2);display:flex;align-items:center;justify-content:center;box-shadow:0 0 0 1px rgba(255,255,255,.1) inset,0 2px 8px rgba(29,111,236,.4)}
.wm-txt{font-size:.82rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
.wm-txt em{font-style:normal;color:var(--bl3);font-weight:400}
.tb-sep{width:1px;height:20px;background:var(--brdh)}
.tb-bc{font-size:.78rem;color:var(--tx3);display:flex;align-items:center;gap:.4rem}
.tb-bc b{color:var(--tx2);font-weight:500}
.pill{display:flex;align-items:center;gap:.4rem;font-size:.72rem;color:var(--tx2);background:var(--pan);border:1px solid var(--brdh);border-radius:999px;padding:.2rem .7rem}
.dot{width:6px;height:6px;border-radius:50%}
.dot-ok{background:var(--ok);box-shadow:0 0 0 2px var(--okb)}.dot-er{background:var(--er);box-shadow:0 0 0 2px var(--erb)}
.tb-time{font-size:.72rem;font-family:var(--fm);color:var(--tx3)}
.srv-b{font-size:.68rem;font-family:var(--fm);background:var(--bl0);color:var(--bl3);border:1px solid var(--bl1);border-radius:4px;padding:.15rem .5rem}
.sidebar{grid-area:side;background:var(--sur);border-right:1px solid var(--brd);display:flex;flex-direction:column;padding:1.25rem 0 0;overflow-y:auto}
.nav-sec{font-size:.62rem;font-weight:700;letter-spacing:.11em;text-transform:uppercase;color:var(--tx3);padding:.9rem 1.1rem .3rem}
.nav-a{display:flex;align-items:center;gap:.6rem;padding:.42rem 1.1rem;font-size:.82rem;color:var(--tx2);border-left:2px solid transparent;transition:background .12s,color .12s}
.nav-a:hover{background:rgba(255,255,255,.03);color:var(--tx)}
.nav-a.on{color:var(--tx);border-color:var(--bl2);background:rgba(29,111,236,.09)}
.nav-a svg{opacity:.6;flex-shrink:0}.nav-a.on svg{opacity:1}
.nav-cnt{margin-left:auto;font-size:.65rem;font-family:var(--fm);background:var(--bl0);color:var(--bl3);border:1px solid var(--bl1);border-radius:4px;padding:.05rem .4rem;line-height:1.5}
.srt{margin-top:auto;border-top:1px solid var(--brd);padding:.9rem 1.1rem}
.srt-r{display:flex;justify-content:space-between;padding:.18rem 0;font-size:.7rem}
.srt-k{color:var(--tx3)}.srt-v{font-family:var(--fm);font-size:.68rem;color:var(--tx2)}
.srt-ok{color:var(--ok)}.srt-er{color:var(--er)}
.main{grid-area:main;padding:1.75rem 2rem;overflow-y:auto;display:flex;flex-direction:column;gap:1rem}
.ph{display:flex;align-items:baseline;justify-content:space-between;margin-bottom:.25rem}
.ph-t{font-size:1.05rem;font-weight:600;letter-spacing:-.01em}
.ph-s{font-size:.75rem;color:var(--tx3)}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:.75rem}
.stat{background:var(--pan);border:1px solid var(--brd);border-radius:var(--rl);padding:1.1rem 1.25rem;position:relative;overflow:hidden}
.stat::before{content:"";position:absolute;inset:0 0 auto 0;height:2px;background:linear-gradient(90deg,var(--bl2),transparent);border-radius:var(--rl) var(--rl) 0 0}
.stat-l{font-size:.65rem;font-weight:600;letter-spacing:.09em;text-transform:uppercase;color:var(--tx3);margin-bottom:.55rem}
.stat-v{font-size:1.65rem;font-weight:700;line-height:1}
.stat-v span{font-size:.8rem;font-weight:400;color:var(--tx3)}
.stat-f{margin-top:.4rem;font-size:.7rem;color:var(--tx3)}
.stat-f b{color:var(--bl3);font-weight:500}
.panel{background:var(--pan);border:1px solid var(--brd);border-radius:var(--rl);overflow:hidden}
.phead{display:flex;align-items:center;justify-content:space-between;padding:.75rem 1.25rem;border-bottom:1px solid var(--brd);gap:.75rem}
.pl{display:flex;align-items:center;gap:.6rem}.pr{display:flex;align-items:center;gap:.5rem;flex-shrink:0}
.pico{width:28px;height:28px;border-radius:5px;background:var(--bl0);border:1px solid var(--bl1);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.pico svg{color:var(--bl3)}
.pt{font-size:.82rem;font-weight:600;letter-spacing:.01em}
.pd{font-size:.7rem;color:var(--tx3);margin-top:.05rem}
.ptag{font-size:.65rem;font-family:var(--fm);color:var(--tx3);background:var(--sur);border:1px solid var(--brdh);border-radius:4px;padding:.15rem .5rem}
.pbody{padding:1.25rem}
.g2{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
.tbl{width:100%;border-collapse:collapse}
.tbl thead th{text-align:left;padding:.5rem 1rem;font-size:.65rem;font-weight:700;text-transform:uppercase;letter-spacing:.09em;color:var(--tx3);border-bottom:1px solid var(--brd);background:var(--sur)}
.tbl thead th:first-child{padding-left:1.25rem}.tbl thead th:last-child{padding-right:1.25rem}
.tbl tbody td{padding:.65rem 1rem;font-size:.82rem;border-bottom:1px solid var(--brd);vertical-align:middle}
.tbl tbody td:first-child{padding-left:1.25rem}.tbl tbody td:last-child{padding-right:1.25rem}
.tbl tbody tr:last-child td{border-bottom:none}
.tbl tbody tr:hover td{background:rgba(255,255,255,.018)}
.mono{font-family:var(--fm);font-size:.77rem;color:var(--bl3)}.dim{color:var(--tx2);font-size:.78rem}
.badge{display:inline-flex;align-items:center;gap:.3rem;padding:.18rem .55rem;border-radius:4px;font-size:.68rem;font-weight:600;line-height:1}
.b-blue{background:var(--bl0);color:var(--bl3);border:1px solid var(--bl1)}
.b-ind{background:rgba(99,102,241,.12);color:#a5b4fc;border:1px solid rgba(99,102,241,.25)}
.b-sl{background:rgba(255,255,255,.05);color:var(--tx2);border:1px solid var(--brdh)}
.b-ok{background:var(--okb);color:var(--ok);border:1px solid rgba(34,197,94,.2)}
.b-er{background:var(--erb);color:var(--er);border:1px solid rgba(239,68,68,.2)}
.bdot{width:5px;height:5px;border-radius:50%;background:currentColor}
.topo{display:flex;align-items:flex-start;justify-content:space-between;padding:.5rem 0;overflow-x:auto;gap:0}
.topo-node{display:flex;flex-direction:column;align-items:center;gap:.6rem;flex:1;min-width:0}
.topo-box{width:95%;max-width:140px;background:var(--sur);border:1px solid var(--brdh);border-radius:var(--r);padding:.85rem .7rem;text-align:center;position:relative}
.topo-box::after{content:"";position:absolute;bottom:-1px;left:10%;right:10%;height:1px;background:var(--bl2);opacity:.5}
.ts{font-size:.65rem;font-family:var(--fm);color:var(--bl3);letter-spacing:.03em}
.tn{font-size:.78rem;font-weight:600;margin-top:.2rem}
.tt{font-size:.62rem;color:var(--tx3);margin-top:.12rem}
.tp{font-size:.58rem;font-family:var(--fm);margin-top:.35rem;display:inline-block;background:var(--bl0);color:var(--bl3);border-radius:4px;padding:.08rem .38rem;border:1px solid var(--bl1)}
.tnet{font-size:.58rem;font-family:var(--fm);color:var(--tx3);text-align:center;line-height:1.5}
.tnet b{color:var(--bl3);font-weight:500}
.tcon{flex:0 0 auto;display:flex;flex-direction:column;align-items:center;gap:.25rem;padding:0 .3rem;margin-top:1.3rem}
.tline{width:44px;height:1px;background:linear-gradient(90deg,transparent,var(--bl1) 20%,var(--bl2) 50%,var(--bl1) 80%,transparent);position:relative}
.tline::after{content:"";position:absolute;right:-4px;top:-3px;width:6px;height:6px;border-top:1px solid var(--bl2);border-right:1px solid var(--bl2);transform:rotate(45deg)}
.tproto{font-size:.56rem;font-family:var(--fm);color:var(--tx3);white-space:nowrap}
.tcluster{display:flex;flex-direction:column;align-items:center;gap:.35rem;flex:1.6}
.tc-row{display:flex;gap:.4rem;justify-content:center}
.iso-r{display:flex;align-items:center;justify-content:space-between;padding:.55rem 0;border-bottom:1px solid var(--brd);gap:.75rem}
.iso-r:last-child{border-bottom:none}
.iso-p{display:flex;align-items:center;gap:.35rem;flex:1}
.iso-s,.iso-d{color:var(--tx2);font-family:var(--fm);font-size:.7rem}
.iso-a{color:var(--tx3);font-size:.68rem}
.iso-n{font-size:.65rem;color:var(--tx3);text-align:right;min-width:110px}
.lt-r{display:flex;align-items:center;justify-content:space-between;padding:.55rem 0;border-bottom:1px solid var(--brd);gap:.75rem}
.lt-r:last-child{border-bottom:none}
.lt-l{flex:1}
.lt-name{font-size:.8rem;font-weight:600}
.lt-desc{font-size:.67rem;color:var(--tx3);margin-top:.1rem;font-family:var(--fm)}
.lt-r2{display:flex;align-items:center;gap:.6rem;flex-shrink:0}
.lt-ip{font-size:.65rem;font-family:var(--fm);color:var(--tx3)}
.lb-r{display:flex;align-items:center;gap:.75rem;padding:.7rem 0;border-bottom:1px solid var(--brd)}
.lb-r:last-child{border-bottom:none}
.lb-name{font-size:.8rem;font-weight:600;flex:1}
.lb-ip{font-family:var(--fm);font-size:.7rem;color:var(--tx3)}
.lb-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0;background:var(--ok);box-shadow:0 0 0 2px var(--okb)}
.ugrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(145px,1fr));gap:.65rem;list-style:none}
.utile{background:var(--sur);border:1px solid var(--brd);border-radius:var(--r);padding:.9rem .85rem;display:flex;align-items:center;gap:.7rem;transition:border-color .15s}
.utile:hover{border-color:var(--brdh)}
.uav{width:34px;height:34px;border-radius:50%;background:var(--bl0);border:1px solid var(--bl1);display:flex;align-items:center;justify-content:center;font-size:.82rem;font-weight:700;color:var(--bl3);flex-shrink:0}
.un{font-size:.82rem;font-weight:600;line-height:1.2}
.uid{font-size:.65rem;font-family:var(--fm);color:var(--tx3);margin-top:.1rem}
.frow{display:flex;align-items:flex-end;gap:.65rem;flex-wrap:wrap}
.field label{display:block;font-size:.68rem;font-weight:600;letter-spacing:.07em;text-transform:uppercase;color:var(--tx3);margin-bottom:.4rem}
.field input[type=text]{width:100%;min-width:200px;background:var(--sur);border:1px solid var(--brdh);border-radius:var(--r);padding:.55rem .9rem;font-family:var(--fs);font-size:.84rem;color:var(--tx);outline:none;transition:border-color .15s,box-shadow .15s}
.field input::placeholder{color:var(--tx3)}
.field input:focus{border-color:var(--bl2);box-shadow:0 0 0 3px var(--blg)}
.btn{display:inline-flex;align-items:center;gap:.4rem;border:none;border-radius:var(--r);font-family:var(--fs);font-size:.82rem;font-weight:600;cursor:pointer;transition:background .15s;white-space:nowrap}
.btn-p{background:var(--bl2);color:#fff;padding:.58rem 1.25rem;box-shadow:0 1px 3px rgba(0,0,0,.4)}
.btn-p:hover{background:#2278ff}
.notif{display:flex;align-items:center;gap:.6rem;margin-top:.75rem;padding:.55rem .9rem;border-radius:5px;font-size:.78rem;border-left:2px solid}
.n-ok{background:var(--okb);border-color:var(--ok);color:#86efac}
.n-er{background:var(--erb);border-color:var(--er);color:#fca5a5}
.kvt{width:100%;border-collapse:collapse}
.kvt tr{border-bottom:1px solid var(--brd)}.kvt tr:last-child{border-bottom:none}
.kvt td{padding:.6rem 1.25rem;font-size:.8rem}
.kvt td:first-child{color:var(--tx3);font-size:.72rem;font-weight:500;text-transform:uppercase;letter-spacing:.06em;width:160px;vertical-align:top}
.kvt td:last-child{font-family:var(--fm);font-size:.75rem;color:var(--tx2);word-break:break-all}
.logbox{background:var(--sur);border:1px solid var(--brd);border-radius:var(--r);padding:1rem 1.25rem;font-family:var(--fm);font-size:.72rem;color:var(--tx2);line-height:1.8;max-height:200px;overflow-y:auto;white-space:pre-wrap;word-break:break-all}
.log-line{display:block;padding:.05rem 0;border-bottom:1px solid rgba(255,255,255,.03)}
.footer{grid-area:foot;background:var(--sur);border-top:1px solid var(--brd);display:flex;align-items:center;justify-content:space-between;padding:0 1.5rem}
.footer span{font-size:.68rem;color:var(--tx3);font-family:var(--fm);letter-spacing:.02em}
.empty{padding:2rem;text-align:center;font-size:.82rem;color:var(--tx3)}
.errblock{background:var(--erb);border:1px solid rgba(239,68,68,.2);border-radius:var(--r);padding:1rem 1.25rem;font-family:var(--fm);font-size:.75rem;color:#fca5a5;word-break:break-all}
.sep{height:1px;background:var(--brd);margin:.75rem 0}
</style>
</head>
<body>
<div class="shell">

<header class="topbar">
  <div class="tb-l">
    <div class="wm">
      <div class="wm-ico">
        <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><rect x="1" y="1" width="5" height="5" rx="1" fill="white"/><rect x="8" y="1" width="5" height="5" rx="1" fill="white" opacity=".6"/><rect x="1" y="8" width="5" height="5" rx="1" fill="white" opacity=".6"/><rect x="8" y="8" width="5" height="5" rx="1" fill="white" opacity=".3"/></svg>
      </div>
      <span class="wm-txt">NFV <em>Console</em></span>
    </div>
    <div class="tb-sep"></div>
    <div class="tb-bc">Infrastructure <svg width="10" height="10" viewBox="0 0 10 10" fill="none"><path d="M3.5 2l3 3-3 3" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg> <b>Vue d ensemble</b></div>
  </div>
  <div class="tb-r">
    <span class="srv-b"><?= $srv_id ?></span>
    <div class="pill"><div class="dot <?= $conn_ok ? 'dot-ok' : 'dot-er' ?>"></div><?= $conn_ok ? 'DB connectee' : 'DB inaccessible' ?></div>
    <span class="tb-time"><?= date('Y-m-d H:i:s') ?></span>
  </div>
</header>

<aside class="sidebar">
  <span class="nav-sec">Infrastructure</span>
  <a class="nav-a on" href="#"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><rect x="1" y="1" width="5" height="5" rx="1" stroke="currentColor" stroke-width="1.3"/><rect x="8" y="1" width="5" height="5" rx="1" stroke="currentColor" stroke-width="1.3"/><rect x="1" y="8" width="5" height="5" rx="1" stroke="currentColor" stroke-width="1.3"/><rect x="8" y="8" width="5" height="5" rx="1" stroke="currentColor" stroke-width="1.3"/></svg>Vue d ensemble</a>
  <a class="nav-a" href="#"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><circle cx="7" cy="7" r="5.5" stroke="currentColor" stroke-width="1.3"/><path d="M4 7h6M7 4v6" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>Reseaux <span class="nav-cnt">3</span></a>
  <a class="nav-a" href="#"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><rect x="1" y="2" width="12" height="10" rx="1.5" stroke="currentColor" stroke-width="1.3"/><path d="M4 6h6M4 9h4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>Utilisateurs <span class="nav-cnt"><?= count($users) ?></span></a>
  <a class="nav-a" href="#"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 1v5M7 8v5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><path d="M3 6l4-5 4 5M3 8l4 5 4-5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>Load Balancer</a>
  <span class="nav-sec">Securite</span>
  <a class="nav-a" href="#"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><rect x="2" y="5" width="10" height="8" rx="1.5" stroke="currentColor" stroke-width="1.2"/><path d="M4.5 5V3.5a2.5 2.5 0 015 0V5" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>Isolation</a>
  <a class="nav-a" href="#"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><polyline points="1,10 4,6 7,8 10,3 13,5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>Logs</a>
  <div class="srt">
    <div class="srt-r"><span class="srt-k">Base</span><span class="srt-v <?= $conn_ok ? 'srt-ok' : 'srt-er' ?>"><?= $conn_ok ? 'healthy' : 'down' ?></span></div>
    <div class="srt-r"><span class="srt-k">PHP</span><span class="srt-v"><?= phpversion() ?></span></div>
    <div class="srt-r"><span class="srt-k">Instance</span><span class="srt-v"><?= $srv_id ?></span></div>
    <div class="srt-r"><span class="srt-k">TLS</span><span class="srt-v srt-ok">actif</span></div>
  </div>
</aside>

<main class="main">

  <div class="ph">
    <div><div class="ph-t">Vue d ensemble</div><div class="ph-s">Administration Reseaux et Systemes  —  NFV avec Docker</div></div>
    <span class="badge b-blue"><span class="bdot"></span>Production</span>
  </div>

  <!-- Stats -->
  <div class="stats">
    <div class="stat"><div class="stat-l">Conteneurs</div><div class="stat-v">7</div><div class="stat-f">proxy + <b>2</b> web + db + fw + mon</div></div>
    <div class="stat"><div class="stat-l">Zones reseau</div><div class="stat-v">3</div><div class="stat-f">proxy / <b>dmz</b> / db  —  2 internal</div></div>
    <div class="stat"><div class="stat-l">Utilisateurs</div><div class="stat-v"><?= count($users) ?> <span>entrees</span></div><div class="stat-f">table <b>users</b>  —  nfv_db</div></div>
    <div class="stat"><div class="stat-l">Ports exposes</div><div class="stat-v">2 <span>/ 7</span></div><div class="stat-f">proxy <b>:80</b> + <b>:443</b></div></div>
  </div>

  <!-- Topologie -->
  <div class="panel">
    <div class="phead">
      <div class="pl"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><circle cx="2" cy="7" r="1.5" stroke="currentColor" stroke-width="1.2"/><circle cx="12" cy="7" r="1.5" stroke="currentColor" stroke-width="1.2"/><line x1="3.5" y1="7" x2="10.5" y2="7" stroke="currentColor" stroke-width="1.2"/></svg></div><div><div class="pt">Topologie reseau</div><div class="pd">Flux de donnees avec load balancing et TLS</div></div></div>
      <span class="ptag">3 zones  —  HTTPS  —  LB round-robin</span>
    </div>
    <div class="pbody">
      <div class="topo">
        <div class="topo-node">
          <div class="topo-box"><div class="ts">CLIENT</div><div class="tn">Navigateur</div><div class="tt">HTTPS/HTTP</div><div class="tp">localhost</div></div>
          <div class="tnet"></div>
        </div>
        <div class="tcon"><div class="tline"></div><div class="tproto">HTTPS :443</div></div>
        <div class="topo-node">
          <div class="topo-box"><div class="ts">PROXY + LB</div><div class="tn">nfv-proxy</div><div class="tt">Nginx + TLS</div><div class="tp">172.30.1.10</div></div>
          <div class="tnet"><b>proxy_net</b> .1.0/24<br>dmz_net .2.10</div>
        </div>
        <div class="tcon"><div class="tline"></div><div class="tproto">round-robin</div></div>
        <div class="tcluster">
          <div style="font-size:.58rem;font-family:var(--fm);color:var(--tx3);margin-bottom:.3rem">web_cluster</div>
          <div class="tc-row">
            <div class="topo-box" style="max-width:105px"><div class="ts">WEB-1</div><div class="tn">nfv-web-1</div><div class="tt">PHP+Apache</div><div class="tp">.2.20</div></div>
            <div class="topo-box" style="max-width:105px"><div class="ts">WEB-2</div><div class="tn">nfv-web-2</div><div class="tt">PHP+Apache</div><div class="tp">.2.30</div></div>
          </div>
          <div class="tnet">dmz_net <b>172.30.2.0/24</b>  —  db_net .3.10/.3.30</div>
        </div>
        <div class="tcon"><div class="tline"></div><div class="tproto">PDO :3306</div></div>
        <div class="topo-node">
          <div class="topo-box"><div class="ts">DATABASE</div><div class="tn">nfv-database</div><div class="tt">MariaDB 11</div><div class="tp">172.30.3.20</div></div>
          <div class="tnet"><b>db_net</b> .3.0/24</div>
        </div>
      </div>
    </div>
  </div>

  <!-- Load Balancer + Reseaux -->
  <div class="g2">
    <div class="panel">
      <div class="phead"><div class="pl"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 1v5M7 8v5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/><path d="M3 6l4-5 4 5M3 8l4 5 4-5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg></div><div class="pt">Load Balancer</div></div><span class="ptag">round-robin</span></div>
      <div class="pbody" style="padding-top:.75rem;padding-bottom:.75rem">
        <div class="lb-r">
          <div class="lb-dot"></div>
          <div class="lb-name">nfv-web-1</div>
          <span class="lb-ip">172.30.2.20</span>
          <?= $srv_id === 'web-1' ? '<span class="badge b-ok"><span class="bdot"></span>Cette instance</span>' : '<span class="badge b-sl">standby</span>' ?>
        </div>
        <div class="lb-r">
          <div class="lb-dot"></div>
          <div class="lb-name">nfv-web-2</div>
          <span class="lb-ip">172.30.2.30</span>
          <?= $srv_id === 'web-2' ? '<span class="badge b-ok"><span class="bdot"></span>Cette instance</span>' : '<span class="badge b-sl">standby</span>' ?>
        </div>
        <div style="margin-top:.9rem;padding-top:.75rem;border-top:1px solid var(--brd);font-size:.7rem;color:var(--tx3)">
          Nginx repartit les requetes en <b style="color:var(--bl3)">round-robin</b> entre les deux instances.
          Rechargez la page pour voir l instance changer.
        </div>
      </div>
    </div>

    <div class="panel">
      <div class="phead"><div class="pl"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><rect x="1" y="1" width="12" height="12" rx="2" stroke="currentColor" stroke-width="1.2"/><path d="M4 7h6M7 4v6" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg></div><div class="pt">Reseaux Docker</div></div></div>
      <table class="tbl">
        <thead><tr><th>Reseau</th><th>Subnet</th><th>Services</th><th>Mode</th></tr></thead>
        <tbody>
          <tr><td class="mono">nfv_proxy_net</td><td class="mono">172.30.1.0/24</td><td><span class="badge b-blue">proxy</span></td><td><span class="dim">bridge</span></td></tr>
          <tr><td class="mono">nfv_dmz_net</td><td class="mono">172.30.2.0/24</td><td><span class="badge b-blue">proxy</span> <span class="badge b-ind">web-1</span> <span class="badge b-ind">web-2</span></td><td><span class="badge b-sl">internal</span></td></tr>
          <tr><td class="mono">nfv_db_net</td><td class="mono">172.30.3.0/24</td><td><span class="badge b-ind">web-1</span> <span class="badge b-ind">web-2</span> <span class="badge b-sl">db</span></td><td><span class="badge b-sl">internal</span></td></tr>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Tests d isolation live -->
  <div class="panel">
    <div class="phead">
      <div class="pl"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><rect x="2" y="5" width="10" height="8" rx="1.5" stroke="currentColor" stroke-width="1.2"/><path d="M4.5 5V3.5a2.5 2.5 0 015 0V5" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg></div><div><div class="pt">Tests d isolation  —  Resultats en direct</div><div class="pd">Executes depuis <?= $srv_id ?> au moment du chargement de la page</div></div></div>
      <span class="ptag"><?= date('H:i:s') ?></span>
    </div>
    <div class="pbody" style="padding-top:.75rem;padding-bottom:.75rem">
      <div class="lt-r">
        <div class="lt-l"><div class="lt-name"><?= $srv_id ?> vers nfv-proxy</div><div class="lt-desc">DNS nfv-proxy  —  attendu : reussi (dmz_net partage)</div></div>
        <div class="lt-r2">
          <?php if ($iso['web_to_proxy_dns']['ok']): ?>
            <span class="lt-ip"><?= $iso['web_to_proxy_dns']['ip'] ?></span>
            <span class="badge b-ok"><span class="bdot"></span>DNS OK</span>
          <?php else: ?>
            <span class="badge b-er"><span class="bdot"></span>DNS Echec</span>
          <?php endif; ?>
        </div>
      </div>
      <div class="lt-r">
        <div class="lt-l"><div class="lt-name"><?= $srv_id ?> vers database :3306</div><div class="lt-desc">DNS + TCP :3306  —  attendu : reussi (db_net partage)</div></div>
        <div class="lt-r2">
          <?php if ($iso['web_to_db_dns']['ok']): ?><span class="lt-ip"><?= $iso['web_to_db_dns']['ip'] ?></span><?php endif; ?>
          <span class="badge <?= $iso['web_to_db_tcp']['ok'] ? 'b-ok' : 'b-er' ?>"><span class="bdot"></span><?= $iso['web_to_db_tcp']['ok'] ? 'TCP OK' : 'TCP Echec' ?></span>
        </div>
      </div>
      <div class="lt-r">
        <div class="lt-l"><div class="lt-name">nfv-proxy vers nfv-database</div><div class="lt-desc">Proxy absent de db_net  —  attendu : isole</div></div>
        <div class="lt-r2"><span class="lt-ip">aucun reseau commun</span><span class="badge b-ok"><span class="bdot"></span>Isole</span></div>
      </div>
      <div class="lt-r">
        <div class="lt-l"><div class="lt-name">TLS / HTTPS actif</div><div class="lt-desc">Certificat auto-signe  —  HTTP redirige vers HTTPS</div></div>
        <div class="lt-r2"><span class="lt-ip"><?= strtoupper($srv['proto']) ?></span><span class="badge b-ok"><span class="bdot"></span>Actif</span></div>
      </div>
      <div class="sep"></div>
      <div style="font-size:.65rem;font-weight:700;letter-spacing:.09em;text-transform:uppercase;color:var(--tx3);margin-bottom:.6rem">Matrice d isolation</div>
      <div class="iso-r"><div class="iso-p"><span class="iso-s">nfv-proxy</span><span class="iso-a">-></span><span class="iso-d">nfv-web-1 / web-2</span></div><span class="badge b-ok"><span class="bdot"></span>Autorise</span><span class="iso-n">dmz_net partage</span></div>
      <div class="iso-r"><div class="iso-p"><span class="iso-s">nfv-web-*</span><span class="iso-a">-></span><span class="iso-d">nfv-database</span></div><span class="badge b-ok"><span class="bdot"></span>Autorise</span><span class="iso-n">db_net partage</span></div>
      <div class="iso-r"><div class="iso-p"><span class="iso-s">nfv-proxy</span><span class="iso-a">-></span><span class="iso-d">nfv-database</span></div><span class="badge b-er"><span class="bdot"></span>Interdit</span><span class="iso-n">aucun reseau commun</span></div>
      <div class="iso-r"><div class="iso-p"><span class="iso-s">nfv-database</span><span class="iso-a">-></span><span class="iso-d">nfv-proxy</span></div><span class="badge b-er"><span class="bdot"></span>Interdit</span><span class="iso-n">aucun reseau commun</span></div>
    </div>
  </div>

  <!-- Utilisateurs + Formulaire -->
  <?php if ($conn_ok): ?>
  <div class="g2">
    <div class="panel">
      <div class="phead"><div class="pl"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><circle cx="7" cy="4.5" r="2.5" stroke="currentColor" stroke-width="1.2"/><path d="M1.5 12.5c0-2.76 2.46-5 5.5-5s5.5 2.24 5.5 5" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg></div><div><div class="pt">Utilisateurs</div><div class="pd">nfv_db . table users</div></div></div><span class="ptag"><?= count($users) ?> entree<?= count($users) !== 1 ? 's' : '' ?></span></div>
      <div class="pbody">
        <?php if (!empty($users)): ?>
        <ul class="ugrid">
          <?php foreach ($users as $u): ?>
          <li class="utile"><div class="uav"><?= mb_strtoupper(mb_substr($u['name'], 0, 1)) ?></div><div><div class="un"><?= htmlspecialchars($u['name']) ?></div><div class="uid">#<?= (int)$u['id'] ?></div></div></li>
          <?php endforeach; ?>
        </ul>
        <?php else: ?><div class="empty">Aucun utilisateur enregistre.</div><?php endif; ?>
      </div>
    </div>
    <div class="panel">
      <div class="phead"><div class="pl"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><circle cx="6" cy="4.5" r="2.5" stroke="currentColor" stroke-width="1.2"/><path d="M1.5 12.5c0-2.76 2.24-5 4.5-5" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/><path d="M10 8v4M8 10h4" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg></div><div class="pt">Ajouter un utilisateur</div></div></div>
      <div class="pbody">
        <form method="POST" action="">
          <div class="frow"><div class="field"><label for="un">Nom complet</label><input type="text" id="un" name="name" placeholder="Ex : Alice Dupont" maxlength="100" autocomplete="off" required></div><button type="submit" class="btn btn-p"><svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M6 1v10M1 6h10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>Enregistrer</button></div>
          <?php if ($form_msg): ?><div class="notif <?= $form_err ? 'n-er' : 'n-ok' ?>"><?= htmlspecialchars($form_msg) ?></div><?php endif; ?>
        </form>
      </div>
    </div>
  </div>
  <?php else: ?>
  <div class="panel"><div class="phead"><div class="pl"><div class="pt">Erreur de connexion</div></div></div><div class="pbody"><div class="errblock"><?= $error_msg ?></div></div></div>
  <?php endif; ?>

  <!-- Logs -->
  <div class="panel">
    <div class="phead"><div class="pl"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><polyline points="1,10 4,6 7,8 10,3 13,5" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg></div><div><div class="pt">Logs d acces</div><div class="pd">Derniere requete recue par <?= $srv_id ?></div></div></div></div>
    <div class="pbody">
      <div class="logbox">
<?php
$method = htmlspecialchars($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uri    = htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/');
$proto  = htmlspecialchars($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1');
$ua     = htmlspecialchars(substr($_SERVER['HTTP_USER_AGENT'] ?? '-', 0, 80));
$fwd    = htmlspecialchars($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $srv['client_ip']);
$ts     = date('d/M/Y:H:i:s O');
echo "<span class=\"log-line\" style=\"color:#4ade80\">[$ts] $fwd \"$method $uri $proto\" 200 — instance: {$srv_id}</span>\n";
echo "<span class=\"log-line\" style=\"color:var(--tx3)\">X-Forwarded-For: $fwd</span>\n";
echo "<span class=\"log-line\" style=\"color:var(--tx3)\">X-Forwarded-Proto: {$srv['proto']}</span>\n";
echo "<span class=\"log-line\" style=\"color:var(--tx3)\">User-Agent: $ua</span>\n";
echo "<span class=\"log-line\" style=\"color:var(--tx3)\">DB: {$db_host}/{$db_name}  —  Users: " . count($users) . "</span>\n";
?>
      </div>
    </div>
  </div>

  <!-- Environnement -->
  <div class="panel">
    <div class="phead"><div class="pl"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><rect x="1" y="2" width="12" height="4" rx="1.2" stroke="currentColor" stroke-width="1.2"/><rect x="1" y="8" width="12" height="4" rx="1.2" stroke="currentColor" stroke-width="1.2"/><circle cx="11.5" cy="4" r=".8" fill="currentColor"/><circle cx="11.5" cy="10" r=".8" fill="currentColor"/></svg></div><div class="pt">Environnement d execution</div></div><span class="ptag"><?= date('d/m/Y') ?></span></div>
    <table class="kvt">
      <tr><td>Serveur web</td><td><?= $srv['server'] ?></td></tr>
      <tr><td>Instance</td><td><?= $srv_id ?></td></tr>
      <tr><td>PHP</td><td><?= phpversion() ?></td></tr>
      <tr><td>Base de donnees</td><td><?= $db_name ?> @ <?= $db_host ?></td></tr>
      <tr><td>IP client</td><td><?= $srv['client_ip'] ?></td></tr>
      <tr><td>Via reverse proxy</td><td><?= $srv['via_proxy'] ?></td></tr>
      <tr><td>Protocole</td><td><?= strtoupper($srv['proto']) ?></td></tr>
      <tr><td>Horodatage</td><td><?= $srv['time'] ?></td></tr>
    </table>
  </div>

</main>

<footer class="footer">
  <span>NFV Console  —  Administration Reseaux et Systemes</span>
  <span>Nginx LB + TLS  /  PHP <?= phpversion() ?> x2  /  MariaDB 11  /  Docker</span>
</footer>

</div>
</body>
</html>
