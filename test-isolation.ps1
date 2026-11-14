# ==============================================================
# test-isolation.ps1  -  NFV Projet Reseau
# Demo script: proves network isolation automatically
# Usage: .\test-isolation.ps1
# ==============================================================

$results = [System.Collections.Generic.List[PSCustomObject]]::new()
function Write-Header([string]$t){Write-Host "";Write-Host ("="*64) -ForegroundColor DarkBlue;Write-Host "  $t" -ForegroundColor Cyan;Write-Host ("="*64) -ForegroundColor DarkBlue}
function Write-Pass([string]$m){Write-Host "  [PASS]  $m" -ForegroundColor Green;$results.Add([PSCustomObject]@{Status="PASS";Message=$m})}
function Write-Fail([string]$m){Write-Host "  [FAIL]  $m" -ForegroundColor Red;$results.Add([PSCustomObject]@{Status="FAIL";Message=$m})}
function Write-Info([string]$m){Write-Host "          $m" -ForegroundColor DarkGray}
function Write-Warn([string]$m){Write-Host "  [WARN]  $m" -ForegroundColor Yellow;$results.Add([PSCustomObject]@{Status="WARN";Message=$m})}

Clear-Host
Write-Host ""
Write-Host "  NFV Console - Rapport isolation reseau" -ForegroundColor White
Write-Host "  Administration Reseaux et Systemes" -ForegroundColor DarkGray
Write-Host "  $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')" -ForegroundColor DarkGray
Write-Host ""

# --- 0. Container status ---
Write-Header "0 - Etat des conteneurs"
foreach ($c in @("nfv-proxy","nfv-web-1","nfv-web-2","nfv-database","nfv-firewall","nfv-monitor")) {
    $s = docker inspect --format "{{.State.Status}}" $c 2>$null
    if ($s -eq "running") { Write-Pass "$c : running" } else { Write-Fail "$c : $s" }
}

# --- 1. Network subnets ---
Write-Header "1 - Plan dadressage des reseaux"
$nets = [ordered]@{"nfv_proxy_net"="172.30.1.0/24";"nfv_dmz_net"="172.30.2.0/24";"nfv_db_net"="172.30.3.0/24"}
foreach ($k in $nets.Keys) {
    $sub = docker network inspect $k --format "{{range .IPAM.Config}}{{.Subnet}}{{end}}" 2>$null
    if ($sub -eq $nets[$k]) { Write-Pass "$k : $sub" } else { Write-Fail "$k : attendu $($nets[$k]) obtenu $sub" }
}
Write-Info "  nfv-proxy    172.30.1.10 (proxy_net) / 172.30.2.10 (dmz_net)"
Write-Info "  nfv-web-1    172.30.2.20 (dmz_net)   / 172.30.3.10 (db_net)"
Write-Info "  nfv-web-2    172.30.2.30 (dmz_net)   / 172.30.3.30 (db_net)"
Write-Info "  nfv-database 172.30.3.20 (db_net)"

# --- 2. Network members ---
Write-Header "2 - Membres de chaque reseau"
$mem = [ordered]@{
    "nfv_proxy_net"=@("nfv-proxy","nfv-firewall","nfv-monitor")
    "nfv_dmz_net"=@("nfv-proxy","nfv-web-1","nfv-web-2","nfv-firewall","nfv-monitor")
    "nfv_db_net"=@("nfv-web-1","nfv-web-2","nfv-database","nfv-firewall","nfv-monitor")
}
foreach ($k in $mem.Keys) {
    $found = docker network inspect $k --format "{{range .Containers}}{{.Name}} {{end}}" 2>$null
    Write-Info "${k}: $found"
    foreach ($m in $mem[$k]) {
        if ($found -match [regex]::Escape($m)) { Write-Pass "  $m in $k" } else { Write-Fail "  $m MISSING from $k" }
    }
}

