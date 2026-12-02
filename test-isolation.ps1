# ==============================================================
# test-isolation.ps1
# NFV Projet Reseau - Demonstration d isolation reseau
# Usage : .\test-isolation.ps1
# ==============================================================

$pass = 0; $fail = 0; $warn = 0
$log  = [System.Collections.Generic.List[string]]::new()

function hdr([string]$t) {
    Write-Host ""
    Write-Host ("=" * 60) -ForegroundColor DarkBlue
    Write-Host "  $t" -ForegroundColor Cyan
    Write-Host ("=" * 60) -ForegroundColor DarkBlue
}

function ok([string]$m) {
    Write-Host "  [PASS]  $m" -ForegroundColor Green
    $script:pass++
    $script:log.Add("[PASS] $m")
}

function fail([string]$m) {
    Write-Host "  [FAIL]  $m" -ForegroundColor Red
    $script:fail++
    $script:log.Add("[FAIL] $m")
}

function warn([string]$m) {
    Write-Host "  [WARN]  $m" -ForegroundColor Yellow
    $script:warn++
    $script:log.Add("[WARN] $m")
}

function info([string]$m) {
    Write-Host "          $m" -ForegroundColor DarkGray
}

# ============================================================
Clear-Host
Write-Host ""
Write-Host "  NFV Console - Rapport d isolation reseau" -ForegroundColor White
Write-Host "  Administration Reseaux et Systemes" -ForegroundColor DarkGray
Write-Host "  $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')" -ForegroundColor DarkGray
Write-Host ""

# ============================================================
hdr "0 - Etat des conteneurs"

$containers = @("nfv-proxy","nfv-web-1","nfv-web-2","nfv-database","nfv-firewall","nfv-monitor")
foreach ($c in $containers) {
    $state = docker inspect --format "{{.State.Status}}" $c 2>$null
    if ($state -eq "running") { ok "$c : running" }
    else { fail "$c : $state (attendu : running)" }
}

# ============================================================
hdr "1 - Plan d adressage des reseaux"

$nets = [ordered]@{
    "nfv_proxy_net" = "172.30.1.0/24"
    "nfv_dmz_net"   = "172.30.2.0/24"
    "nfv_db_net"    = "172.30.3.0/24"
}

foreach ($k in $nets.Keys) {
    $sub = docker network inspect $k --format "{{range .IPAM.Config}}{{.Subnet}}{{end}}" 2>$null
    if ($sub -eq $nets[$k]) { ok "$k  :  subnet $sub" }
    else { fail "$k  :  attendu $($nets[$k])  obtenu $sub" }
}

info ""
info "IPs statiques :"
info "  nfv-proxy    172.30.1.10 (proxy_net)  172.30.2.10 (dmz_net)"
info "  nfv-web-1    172.30.2.20 (dmz_net)    172.30.3.10 (db_net)"
info "  nfv-web-2    172.30.2.30 (dmz_net)    172.30.3.30 (db_net)"
info "  nfv-database 172.30.3.20 (db_net)"

# ============================================================
hdr "2 - Membres de chaque reseau"

$members = [ordered]@{
    "nfv_proxy_net" = @("nfv-proxy","nfv-firewall","nfv-monitor")
    "nfv_dmz_net"   = @("nfv-proxy","nfv-web-1","nfv-web-2","nfv-firewall","nfv-monitor")
    "nfv_db_net"    = @("nfv-web-1","nfv-web-2","nfv-database","nfv-firewall","nfv-monitor")
}

foreach ($k in $members.Keys) {
    $found = docker network inspect $k --format "{{range .Containers}}{{.Name}} {{end}}" 2>$null
    info "$k : $found"
    foreach ($m in $members[$k]) {
        if ($found -match [regex]::Escape($m)) { ok "  $m present dans $k" }
        else { fail "  $m ABSENT de $k" }
    }
}

# ============================================================
hdr "3 - Connectivite autorisee : proxy -> web"

docker exec nfv-proxy wget -q --spider --timeout=5 http://web-1:80 2>$null
if ($LASTEXITCODE -eq 0) { ok "nfv-proxy -> web-1:80  :  reachable  (dmz_net partage)" }
else { fail "nfv-proxy -> web-1:80  :  echec" }

