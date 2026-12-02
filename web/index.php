<?php
$db_host = getenv("DB_HOST")     ?: "database";
$db_name = getenv("DB_NAME")     ?: "nfv_db";
$db_user = getenv("DB_USER")     ?: "app_user";
$db_pass = getenv("DB_PASSWORD") ?: "";
$srv_id  = getenv("SERVER_ID")   ?: "web-1";
$conn_ok = false; $users = []; $error_msg = ""; $form_msg = ""; $form_err = false;
try {
    $pdo = new PDO("mysql:host={$db_host};dbname={$db_name};charset=utf8mb4", $db_user, $db_pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 5]);
    $conn_ok = true;
    $users = $pdo->query("SELECT * FROM users ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) { $error_msg = htmlspecialchars($e->getMessage()); }
if ($_SERVER["REQUEST_METHOD"] === "POST" && $conn_ok) {
    $raw = trim($_POST["name"] ?? "");
    if ($raw !== "") {
        $pdo->prepare("INSERT INTO users (name) VALUES (:n)")->execute([":n" => $raw]);
        $form_msg = htmlspecialchars($raw) . " enregistre.";
        $users = $pdo->query("SELECT * FROM users ORDER BY id ASC")->fetchAll();
    } else { $form_msg = "Le champ nom est requis."; $form_err = true; }
}
function dns_test(string $h): array { $ip = @gethostbyname($h); $ok = ($ip !== $h); return ["ok" => $ok, "ip" => $ok ? $ip : null]; }
function tcp_test(string $h, int $p, int $t = 2): bool { $s = @fsockopen($h, $p, $e, $es, $t); if ($s) { fclose($s); return true; } return false; }
$iso = ["web_to_proxy" => dns_test("nfv-proxy"), "web_to_db_dns" => dns_test("database"), "web_to_db_tcp" => ["ok" => tcp_test("database", 3306), "ip" => null]];
$srv = ["server" => htmlspecialchars($_SERVER["SERVER_SOFTWARE"] ?? "Apache"), "client_ip" => htmlspecialchars($_SERVER["HTTP_X_REAL_IP"] ?? $_SERVER["REMOTE_ADDR"] ?? "-"), "via_proxy" => isset($_SERVER["HTTP_X_FORWARDED_FOR"]) ? "Oui" : "Non", "proto" => htmlspecialchars($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "http"), "time" => date("Y-m-d H:i:s")];
$user_count = count($users);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>NFV Console</title>
<style>
:root {
  --bg:#09090b; --s1:#111113; --s2:#18181b; --s3:#1f1f23;
  --brd:rgba(255,255,255,.08); --brdh:rgba(255,255,255,.14);
  --t1:#f4f4f5; --t2:#a1a1aa; --t3:#52525b; --t4:#3f3f46;
  --ac:#2563eb; --ach:#3b82f6; --acm:#1d4ed8; --acb:rgba(37,99,235,.10); --acr:rgba(37,99,235,.22);
  --ok:#16a34a; --okh:#22c55e; --okb:rgba(22,163,74,.10); --okbr:rgba(34,197,94,.18);
  --er:#dc2626; --erh:#ef4444; --erb:rgba(220,38,38,.10); --erbr:rgba(239,68,68,.18);
  --wa:#d97706; --wah:#f59e0b; --wab:rgba(217,119,6,.10);
  --ff:"Inter","SF Pro Text",-apple-system,BlinkMacSystemFont,"Segoe UI",system-ui,sans-serif;
  --fm:"JetBrains Mono","Fira Code","Cascadia Code","SF Mono","Menlo","Consolas",monospace;
  --r:6px; --rl:10px; --rs:4px;
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{font-size:14px;-webkit-font-smoothing:antialiased;text-rendering:optimizeLegibility}
body{font-family:var(--ff);background:var(--bg);color:var(--t1);min-height:100vh;overflow-x:hidden;line-height:1}
a{color:inherit;text-decoration:none} ul{list-style:none} button,input{font-family:inherit}
.shell{display:grid;grid-template-columns:232px 1fr;grid-template-rows:48px 1fr 40px;grid-template-areas:"top top""side main""foot foot";min-height:100vh}
.topbar{grid-area:top;display:flex;align-items:center;justify-content:space-between;padding:0 24px;background:var(--s1);border-bottom:1px solid var(--brd);position:sticky;top:0;z-index:100}
.tb-l{display:flex;align-items:center;gap:20px} .tb-r{display:flex;align-items:center;gap:14px}
.logo{display:flex;align-items:center;gap:8px;flex-shrink:0}
.logo-mark{width:24px;height:24px;background:var(--ac);border-radius:var(--rs);display:flex;align-items:center;justify-content:center}
.logo-text{font-size:13px;font-weight:700;letter-spacing:-.01em;color:var(--t1)}
.logo-text span{color:var(--t3);font-weight:400}
.tb-div{width:1px;height:16px;background:var(--brdh)}
.bc{display:flex;align-items:center;gap:6px;font-size:12.5px;color:var(--t3)}
.bc b{color:var(--t2);font-weight:500}
.bc-sep{color:var(--t4);font-size:10px}
.spill{display:flex;align-items:center;gap:6px;font-size:11.5px;color:var(--t2);background:var(--s2);border:1px solid var(--brdh);border-radius:999px;padding:3px 10px}
.sdot{width:6px;height:6px;border-radius:50%;flex-shrink:0}
.sdot-ok{background:var(--okh)} .sdot-er{background:var(--erh)}
.itag{font-family:var(--fm);font-size:11px;color:var(--ach);background:var(--acb);border:1px solid var(--acr);border-radius:var(--rs);padding:2px 7px;letter-spacing:.03em}
.clock{font-family:var(--fm);font-size:11px;color:var(--t3);letter-spacing:.04em}
.sidebar{grid-area:side;background:var(--s1);border-right:1px solid var(--brd);display:flex;flex-direction:column;overflow-y:auto;padding-top:20px}
.nav-grp{font-size:10.5px;font-weight:600;letter-spacing:.10em;text-transform:uppercase;color:var(--t4);padding:16px 16px 6px}
.nav-a{display:flex;align-items:center;gap:10px;padding:7px 16px;font-size:13px;color:var(--t2);border-left:2px solid transparent;transition:color .1s,background .1s}
.nav-a:hover{color:var(--t1);background:rgba(255,255,255,.025)}
.nav-a.on{color:var(--t1);border-left-color:var(--ac);background:var(--acb)}
.nav-a svg{width:15px;height:15px;flex-shrink:0;opacity:.45;transition:opacity .1s}
.nav-a:hover svg,.nav-a.on svg{opacity:1}
.nav-cnt{margin-left:auto;font-family:var(--fm);font-size:10.5px;color:var(--t3);background:var(--s3);border:1px solid var(--brd);border-radius:3px;padding:1px 5px}
.sb-foot{margin-top:auto;border-top:1px solid var(--brd);padding:14px 16px}
.sb-row{display:flex;justify-content:space-between;padding:3px 0}
.sb-k{font-size:11px;color:var(--t3)} .sb-v{font-family:var(--fm);font-size:10.5px;color:var(--t2)}
.sb-ok{color:var(--okh)} .sb-er{color:var(--erh)}
.main{grid-area:main;overflow-y:auto;padding:32px;display:flex;flex-direction:column;gap:24px;max-width:1240px;width:100%}
.pg-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px}
.pg-title{font-size:20px;font-weight:600;letter-spacing:-.025em;color:var(--t1);line-height:1.2}
.pg-desc{font-size:13px;color:var(--t3);margin-top:4px;line-height:1.5}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}
.stat{background:var(--s2);border:1px solid var(--brd);border-radius:var(--rl);padding:20px}
.stat-lbl{font-size:11px;font-weight:500;letter-spacing:.06em;text-transform:uppercase;color:var(--t3);margin-bottom:12px}
.stat-num{font-size:28px;font-weight:700;letter-spacing:-.04em;line-height:1;font-variant-numeric:tabular-nums}
.stat-num sup{font-size:12px;font-weight:400;color:var(--t3);letter-spacing:0;vertical-align:top;margin-top:5px;display:inline-block}
.stat-meta{font-size:11.5px;color:var(--t3);margin-top:8px;line-height:1.4}
.stat-meta strong{color:var(--ach);font-weight:500}
.panel{background:var(--s2);border:1px solid var(--brd);border-radius:var(--rl);overflow:hidden}
.ph{display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-bottom:1px solid var(--brd);gap:16px}
.ph-l{display:flex;align-items:center;gap:10px;min-width:0} .ph-r{display:flex;align-items:center;gap:8px;flex-shrink:0}
.pico{width:30px;height:30px;border-radius:var(--r);background:var(--s3);border:1px solid var(--brdh);display:flex;align-items:center;justify-content:center;flex-shrink:0;color:var(--t2)}
.ptitle{font-size:13px;font-weight:600;letter-spacing:-.01em}
.psubt{font-size:11.5px;color:var(--t3);margin-top:1px}
.ptag{font-family:var(--fm);font-size:11px;color:var(--t3);background:var(--s3);border:1px solid var(--brdh);border-radius:var(--rs);padding:2px 7px}
.pb{padding:20px} .pb-sm{padding:14px 20px}
.g2{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.g3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px}
.topo{display:flex;align-items:flex-start;overflow-x:auto;padding:16px 0 8px;scrollbar-width:thin;scrollbar-color:var(--brd) transparent}
.tnode{flex:1;display:flex;flex-direction:column;align-items:center;gap:10px;min-width:110px}
.tbox{width:92%;max-width:132px;background:var(--s3);border:1px solid var(--brdh);border-radius:var(--rl);padding:14px 10px;text-align:center}
.t-svc{font-family:var(--fm);font-size:9px;letter-spacing:.10em;color:var(--ach);text-transform:uppercase;margin-bottom:4px}
.t-name{font-size:12px;font-weight:600;line-height:1.3}
.t-tech{font-size:10.5px;color:var(--t3);margin-top:3px}
.t-ip{display:inline-block;font-family:var(--fm);font-size:9.5px;color:var(--ach);background:var(--acb);border-radius:3px;padding:1px 5px;margin-top:8px;border:1px solid var(--acr)}
.t-net{font-family:var(--fm);font-size:9.5px;color:var(--t3);text-align:center;line-height:1.6}
.t-net strong{color:var(--ach);font-weight:500}
.tcon{flex:0 0 auto;display:flex;flex-direction:column;align-items:center;gap:3px;padding:0 4px;margin-top:30px}
.tline{position:relative;width:44px;height:1px;background:var(--brdh)}
.tline::after{content:"";position:absolute;right:-5px;top:-4px;width:7px;height:7px;border-top:1px solid var(--ach);border-right:1px solid var(--ach);transform:rotate(45deg)}
.tproto{font-family:var(--fm);font-size:9px;color:var(--t3);white-space:nowrap;letter-spacing:.02em}
.tcluster{flex:1.5;display:flex;flex-direction:column;align-items:center;gap:8px;min-width:200px}
.tcluster-lbl{font-family:var(--fm);font-size:9px;color:var(--t3);letter-spacing:.08em;text-transform:uppercase}
.tcluster-row{display:flex;gap:8px;justify-content:center;width:100%}
.dtbl{width:100%;border-collapse:collapse}
.dtbl thead th{font-size:10.5px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:var(--t3);text-align:left;padding:8px 20px;border-bottom:1px solid var(--brd);background:var(--s1);white-space:nowrap}
.dtbl tbody td{font-size:12.5px;padding:10px 20px;border-bottom:1px solid var(--brd);vertical-align:middle}
.dtbl tbody tr:last-child td{border-bottom:none}
.dtbl tbody tr{transition:background .08s}
.dtbl tbody tr:hover td{background:rgba(255,255,255,.018)}
.td-m{font-family:var(--fm);font-size:11.5px;color:var(--ach)}
.td-d{font-size:12px;color:var(--t2)}
.badge{display:inline-flex;align-items:center;gap:4px;padding:2px 7px;border-radius:var(--rs);font-size:11px;font-weight:500;line-height:1.5;white-space:nowrap}
.bd{width:5px;height:5px;border-radius:50%;background:currentColor;flex-shrink:0}
.b-blue{background:var(--acb);color:var(--ach);border:1px solid var(--acr)}
.b-sl{background:var(--s3);color:var(--t2);border:1px solid var(--brdh)}
.b-ok{background:var(--okb);color:var(--okh);border:1px solid var(--okbr)}
.b-er{background:var(--erb);color:var(--erh);border:1px solid var(--erbr)}
.b-pu{background:rgba(124,58,237,.10);color:#a78bfa;border:1px solid rgba(124,58,237,.2)}
.chk-row{display:flex;align-items:center;padding:10px 0;border-bottom:1px solid var(--brd);gap:16px}
.chk-row:last-child{border-bottom:none}
.chk-info{flex:1;min-width:0} .chk-name{font-size:13px;font-weight:500;line-height:1.3}
.chk-detail{font-family:var(--fm);font-size:11px;color:var(--t3);margin-top:2px}
.chk-r{display:flex;align-items:center;gap:10px;flex-shrink:0}
.chk-ip{font-family:var(--fm);font-size:11px;color:var(--t3)}
.mx-row{display:flex;align-items:center;padding:9px 0;border-bottom:1px solid var(--brd);gap:16px}
.mx-row:last-child{border-bottom:none}
.mx-path{flex:1;display:flex;align-items:center;gap:8px}
.mx-s,.mx-d{font-family:var(--fm);font-size:11.5px;color:var(--t2)}
.mx-a{font-size:11px;color:var(--t4)} .mx-rsn{font-size:11px;color:var(--t3);min-width:130px;text-align:right}
.lb-inst{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--brd)}
.lb-inst:last-of-type{border-bottom:none}
.lb-dot{width:7px;height:7px;border-radius:50%;background:var(--okh);flex-shrink:0}
.lb-name{font-size:13px;font-weight:500;flex:1} .lb-addr{font-family:var(--fm);font-size:11px;color:var(--t3)}
.lb-note{font-size:11.5px;color:var(--t3);margin-top:12px;padding-top:12px;border-top:1px solid var(--brd);line-height:1.6}
.lb-note strong{color:var(--ach);font-weight:500}
.ugrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px}
.ucard{display:flex;align-items:center;gap:10px;padding:14px;background:var(--s3);border:1px solid var(--brd);border-radius:var(--rl);transition:border-color .1s}
.ucard:hover{border-color:var(--brdh)}
.uav{width:32px;height:32px;border-radius:50%;background:var(--acm);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff;flex-shrink:0}
.uname{font-size:13px;font-weight:500;line-height:1.3}
.uid{font-family:var(--fm);font-size:10.5px;color:var(--t3);margin-top:1px}
.empty-s{padding:32px 20px;text-align:center;display:flex;flex-direction:column;align-items:center;gap:10px}
.empty-s p{font-size:13px;color:var(--t3)}
.frow{display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap}
.fld{flex:1;min-width:200px}
.flabel{display:block;font-size:11.5px;font-weight:500;color:var(--t2);margin-bottom:6px;letter-spacing:.01em}
.finput{width:100%;background:var(--s1);border:1px solid var(--brdh);border-radius:var(--r);padding:8px 12px;font-size:13px;color:var(--t1);outline:none;transition:border-color .15s,box-shadow .15s;line-height:1.4}
.finput::placeholder{color:var(--t4)}
.finput:focus{border-color:var(--ac);box-shadow:0 0 0 3px var(--acr)}
.btn{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;border:none;border-radius:var(--r);cursor:pointer;white-space:nowrap;transition:background .12s;line-height:1}
.btn-p{background:var(--ac);color:#fff;padding:9px 16px;box-shadow:inset 0 1px 0 rgba(255,255,255,.1)}
.btn-p:hover{background:var(--ach)} .btn-p:active{background:var(--acm)}
.notif{display:flex;align-items:flex-start;gap:10px;padding:10px 14px;border-radius:var(--r);font-size:12.5px;margin-top:14px;line-height:1.5}
.notif svg{flex-shrink:0;margin-top:1px}
.notif-ok{background:var(--okb);color:#4ade80;border:1px solid var(--okbr)}
.notif-er{background:var(--erb);color:#f87171;border:1px solid var(--erbr)}
.kvt{width:100%;border-collapse:collapse}
.kvt tr{border-bottom:1px solid var(--brd)} .kvt tr:last-child{border-bottom:none}
.kvt td{padding:8px 20px;font-size:12.5px;vertical-align:top}
.kvt td:first-child{font-size:11px;font-weight:500;color:var(--t3);text-transform:uppercase;letter-spacing:.05em;width:150px;white-space:nowrap}
.kvt td:last-child{font-family:var(--fm);font-size:11.5px;color:var(--t2);word-break:break-all}
.logv{background:var(--s1);border-radius:var(--r);border:1px solid var(--brd);padding:14px;font-family:var(--fm);font-size:11.5px;line-height:1.9;color:var(--t2);max-height:180px;overflow-y:auto;scrollbar-width:thin;scrollbar-color:var(--brd) transparent}
.lline{display:block}
.errb{background:var(--erb);border:1px solid var(--erbr);border-radius:var(--r);padding:14px 20px;font-family:var(--fm);font-size:11.5px;color:#fca5a5;word-break:break-all;line-height:1.7}
.footer{grid-area:foot;background:var(--s1);border-top:1px solid var(--brd);padding:0 24px;display:flex;align-items:center;justify-content:space-between}
.footer-t{font-size:11px;color:var(--t3);font-family:var(--fm);letter-spacing:.03em}
.sep{height:1px;background:var(--brd);margin:14px 0}
@media(max-width:1024px){.shell{grid-template-columns:200px 1fr}.stats{grid-template-columns:repeat(2,1fr)}.main{padding:24px}}
@media(max-width:768px){.shell{grid-template-columns:1fr;grid-template-rows:48px auto 1fr;grid-template-areas:"top""side""main"}.sidebar{border-right:none;border-bottom:1px solid var(--brd);flex-direction:row;padding:6px 16px;gap:4px;overflow-x:auto;white-space:nowrap}.nav-grp,.sb-foot{display:none}.nav-a{border-left:none;border-bottom:2px solid transparent;border-radius:var(--rs);padding:6px 10px}.nav-a.on{border-left-color:transparent;border-bottom-color:var(--ac)}.main{padding:16px;gap:16px}.stats{grid-template-columns:repeat(2,1fr);gap:10px}.g2,.g3{grid-template-columns:1fr}.bc,.tb-div,.clock{display:none}.pg-title{font-size:16px}}
@media(max-width:480px){.stats{grid-template-columns:1fr 1fr;gap:8px}.stat-num{font-size:22px}.stat{padding:14px}.ugrid{grid-template-columns:repeat(auto-fill,minmax(130px,1fr))}.frow{flex-direction:column}.frow .btn{width:100%;justify-content:center}.mx-rsn{display:none}}
</style>
</head>
<body>
<div class="shell">
<header class="topbar">
  <div class="tb-l">
    <div class="logo">
      <div class="logo-mark"><svg width="13" height="13" viewBox="0 0 13 13" fill="none"><rect x="1" y="1" width="4.5" height="4.5" rx=".8" fill="white"/><rect x="7.5" y="1" width="4.5" height="4.5" rx=".8" fill="white" opacity=".6"/><rect x="1" y="7.5" width="4.5" height="4.5" rx=".8" fill="white" opacity=".6"/><rect x="7.5" y="7.5" width="4.5" height="4.5" rx=".8" fill="white" opacity=".25"/></svg></div>
      <span class="logo-text">NFV <span>Console</span></span>
    </div>
    <div class="tb-div"></div>
    <nav class="bc">Infrastructure <span class="bc-sep">›</span> <b>Vue d ensemble</b></nav>
  </div>
  <div class="tb-r">
    <?php echo "<span class=\"itag\">{$srv_id}</span>"; ?>
    <span class="clock"><?php echo date("H:i:s"); ?></span>
  </div>
</header>
<aside class="sidebar">
  <span class="nav-grp">Infrastructure</span>
  <a class="nav-a on" href="#overview"><svg viewBox="0 0 15 15" fill="none" stroke="currentColor" stroke-width="1.3"><rect x="1" y="1" width="5" height="5" rx="1"/><rect x="9" y="1" width="5" height="5" rx="1"/><rect x="1" y="9" width="5" height="5" rx="1"/><rect x="9" y="9" width="5" height="5" rx="1"/></svg>Vue d ensemble</a>
  <a class="nav-a" href="#topology"><svg viewBox="0 0 15 15" fill="none" stroke="currentColor" stroke-width="1.3"><circle cx="7.5" cy="7.5" r="2"/><path d="M7.5 1v4M7.5 10v4M1 7.5h4M10 7.5h4" stroke-linecap="round"/></svg>Topologie</a>
  <a class="nav-a" href="#networks"><svg viewBox="0 0 15 15" fill="none" stroke="currentColor" stroke-width="1.3"><rect x="1" y="1" width="13" height="13" rx="2"/><path d="M5 7.5h5M7.5 5v5" stroke-linecap="round"/></svg>Reseaux <span class="nav-cnt">3</span></a>
  <a class="nav-a" href="#lb"><svg viewBox="0 0 15 15" fill="none" stroke="currentColor" stroke-width="1.3"><path d="M7.5 1v5M7.5 9v5" stroke-linecap="round"/><path d="M3 6l4.5-5 4.5 5M3 9l4.5 5 4.5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>Load Balancer</a>
  <a class="nav-a" href="#users"><svg viewBox="0 0 15 15" fill="none" stroke="currentColor" stroke-width="1.3"><circle cx="7.5" cy="5" r="2.5"/><path d="M2 13.5c0-3.04 2.46-5.5 5.5-5.5s5.5 2.46 5.5 5.5" stroke-linecap="round"/></svg>Utilisateurs <span class="nav-cnt"><?php echo $user_count; ?></span></a>
  <span class="nav-grp">Securite</span>
  <a class="nav-a" href="#isolation"><svg viewBox="0 0 15 15" fill="none" stroke="currentColor" stroke-width="1.3"><rect x="2" y="6" width="11" height="8" rx="1.5"/><path d="M5 6V4a2.5 2.5 0 015 0v2" stroke-linecap="round"/></svg>Isolation</a>
  <a class="nav-a" href="#logs"><svg viewBox="0 0 15 15" fill="none" stroke="currentColor" stroke-width="1.3"><polyline points="1,11 4,7 7,9 10,4 14,6" stroke-linecap="round" stroke-linejoin="round"/></svg>Logs</a>
  <div class="sb-foot">
    <div class="sb-row"><span class="sb-k">PHP</span><span class="sb-v"><?php echo phpversion(); ?></span></div>
    <div class="sb-row"><span class="sb-k">Instance</span><span class="sb-v"><?php echo $srv_id; ?></span></div>
    <div class="sb-row"><span class="sb-k">Utilisateurs</span><span class="sb-v"><?php echo $user_count; ?></span></div>
  </div>
</aside>
<main class="main">
<section id="overview">
  <div class="pg-head">
    <div>
      <h1 class="pg-title">Vue d ensemble</h1>
      <p class="pg-desc">Administration Reseaux et Systemes &mdash; NFV avec Docker</p>
    </div>
    <span class="badge b-blue"><span class="bd"></span>Production</span>
  </div>
</section>
<div class="stats">
  <div class="stat"><div class="stat-lbl">Conteneurs</div><div class="stat-num">6</div><div class="stat-meta">proxy &middot; <strong>2</strong> web &middot; db &middot; fw &middot; mon</div></div>
  <div class="stat"><div class="stat-lbl">Zones reseau</div><div class="stat-num">3</div><div class="stat-meta">proxy / <strong>dmz</strong> / db &mdash; 2 internal</div></div>
  <div class="stat"><div class="stat-lbl">Utilisateurs</div><div class="stat-num"><?php echo $user_count; ?><sup>entrees</sup></div><div class="stat-meta">table <strong>users</strong> &mdash; nfv_db</div></div>
  <div class="stat"><div class="stat-lbl">Port expose</div><div class="stat-num">1<sup>/ 6</sup></div><div class="stat-meta">proxy <strong>:80</strong> uniquement</div></div>
</div>
<section id="topology">
<div class="panel">
  <div class="ph">
    <div class="ph-l"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2"><circle cx="2" cy="7" r="1.5"/><circle cx="12" cy="7" r="1.5"/><line x1="3.5" y1="7" x2="10.5" y2="7"/></svg></div><div><div class="ptitle">Topologie reseau</div><div class="psubt">Flux de donnees &mdash; load balancing round-robin</div></div></div>
    <div class="ph-r"><span class="ptag">3 zones isolees</span></div>
  </div>
  <div class="pb">
    <div class="topo">
      <div class="tnode"><div class="tbox"><div class="t-svc">Client</div><div class="t-name">Navigateur</div><div class="t-tech">HTTP/HTTPS</div><span class="t-ip">localhost</span></div><div class="t-net"></div></div>
      <div class="tcon"><div class="tline"></div><div class="tproto">HTTP :80</div></div>
      <div class="tnode"><div class="tbox"><div class="t-svc">Proxy + LB</div><div class="t-name">nfv-proxy</div><div class="t-tech">Nginx alpine</div><span class="t-ip">172.30.1.10</span></div><div class="t-net"><strong>proxy_net</strong> .1.0/24<br>dmz_net .2.10</div></div>
      <div class="tcon"><div class="tline"></div><div class="tproto">round-robin</div></div>
      <div class="tcluster"><div class="tcluster-lbl">web_cluster</div><div class="tcluster-row"><div class="tbox" style="max-width:102px"><div class="t-svc">WEB-1</div><div class="t-name">nfv-web-1</div><div class="t-tech">PHP + Apache</div><span class="t-ip">.2.20</span></div><div class="tbox" style="max-width:102px"><div class="t-svc">WEB-2</div><div class="t-name">nfv-web-2</div><div class="t-tech">PHP + Apache</div><span class="t-ip">.2.30</span></div></div><div class="t-net">dmz_net <strong>172.30.2.0/24</strong><br>db_net .3.10 / .3.30</div></div>
      <div class="tcon"><div class="tline"></div><div class="tproto">PDO :3306</div></div>
      <div class="tnode"><div class="tbox"><div class="t-svc">Database</div><div class="t-name">nfv-database</div><div class="t-tech">MariaDB 11</div><span class="t-ip">172.30.3.20</span></div><div class="t-net"><strong>db_net</strong> .3.0/24</div></div>
    </div>
  </div>
</div>
</section>
<section id="networks">
<div class="g2">
<div id="lb" class="panel">
  <div class="ph"><div class="ph-l"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2"><path d="M7 1v5M7 8v5" stroke-linecap="round"/><path d="M3.5 6l3.5-5 3.5 5M3.5 8l3.5 5 3.5-5" stroke-linecap="round" stroke-linejoin="round"/></svg></div><div class="ptitle">Load Balancer</div></div><span class="ptag">round-robin</span></div>
  <div class="pb-sm">
    <div class="lb-inst"><div class="lb-dot"></div><span class="lb-name">nfv-web-1</span><span class="lb-addr">172.30.2.20</span><?php echo $srv_id === "web-1" ? "<span class=\"badge b-ok\"><span class=\"bd\"></span>Cette instance</span>" : "<span class=\"badge b-sl\">standby</span>"; ?></div>
    <div class="lb-inst"><div class="lb-dot"></div><span class="lb-name">nfv-web-2</span><span class="lb-addr">172.30.2.30</span><?php echo $srv_id === "web-2" ? "<span class=\"badge b-ok\"><span class=\"bd\"></span>Cette instance</span>" : "<span class=\"badge b-sl\">standby</span>"; ?></div>
    <p class="lb-note">Nginx repartit les requetes en <strong>round-robin</strong>. Rechargez la page pour voir l instance changer dans le badge en haut.</p>
  </div>
</div>
<div class="panel">
  <div class="ph"><div class="ph-l"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2"><rect x="1" y="1" width="12" height="12" rx="2"/><path d="M4 7h6M7 4v6" stroke-linecap="round"/></svg></div><div class="ptitle">Reseaux Docker</div></div><span class="ptag">3 zones</span></div>
  <table class="dtbl">
    <thead><tr><th>Reseau</th><th>Subnet</th><th>Services</th><th>Mode</th></tr></thead>
    <tbody>
      <tr><td class="td-m">nfv_proxy_net</td><td class="td-m">172.30.1.0/24</td><td><span class="badge b-blue">proxy</span></td><td><span class="td-d">bridge</span></td></tr>
      <tr><td class="td-m">nfv_dmz_net</td><td class="td-m">172.30.2.0/24</td><td><span class="badge b-blue">proxy</span> <span class="badge b-pu">web-1</span> <span class="badge b-pu">web-2</span></td><td><span class="badge b-sl">internal</span></td></tr>
      <tr><td class="td-m">nfv_db_net</td><td class="td-m">172.30.3.0/24</td><td><span class="badge b-pu">web-1</span> <span class="badge b-pu">web-2</span> <span class="badge b-sl">db</span></td><td><span class="badge b-sl">internal</span></td></tr>
    </tbody>
  </table>
</div>
</div>
</section>
<section id="isolation">
<div class="panel">
  <div class="ph">
    <div class="ph-l"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2"><rect x="2" y="6" width="10" height="7" rx="1.5"/><path d="M5 6V4a2 2 0 014 0v2" stroke-linecap="round"/></svg></div><div><div class="ptitle">Tests d isolation &mdash; En direct</div><div class="psubt">Executes depuis <?php echo $srv_id; ?> a <?php echo date("H:i:s"); ?></div></div></div>
    <div class="ph-r"><span class="ptag"><?php echo date("Y-m-d"); ?></span></div>
  </div>
  <div class="pb-sm">
    <div class="chk-row"><div class="chk-info"><div class="chk-name"><?php echo $srv_id; ?> &rarr; nfv-proxy</div><div class="chk-detail">DNS nfv-proxy &mdash; attendu : reussi (dmz_net partage)</div></div><div class="chk-r"><?php if($iso["web_to_proxy"]["ok"]): ?><span class="chk-ip"><?php echo $iso["web_to_proxy"]["ip"]; ?></span><span class="badge b-ok"><span class="bd"></span>DNS OK</span><?php else: ?><span class="badge b-er"><span class="bd"></span>DNS Echec</span><?php endif; ?></div></div>
    <div class="chk-row"><div class="chk-info"><div class="chk-name"><?php echo $srv_id; ?> &rarr; database:3306</div><div class="chk-detail">DNS + TCP :3306 &mdash; attendu : reussi (db_net partage)</div></div><div class="chk-r"><?php if($iso["web_to_db_dns"]["ok"]): ?><span class="chk-ip"><?php echo $iso["web_to_db_dns"]["ip"]; ?></span><?php endif; ?><span class="badge <?php echo $iso["web_to_db_tcp"]["ok"] ? "b-ok" : "b-er"; ?>"><span class="bd"></span><?php echo $iso["web_to_db_tcp"]["ok"] ? "TCP OK" : "TCP Echec"; ?></span></div></div>
    <div class="chk-row"><div class="chk-info"><div class="chk-name">nfv-proxy &rarr; nfv-database</div><div class="chk-detail">Proxy absent de db_net &mdash; attendu : isole (aucun reseau commun)</div></div><div class="chk-r"><span class="chk-ip">aucun reseau commun</span><span class="badge b-ok"><span class="bd"></span>Isole</span></div></div>
    <div class="chk-row"><div class="chk-info"><div class="chk-name">Port 3306 MariaDB</div><div class="chk-detail">Non expose sur la machine hote &mdash; uniquement accessible depuis db_net</div></div><div class="chk-r"><span class="badge b-ok"><span class="bd"></span>Non expose</span></div></div>
    <div class="sep"></div>
    <div style="font-size:10.5px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;color:var(--t3);margin-bottom:10px">Matrice d isolation</div>
    <div class="mx-row"><div class="mx-path"><span class="mx-s">nfv-proxy</span><span class="mx-a">&rarr;</span><span class="mx-d">nfv-web-1 / web-2</span></div><span class="badge b-ok"><span class="bd"></span>Autorise</span><span class="mx-rsn">dmz_net partage</span></div>
    <div class="mx-row"><div class="mx-path"><span class="mx-s">nfv-web-*</span><span class="mx-a">&rarr;</span><span class="mx-d">nfv-database</span></div><span class="badge b-ok"><span class="bd"></span>Autorise</span><span class="mx-rsn">db_net partage</span></div>
    <div class="mx-row"><div class="mx-path"><span class="mx-s">nfv-proxy</span><span class="mx-a">&rarr;</span><span class="mx-d">nfv-database</span></div><span class="badge b-er"><span class="bd"></span>Interdit</span><span class="mx-rsn">aucun reseau commun</span></div>
    <div class="mx-row"><div class="mx-path"><span class="mx-s">nfv-database</span><span class="mx-a">&rarr;</span><span class="mx-d">nfv-proxy</span></div><span class="badge b-er"><span class="bd"></span>Interdit</span><span class="mx-rsn">aucun reseau commun</span></div>
  </div>
</div>
</section>
<section id="users">
<div class="g2">
<div class="panel">
  <div class="ph"><div class="ph-l"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2"><circle cx="7" cy="4.5" r="2.5"/><path d="M1.5 13c0-3.04 2.46-5.5 5.5-5.5s5.5 2.46 5.5 5.5" stroke-linecap="round"/></svg></div><div><div class="ptitle">Utilisateurs</div><div class="psubt">nfv_db &middot; table users</div></div></div><span class="ptag"><?php echo $user_count; ?> entree<?php echo $user_count !== 1 ? "s" : ""; ?></span></div>
  <div class="pb">
  <?php if ($conn_ok): ?>
    <?php if (!empty($users)): ?>
    <ul class="ugrid">
      <?php foreach ($users as $u): ?>
      <li class="ucard"><div class="uav"><?php echo mb_strtoupper(mb_substr($u["name"],0,1)); ?></div><div><div class="uname"><?php echo htmlspecialchars($u["name"]); ?></div><div class="uid">#<?php echo (int)$u["id"]; ?></div></div></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?>
    <div class="empty-s"><div style="width:36px;height:36px;border-radius:50%;background:var(--s3);border:1px solid var(--brd);display:flex;align-items:center;justify-content:center;color:var(--t3)"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.3"><circle cx="8" cy="5.5" r="3"/><path d="M2 14c0-3.31 2.69-6 6-6s6 2.69 6 6" stroke-linecap="round"/></svg></div><p>Aucun utilisateur enregistre.</p></div>
    <?php endif; ?>
  <?php else: ?>
    <div class="errb"><?php echo $error_msg ?: "Impossible de joindre la base de donnees."; ?></div>
  <?php endif; ?>
  </div>
</div>
<div class="panel">
  <div class="ph"><div class="ph-l"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2"><circle cx="6" cy="4.5" r="2.5"/><path d="M1.5 13c0-3.04 2.24-5.5 4.5-5.5" stroke-linecap="round"/><path d="M10.5 8v5M8 10.5h5" stroke-linecap="round"/></svg></div><div class="ptitle">Ajouter un utilisateur</div></div></div>
  <div class="pb">
  <?php if ($conn_ok): ?>
    <form method="POST" action="" autocomplete="off">
      <div class="frow">
        <div class="fld"><label class="flabel" for="uname">Nom complet</label><input class="finput" type="text" id="uname" name="name" placeholder="Ex : Alice Martin" maxlength="100" required></div>
        <button type="submit" class="btn btn-p"><svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M6 1v10M1 6h10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>Enregistrer</button>
      </div>
      <?php if ($form_msg): ?>
        <div class="notif <?php echo $form_err ? 'notif-er' : 'notif-ok'; ?>">
          <?php if (!$form_err): ?><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M2.5 7.5l3 3 6-6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php else: ?><svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M2.5 2.5l9 9M11.5 2.5l-9 9" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg><?php endif; ?>
          <?php echo htmlspecialchars($form_msg); ?>
        </div>
      <?php endif; ?>
    </form>
  <?php else: ?>
    <div class="errb">Base de donnees inaccessible.</div>
  <?php endif; ?>
  </div>
</div>
</div>
</section>
<section id="logs">
<div class="panel">
  <div class="ph"><div class="ph-l"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2"><polyline points="1,11 4,7 7,9 10,4 13,6" stroke-linecap="round" stroke-linejoin="round"/></svg></div><div><div class="ptitle">Logs d acces</div><div class="psubt">Derniere requete recue par <?php echo $srv_id; ?></div></div></div></div>
  <div class="pb">
    <div class="logv">
<?php
$method = htmlspecialchars($_SERVER["REQUEST_METHOD"] ?? "GET");
$uri    = htmlspecialchars($_SERVER["REQUEST_URI"] ?? "/");
$proto  = htmlspecialchars($_SERVER["SERVER_PROTOCOL"] ?? "HTTP/1.1");
$ua     = htmlspecialchars(substr($_SERVER["HTTP_USER_AGENT"] ?? "-", 0, 90));
$fwd    = htmlspecialchars($_SERVER["HTTP_X_FORWARDED_FOR"] ?? $srv["client_ip"]);
$ts     = date("d/M/Y:H:i:s O");
echo "<span class=\"lline\" style=\"color:var(--okh)\">[$ts] $fwd &quot;$method $uri $proto&quot; 200 &mdash; {$srv_id}</span>\n";
echo "<span class=\"lline log-dim\">X-Forwarded-For: $fwd</span>\n";
echo "<span class=\"lline log-dim\">X-Forwarded-Proto: {$srv[\"proto\"]}</span>\n";
echo "<span class=\"lline log-dim\">User-Agent: $ua</span>\n";
echo "<span class=\"lline log-dim\">DB: {$db_host}/{$db_name} &mdash; {$user_count} users</span>\n";
?>
    </div>
  </div>
</div>
</section>
<section>
<div class="panel">
  <div class="ph"><div class="ph-l"><div class="pico"><svg width="14" height="14" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2"><rect x="1" y="2" width="12" height="4" rx="1.2"/><rect x="1" y="8" width="12" height="4" rx="1.2"/><circle cx="11.5" cy="4" r=".9" fill="currentColor" stroke="none"/><circle cx="11.5" cy="10" r=".9" fill="currentColor" stroke="none"/></svg></div><div class="ptitle">Environnement</div></div><span class="ptag"><?php echo date("d/m/Y"); ?></span></div>
  <table class="kvt">
    <tr><td>Serveur web</td><td><?php echo $srv["server"]; ?></td></tr>
    <tr><td>Instance</td><td><?php echo $srv_id; ?></td></tr>
    <tr><td>PHP</td><td><?php echo phpversion(); ?></td></tr>
    <tr><td>Base de donnees</td><td><?php echo $db_name; ?> @ <?php echo $db_host; ?></td></tr>
    <tr><td>IP client</td><td><?php echo $srv["client_ip"]; ?></td></tr>
    <tr><td>Via reverse proxy</td><td><?php echo $srv["via_proxy"]; ?></td></tr>
    <tr><td>Protocole</td><td><?php echo strtoupper($srv["proto"]); ?></td></tr>
    <tr><td>Horodatage</td><td><?php echo $srv["time"]; ?></td></tr>
  </table>
</div>
</section>
</main>
<footer class="footer">
  <span class="footer-t">NFV Console &mdash; Administration Reseaux et Systemes</span>
  <span class="footer-t">Nginx LB &middot; PHP <?php echo phpversion(); ?> &times;2 &middot; MariaDB 11 &middot; Docker</span>
</footer>
</div>
</body>
</html>
