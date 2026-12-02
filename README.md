# NFV Console — Virtualisation des Fonctions Reseau avec Docker

**Module : Administration Reseaux et Systemes**  
Projet complet de virtualisation NFV base sur Docker et Docker Compose.

---

## Architecture

```
[Internet / Client]
        |
   :80 (HTTP)
        |
+------------------+
|   nfv-proxy      |   Nginx — Reverse Proxy + Load Balancer
|   172.30.1.10    |   proxy_net: 172.30.1.0/24  (zone publique)
+--------+---------+
         |  dmz_net: 172.30.2.0/24  [internal]
    round-robin
    /         \
+----------+ +----------+
| nfv-web-1| | nfv-web-2|   PHP 8.3 + Apache — cluster web
| .2.20    | | .2.30    |
+----+-----+ +-----+----+
     \             /
      \           /
   db_net: 172.30.3.0/24  [internal]
            |
   +------------------+
   |  nfv-database    |   MariaDB 11
   |  172.30.3.20     |   zone privee — jamais exposee
   +------------------+

nfv-firewall  172.30.1.254 / .2.254 / .3.254   iptables DROP inter-zones
nfv-monitor   172.30.1.253 / .2.253 / .3.253   tcpdump trafic reseau
```

---

## Isolation reseau

| Source       | Destination   | Acces   | Raison                      |
|--------------|---------------|---------|-----------------------------|
| nfv-proxy    | nfv-web-1/2   | Oui     | dmz_net partage             |
| nfv-web-1/2  | nfv-database  | Oui     | db_net partage              |
| nfv-proxy    | nfv-database  | Non     | aucun reseau commun         |
| nfv-database | nfv-proxy     | Non     | aucun reseau commun         |
| Hote         | nfv-database  | Non     | port 3306 non expose        |
| Hote         | nfv-web-*     | Non     | ports non exposes           |

---

## Demarrage rapide

```powershell
docker compose up -d --build
```

Ouvrir : **http://localhost**

---

## Commandes de demonstration

```powershell
# 1. Etat de tous les conteneurs
docker compose ps

# 2. Lister les reseaux et leurs subnets
docker network ls
docker network inspect nfv_proxy_net
docker network inspect nfv_dmz_net
docker network inspect nfv_db_net

# 3. Prouver L ISOLATION - doit echouer (proxy pas sur db_net)
docker exec nfv-proxy nslookup nfv-database
docker exec nfv-proxy ping -c 2 172.30.3.20

# 4. Prouver CONNECTIVITE - doit reussir (web sur db_net)
docker exec nfv-web-1 nslookup database

# 5. Regles iptables du firewall
docker exec nfv-firewall iptables -L FORWARD -n -v

# 6. Trafic capture par le monitor
docker logs nfv-monitor

# 7. Logs du reverse proxy
docker logs nfv-proxy

# 8. Lancer le rapport automatique disolation
.\test-isolation.ps1

# 9. Arreter
docker compose down
```

---

## Structure du projet

```
NFV Projet Reseau/
|-- compose.yaml          Orchestration : 6 services, 3 reseaux, 2 volumes
|-- .env                  Mots de passe (non versionne)
|-- .gitignore
|-- README.md
|-- test-isolation.ps1    Rapport automatique disolation
|-- proxy/
|   `-- nginx.conf        Reverse proxy + load balancer round-robin
|-- web/
|   |-- Dockerfile        Image nfv-web-1 (PHP 8.3 + Apache)
|   `-- index.php         Dashboard NFV avec tests disolation en direct
|-- web2/
|   |-- Dockerfile        Image nfv-web-2 (meme application)
|   `-- index.php         Meme code, SERVER_ID=web-2
`-- database/
    `-- init.sql          Schema + donnees initiales (5 utilisateurs)
```

---

## Concepts demontres

| Concept           | Implementation                                        |
|-------------------|-------------------------------------------------------|
| NFV               | 6 fonctions reseau virtualisees dans des conteneurs   |
| Reverse Proxy     | Nginx recoit les requetes et les redistribue          |
| Load Balancer     | Nginx round-robin entre nfv-web-1 et nfv-web-2       |
| DMZ               | Zone semi-privee entre proxy et serveurs web          |
| Isolation reseau  | 3 reseaux bridge avec subnets fixes /24               |
| Pare-feu          | Conteneur Alpine avec regles iptables DROP            |
| Moniteur reseau   | Conteneur Alpine avec tcpdump                        |
| Volume            | Persistance MariaDB entre les redemarrages            |
| Healthcheck       | MariaDB verifie avant le demarrage des services web   |

---

*Projet realise dans le cadre du module Administration Reseaux et Systemes.*