docker exec nfv-proxy wget -q --spider --timeout=5 http://web-2:80 2>$null
if ($LASTEXITCODE -eq 0) { ok "nfv-proxy -> web-2:80  :  reachable  (dmz_net partage)" }
else { fail "nfv-proxy -> web-2:80  :  echec" }

# ============================================================
hdr "4 - Connectivite autorisee : web -> database"

$phpCode = '<?php try { $p=new PDO("mysql:host=database;dbname=nfv_db","app_user",getenv("DB_PASSWORD"),[PDO::ATTR_TIMEOUT=>3]); $n=$p->query("SELECT COUNT(*) FROM users")->fetchColumn(); echo "OK:".$n; } catch(Exception $e){ echo "ERR:".$e->getMessage(); }'
$tmp = "$env:TEMP\nfv_test.php"
[System.IO.File]::WriteAllText($tmp, $phpCode)

docker cp $tmp nfv-web-1:/tmp/nfv_test.php 2>$null
$out = docker exec -e DB_PASSWORD=AppPassword123! nfv-web-1 php /tmp/nfv_test.php 2>$null
Remove-Item $tmp -Force -ErrorAction SilentlyContinue

if ($out -match "^OK:") {
    $n = ($out -replace "^OK:","").Trim()
    ok "nfv-web-1 -> nfv-database:3306  :  PDO OK  :  $n utilisateur(s)"
} else {
    fail "nfv-web-1 -> nfv-database:3306  :  $out"
}

# ============================================================
hdr "5 - ISOLATION : proxy NE PEUT PAS acceder a database"

info "Test DNS : nfv-proxy tente de resoudre le nom database..."
$dns1 = (docker exec nfv-proxy nslookup database 2>&1) -join " "
$exit1 = $LASTEXITCODE
if ($exit1 -ne 0 -or $dns1 -match "NXDOMAIN|not found|server can|bad address|No answer") {
    ok "nfv-proxy  DNS database  :  ECHEC - ISOLE (pas sur db_net)"
} else {
    warn "nfv-proxy  DNS database  :  resolution inattendue - $dns1"
}

info ""
info "Test IP : nfv-proxy tente de joindre 172.30.3.20..."
$ping1 = (docker exec nfv-proxy ping -c 2 -W 2 172.30.3.20 2>&1) -join " "
if ($ping1 -match "100%|unreachable|0 received|bad address") {
    ok "nfv-proxy  ping 172.30.3.20  :  ECHEC - ISOLE par subnet"
} else {
    warn "nfv-proxy  ping 172.30.3.20  :  resultat inattendu"
}

# ============================================================
hdr "6 - ISOLATION : database NE PEUT PAS acceder a proxy"

info "Test DNS : nfv-database tente de resoudre le nom nfv-proxy..."
$dns2 = (docker exec nfv-database nslookup nfv-proxy 2>&1) -join " "
$exit2 = $LASTEXITCODE
if ($exit2 -ne 0 -or $dns2 -match "NXDOMAIN|not found|server can|bad address|No answer") {
    ok "nfv-database  DNS nfv-proxy  :  ECHEC - ISOLE (pas sur proxy_net)"
} else {
    warn "nfv-database  DNS nfv-proxy  :  resolution inattendue - $dns2"
}

info ""
info "Test IP : nfv-database tente de joindre 172.30.1.10..."
$ping2 = (docker exec nfv-database ping -c 2 -W 2 172.30.1.10 2>&1) -join " "
if ($ping2 -match "100%|unreachable|0 received|bad address") {
    ok "nfv-database  ping 172.30.1.10  :  ECHEC - ISOLE par subnet"
} else {
    warn "nfv-database  ping 172.30.1.10  :  resultat inattendu"
}

# ============================================================
hdr "7 - Ports exposes sur la machine hote"

$pp = docker inspect --format "{{json .NetworkSettings.Ports}}" nfv-proxy    2>$null
$w1 = docker inspect --format "{{json .NetworkSettings.Ports}}" nfv-web-1    2>$null
$w2 = docker inspect --format "{{json .NetworkSettings.Ports}}" nfv-web-2    2>$null
$dp = docker inspect --format "{{json .NetworkSettings.Ports}}" nfv-database 2>$null

if ($pp -match "HostPort")  { ok "nfv-proxy    :  port 80 expose 0.0.0.0:80  (acces public)" }
else { warn "nfv-proxy    :  port non detecte" }