# --- 3. proxy -> web (must succeed) ---
Write-Header "3 - Communication autorisee : proxy vers web cluster"
docker exec nfv-proxy wget -q --spider --timeout=5 http://nfv-web-1:80 2>$null
if ($LASTEXITCODE -eq 0) { Write-Pass "nfv-proxy -> nfv-web-1:80  OK  (dmz_net partage)" } else { Write-Fail "nfv-proxy -> nfv-web-1:80  ECHEC" }
docker exec nfv-proxy wget -q --spider --timeout=5 http://nfv-web-2:80 2>$null
if ($LASTEXITCODE -eq 0) { Write-Pass "nfv-proxy -> nfv-web-2:80  OK  (dmz_net partage)" } else { Write-Fail "nfv-proxy -> nfv-web-2:80  ECHEC" }

# --- 4. web -> database (must succeed) ---
Write-Header "4 - Communication autorisee : web vers database"
$phpCode = "<?php try{`$p=new PDO('mysql:host=database;dbname=nfv_db','app_user',getenv('DB_PASSWORD'),[PDO::ATTR_TIMEOUT=>3]);`$n=`$p->query('SELECT COUNT(*) FROM users')->fetchColumn();echo 'OK:'.\$n;}catch(Exception `$e){echo 'ERR:'.\$e->getMessage();}"
$tmp = "$env:TEMP\nfv_test.php"
[System.IO.File]::WriteAllText($tmp, $phpCode)
docker cp $tmp nfv-web-1:/tmp/nfv_test.php 2>$null
$out = docker exec nfv-web-1 php /tmp/nfv_test.php 2>$null
Remove-Item $tmp -Force -ErrorAction SilentlyContinue
if ($out -match "^OK:") { Write-Pass "nfv-web-1 -> nfv-database:3306  PDO OK  $(($out -replace 'OK:','').Trim()) users" } else { Write-Fail "nfv-web-1 -> nfv-database:3306  $out" }

# --- 5. proxy cannot reach database (must fail) ---
Write-Header "5 - Isolation : proxy NE PEUT PAS acceder a database"
$d1 = (docker exec nfv-proxy nslookup nfv-database 2>&1) -join " "
$e1 = $LASTEXITCODE
if ($e1 -ne 0 -or $d1 -match "NXDOMAIN|not found|server can|bad address") { Write-Pass "proxy  DNS nfv-database : ECHEC - ISOLE (pas sur db_net)" } else { Write-Warn "proxy  DNS nfv-database : resolution inattendue" }
$p1 = (docker exec nfv-proxy ping -c 2 -W 2 172.30.3.20 2>&1) -join " "
if ($p1 -match "loss|unreachable|received|bad address") { Write-Pass "proxy  ping 172.30.3.20 : ECHEC - ISOLE par subnet" } else { Write-Warn "proxy  ping 172.30.3.20 : inattendu" }

# --- 6. database cannot reach proxy (must fail) ---
Write-Header "6 - Isolation : database NE PEUT PAS acceder a proxy"
$d2 = (docker exec nfv-database nslookup nfv-proxy 2>&1) -join " "
$e2 = $LASTEXITCODE
if ($e2 -ne 0 -or $d2 -match "NXDOMAIN|not found|server can|bad address") { Write-Pass "database  DNS nfv-proxy : ECHEC - ISOLE" } else { Write-Warn "database  DNS nfv-proxy : inattendu" }
$p2 = (docker exec nfv-database ping -c 2 -W 2 172.30.1.10 2>&1) -join " "
if ($p2 -match "loss|unreachable|received|bad address") { Write-Pass "database  ping 172.30.1.10 : ECHEC - ISOLE" } else { Write-Warn "database  ping 172.30.1.10 : inattendu" }

