# Dashboard Domotique

Interface tablette Vue 3 + backend Symfony pour consulter et piloter la maison connectée.

## Architecture

En développement :

```text
Vue / Vite :5173
      |
      | /api (proxy Vite)
      v
Symfony :8000
```

En production, le projet est prévu pour tourner sur une machine ARM64 du réseau domestique (Raspberry Pi ou mini-PC) :

```text
Tablette / PWA
      |
      v
Nginx :8080
   |       |
   |       +-- Vue compilé
   |
   +---------- /api -> PHP-FPM / Symfony
                         |
              +----------+----------+
              |                     |
          Hue / TaHoma        APIs Internet
            locales          Spotify / Netatmo
```

Hue et TaHoma restent accessibles localement. Spotify, Netatmo et la météo utilisent l'accès Internet sortant du serveur.

## Développement

Front :

```bash
npm install
npm run dev
```

API :

```bash
cd api
composer install
symfony serve
```

Vite proxifie `/api` vers `http://127.0.0.1:8000`.

Vérifications front :

```bash
npm run typecheck
npm run build
```

## Configuration

Copier les variables nécessaires depuis `api/.env.example` vers `api/.env.local`.

Les secrets applicatifs (client ID / client secret, URLs de callback) restent dans `.env.local`. Les credentials obtenus dynamiquement (refresh tokens Spotify/Netatmo, application key Hue, token TaHoma) sont stockés par Symfony dans `api/var/integrations`.

## Déploiement Raspberry / mini-PC

Docker construit deux images multi-stage compatibles ARM64 :

- `web` : Nginx + build statique Vue ;
- `php` : PHP-FPM 8.4 + Symfony.

Sur le Raspberry :

```bash
git clone <repository>
cd dashboardDomotique
cp api/.env.example api/.env.local
# compléter api/.env.local
docker compose up -d --build
```

Le dashboard est alors disponible sur le port `8080` du Raspberry. Pour changer le port :

```bash
DASHBOARD_PORT=80 docker compose up -d
```

Le volume Docker `integrations` conserve les credentials obtenus par les intégrations entre les rebuilds.

## Intégrations

### Philips Hue

Le backend utilise l'API Hue v2 locale. `HUE_BRIDGE_URL` doit pointer vers le bridge du réseau domestique. L'application key obtenue lors du pairing est persistée par le backend.

### Somfy TaHoma

`TAHOMA_BASE_URL` désigne l'API locale TaHoma. Le mapping des équipements et commandes sera complété à partir du payload réel de l'installation.

### Spotify

Configurer `SPOTIFY_CLIENT_ID`, `SPOTIFY_CLIENT_SECRET` et `SPOTIFY_REDIRECT_URI`. Le backend gère OAuth et persiste le refresh token.

### Netatmo

Configurer `NETATMO_CLIENT_ID`, `NETATMO_CLIENT_SECRET` et `NETATMO_REDIRECT_URI`. Le backend gère OAuth et persiste le refresh token.

## API principale

- `GET /api/dashboard`
- `GET /api/rooms`
- `GET /api/lights`
- `PUT /api/lights/{id}`
- `GET /api/shutters`
- `GET /api/integrations`

Le front consomme toujours des URLs relatives `/api/...`, ce qui permet d'utiliser la même origine sur la tablette et évite une configuration CORS spécifique en production.

## Quality checks and backups

GitHub Actions builds and checks the production Docker stack without personal credentials. To run HTTP smoke tests against a running stack (requires curl and jq):

```bash
bash scripts/smoke-test.sh
```

Back up integration credentials from the running PHP container:

```bash
bash scripts/backup-integrations.sh
```

Archives are private (mode 600) and stored outside the repository by default. They contain sensitive tokens, are not encrypted, and do not include api/.env.local, which must be backed up separately in secure storage. Do not commit or share either file. For a consistent backup, avoid configuring integrations during the operation. Restore only a trusted archive, with the application stopped and after backing up the current volume; the automated restore procedure is not yet provided.


## Tablette murale Android

- Installer Fully Kiosk Browser depuis une source officielle.
- Configurer l'URL de démarrage avec l'adresse LAN stable du serveur, par exemple `http://192.168.1.50:8080/` (adresse illustrative).
- Configurer une réservation DHCP sur le routeur, et vérifier l'accès depuis la tablette.
- Activer le plein écran, le démarrage au boot et le maintien de l'écran selon les autorisations Android disponibles.
- Dans Réglages du dashboard, activer le mode kiosque, le retour accueil et éventuellement l'horloge nocturne.
- Le Wake Lock web nécessite un contexte sécurisé; en HTTP LAN, utiliser les réglages natifs de Fully.
- L'horloge nocturne ne coupe pas le rétroéclairage LCD. Pour éteindre physiquement l'écran, utiliser les horaires de veille de Fully si disponibles sur l'appareil et la licence.
- Configurer la reprise après erreur de chargement dans Fully, si disponible. Le moniteur Vue ne peut pas récupérer une page qui n'a jamais chargé.
- Garder l'administration distante désactivée si inutile. Ne pas exposer le dashboard sur Internet.
- Vérifier les réglages de protection de batterie disponibles sur la tablette avant un branchement permanent.
- Tester le redémarrage de la tablette, la coupure Wi-Fi, le redémarrage du serveur et le retour de veille.


## Sauvegarde complète et migration

Prérequis sur l'hôte : Bash, Python 3, Git, Docker Compose. Les scripts sont à exécuter depuis un compte autorisé à gérer Docker. Sous Windows, utiliser un environnement Linux/WSL avec accès Docker.

```bash
bash scripts/backup-full.sh "$HOME/dashboard-backups"
```

La sauvegarde arrête brièvement les services pour éviter les écritures concurrentes, puis redémarre ceux qui étaient actifs. Éviter les horaires d'automatismes importants. Elle contient le volume integrations, api/.env.local, le fichier .env Compose s'il existe et la révision Git. Les préférences propres au navigateur ne sont pas incluses. Les archives contiennent des secrets en clair : stockage privé, idéalement disque ou NAS chiffré. La rotation conserve une union des 7 derniers jours sauvegardés, 4 semaines et 3 mois distincts.

Exemple de cron quotidien à 03:15 (adapter les chemins absolus, vérifier PATH et accès Docker) :

```cron
15 3 * * * /bin/bash /chemin/dashboardDomotique/scripts/backup-full.sh /chemin/prive/backups >> /chemin/prive/backup.log 2>&1
```

Pour un NAS, vérifier que le montage est réellement disponible avant de lancer le script. Ne pas utiliser un répertoire partagé publiquement.

Restauration : utiliser uniquement une archive de confiance, vérifier la révision Git, initialiser la configuration et construire les images sur le serveur cible, puis :

```bash
bash scripts/restore-full.sh /chemin/dashboard-YYYYMMDD-HHMMSS.tar.gz
```

Le script valide les entrées de l'archive, demande confirmation, crée une sauvegarde de sécurité, arrête les services et remplace les données. Il laisse les services arrêtés pour vérifier les adresses LAN, les callbacks OAuth et la configuration avant `docker compose up -d --build`. En cas d'échec, ne pas redémarrer avant d'avoir inspecté ou restauré la sauvegarde de sécurité. Ne jamais utiliser `docker compose down -v` sur l'installation réelle.