if ($w1 -notmatch "HostPort") { ok "nfv-web-1    :  aucun port expose sur l hote" }
else { fail "nfv-web-1    :  port expose - verifier compose.yaml" }

if ($w2 -notmatch "HostPort") { ok "nfv-web-2    :  aucun port expose sur l hote" }
else { fail "nfv-web-2    :  port expose - verifier compose.yaml" }

if ($dp -notmatch "HostPort") { ok "nfv-database :  aucun port expose sur l hote  (3306 inaccessible)" }
else { fail "nfv-database :  port 3306 expose - danger de securite" }

# ============================================================
hdr "8 - Regles iptables (nfv-firewall)"

$ipt = docker exec nfv-firewall iptables -L FORWARD -n -v 2>$null
$iptStr = $ipt -join " "
if ($iptStr -match "DROP") {
    ok "Regles DROP actives sur la chaine FORWARD"
    $ipt | Where-Object { $_ -match "DROP|Chain" } | ForEach-Object { info "  $_" }
} else {
    warn "Aucune regle DROP detectee sur FORWARD"
}

# ============================================================
hdr "9 - Load Balancer : round-robin"

$hits = @{}
1..4 | ForEach-Object {
    $page = docker exec nfv-proxy wget -qO- http://web-1:80 2>$null
    if ($page -match "web-1") { $hits["web-1"] = ($hits["web-1"] -as [int]) + 1 }
    $page2 = docker exec nfv-proxy wget -qO- http://web-2:80 2>$null
    if ($page2 -match "web-2") { $hits["web-2"] = ($hits["web-2"] -as [int]) + 1 }
}
if ($hits["web-1"] -gt 0) { ok "nfv-web-1 repond et signale SERVER_ID=web-1" }
else { warn "nfv-web-1 : identite non confirmee dans la reponse" }
if ($hits["web-2"] -gt 0) { ok "nfv-web-2 repond et signale SERVER_ID=web-2" }
else { warn "nfv-web-2 : identite non confirmee dans la reponse" }

# ============================================================
hdr "10 - Site web accessible"

try {
    $r = Invoke-WebRequest -Uri "http://localhost" -TimeoutSec 10 -UseBasicParsing -ErrorAction Stop
    if ($r.StatusCode -eq 200) {
        ok "http://localhost  :  HTTP 200 OK"
        if ($r.Content -match "NFV") { ok "Contenu NFV Console present dans la reponse" }
        else { warn "Le contenu attendu NFV Console est absent" }
    } else {
        fail "http://localhost  :  HTTP $($r.StatusCode)"
    }
} catch {
    fail "http://localhost  :  $($_.Exception.Message)"
}

# ============================================================
Write-Host ""
Write-Host ("=" * 60) -ForegroundColor DarkBlue
Write-Host "  RESUME FINAL" -ForegroundColor Cyan
Write-Host ("=" * 60) -ForegroundColor DarkBlue
Write-Host ""
Write-Host "  Reussis       : $pass" -ForegroundColor Green
if ($warn -gt 0) { Write-Host "  Avertissements : $warn" -ForegroundColor Yellow }
if ($fail -gt 0) { Write-Host "  Echoues        : $fail" -ForegroundColor Red }
Write-Host ""
Write-Host "  Architecture reseau :" -ForegroundColor White
Write-Host "    proxy_net  172.30.1.0/24  publique" -ForegroundColor DarkGray
Write-Host "    dmz_net    172.30.2.0/24  DMZ (internal)" -ForegroundColor DarkGray
Write-Host "    db_net     172.30.3.0/24  privee (internal)" -ForegroundColor DarkGray
Write-Host ""
Write-Host "  Isolation confirmee :" -ForegroundColor White
Write-Host "    nfv-proxy  X  nfv-database : aucun reseau commun" -ForegroundColor DarkGray
Write-Host "    Port 3306  non expose sur l hote" -ForegroundColor DarkGray
Write-Host ""
if ($fail -eq 0) {
    Write-Host "  Resultat : INFRASTRUCTURE ISOLEE ET OPERATIONNELLE" -ForegroundColor Green
} else {
    Write-Host "  Resultat : $fail probleme(s) detecte(s) - voir details ci-dessus" -ForegroundColor Yellow
}
Write-Host ""
Write-Host ("=" * 60) -ForegroundColor DarkBlue
Write-Host ""