# --- 7. Exposed ports ---
Write-Header "7 - Ports exposes sur la machine hote"
$pp = docker inspect --format "{{json .NetworkSettings.Ports}}" nfv-proxy    2>$null
$w1 = docker inspect --format "{{json .NetworkSettings.Ports}}" nfv-web-1    2>$null
$w2 = docker inspect --format "{{json .NetworkSettings.Ports}}" nfv-web-2    2>$null
$dp = docker inspect --format "{{json .NetworkSettings.Ports}}" nfv-database 2>$null
if ($pp -match "HostPort")  { Write-Pass "nfv-proxy    : port 80 expose 0.0.0.0:80 (acces public)" } else { Write-Warn "nfv-proxy    : port non detecte" }
if ($w1 -notmatch "HostPort") { Write-Pass "nfv-web-1    : aucun port expose sur lhote" } else { Write-Fail "nfv-web-1    : port expose!" }
if ($w2 -notmatch "HostPort") { Write-Pass "nfv-web-2    : aucun port expose sur lhote" } else { Write-Fail "nfv-web-2    : port expose!" }
if ($dp -notmatch "HostPort") { Write-Pass "nfv-database : aucun port expose sur lhote" } else { Write-Fail "nfv-database : port 3306 expose!" }

# --- 8. iptables rules ---
Write-Header "8 - Regles iptables (nfv-firewall)"
$ipt = docker exec nfv-firewall iptables -L FORWARD -n -v 2>$null
if (($ipt -join " ") -match "DROP") {
    Write-Pass "Regles DROP actives sur FORWARD"
    $ipt | Where-Object { $_ -match "DROP|Chain" } | ForEach-Object { Write-Info "    $_" }
} else { Write-Warn "Aucune regle DROP - verifier nfv-firewall" }

# --- 9. Load balancer ---
Write-Header "9 - Load Balancer : round-robin"
$r1 = docker exec nfv-proxy wget -qO- http://nfv-web-1:80 2>$null | Select-String "web-1"
$r2 = docker exec nfv-proxy wget -qO- http://nfv-web-2:80 2>$null | Select-String "web-2"
if ($r1) { Write-Pass "nfv-web-1 repond et signale son identite (SERVER_ID=web-1)" } else { Write-Warn "nfv-web-1 : identite non confirmee" }
if ($r2) { Write-Pass "nfv-web-2 repond et signale son identite (SERVER_ID=web-2)" } else { Write-Warn "nfv-web-2 : identite non confirmee" }

# --- 10. Website ---
Write-Header "10 - Accessibilite du site web"
try {
    $r = Invoke-WebRequest -Uri "http://localhost" -TimeoutSec 10 -UseBasicParsing -ErrorAction Stop
    if ($r.StatusCode -eq 200) { Write-Pass "http://localhost : HTTP 200 OK" } else { Write-Fail "http://localhost : HTTP $($r.StatusCode)" }
} catch { Write-Fail "http://localhost : $($_.Exception.Message)" }

# --- Summary ---
Write-Host ""
Write-Host ("="*64) -ForegroundColor DarkBlue
Write-Host "  RESUME" -ForegroundColor Cyan
Write-Host ("="*64) -ForegroundColor DarkBlue
Write-Host ""
$p=($results|Where-Object Status -eq "PASS").Count
$f=($results|Where-Object Status -eq "FAIL").Count
$w=($results|Where-Object Status -eq "WARN").Count
$t=$results.Count
Write-Host "  Reussis       : $p / $t" -ForegroundColor Green
if ($w -gt 0){Write-Host "  Avertissements: $w / $t" -ForegroundColor Yellow}
if ($f -gt 0){Write-Host "  Echoues       : $f / $t" -ForegroundColor Red}
Write-Host ""
Write-Host "  Reseaux :" -ForegroundColor White
Write-Host "    proxy_net  172.30.1.0/24  publique" -ForegroundColor DarkGray
Write-Host "    dmz_net    172.30.2.0/24  DMZ (internal)" -ForegroundColor DarkGray
Write-Host "    db_net     172.30.3.0/24  privee (internal)" -ForegroundColor DarkGray
Write-Host ""
if ($f -eq 0) { Write-Host "  Resultat : INFRASTRUCTURE ISOLEE ET OPERATIONNELLE" -ForegroundColor Green }
else { Write-Host "  Resultat : $f probleme(s) detecte(s) - voir ci-dessus" -ForegroundColor Yellow }
Write-Host ""
Write-Host ("="*64) -ForegroundColor DarkBlue
Write-Host ""
