# Conception de Rita — tableau de bord personnel local

Date : 2026-12-29
Statut : **approuvé par l'utilisateur le 2026-12-29**. Déclenche l'écriture du plan d'implémentation puis l'initialisation Git/GitHub autorisée (voir §9).

## 1. Intention et objectifs

Rita est un tableau de bord personnel web **local** (utilisateur unique, machine de l'auteur, sans authentification) qui rassemble en une seule page ce qui demande son attention au quotidien :

- **Gmail** : messages non lus (lecture seule, lien pour ouvrir dans Gmail).
- **Agenda Google** : événements du jour sur l'agenda principal + **jours fériés français**.
- **GitHub — Issues & PR** : issues et pull requests ouvertes qui concernent l'utilisateur (assigné, mentionné, auteur, reviewer demandé) sur ses dépôts et ceux des organisations dont il est membre.
- **GitHub Actions — CI** : état de la dernière exécution CI sur la branche par défaut de chaque dépôt suivi, avec mise en avant des échecs.
- **Météo** : météo actuelle + prévisions court terme d'une ville choisie + **qualité de l'air (AQI)**.
- **Jellyfin** : statistiques du serveur (compteurs médiathèque, version, lectures en cours, derniers ajouts).
- **Libraries.io** : versions des dépendances/packages suivis et alertes de nouvelle version.
- **Jeux gratuits & promos** : jeux PC gratuits (GamerPower) et meilleures promotions Steam (CheapShark).

Caractéristiques structurantes :

- Toutes les données API externes sont **mises en cache dans MariaDB** (base `rita_bdd` dédiée sur le MariaDB de la stack `lampy` existante) afin de limiter les appels API.
- Les synchronisations sont **automatiques et planifiées** (intervalles réglables par widget) avec un service `messenger` dédié.
- Le front se met à jour en temps réel via **Mercure** (temps réel push), sans polling navigateur rapide ni rechargement de page.
- **Toute la configuration métier et les secrets se gèrent depuis l'interface web** (page Réglages), pas dans des fichiers édités à la main.
- **Mode sombre par défaut**, bascule sombre/clair sauvegardée en base de données.
- Interface et documentation **en français**.
- **Gitflow par convention** (`main`, `develop`, `feature/*`, `release/*`, `hotfix/*`) sans dépendre du binaire `git-flow` (absent de l'hôte), releases gérées par **`release-it`**.
- Scripts d'automatisation via **Task** (`go-task`), utilisant le sous-module **`koromerzhin/taskfiles`** inclus comme sous-module Git dans `taskfiles/`.
- Dépôt GitHub cible : **`koromerzhin/rita` en public**, créé **après validation explicite** du cahier des charges / de cette conception. URL de l'application : **`https://rita.traefik.me`**.

### Non-objectifs / anti-objectifs

- Pas d'écran de login ni de gestion multi-utilisateur sur Rita (usage strictement local derrière `rita.traefik.me`).
- Pas d'écriture sur les services tiers : pas d'envoi/marquage lu Gmail, pas d'écriture Agenda, pas de merge/commentaire/fermeture GitHub.
- Pas de modification des dépôts `koromerzhin/lampy` ni `koromerzhin/taskfiles` (le sous-module `taskfiles/` n'est jamais modifié).
- Pas d'historisation long terme des messages ou événements (le cache stocke l'état courant du widget, remplacé à chaque synchronisation réussie).
- Pas de notifications push natives du système d'exploitation (non demandées).
- Pas d'appel direct des API externes depuis le navigateur (CORS, exposition des clés, rate limiting) : tout passe par le backend Symfony.

## 2. Approches envisagées

Trois approches de déploiement ont été discutées avec l'utilisateur :

1. **Approche A — Stack Docker Swarm `rita` séparée adossée à lampy (choisie par l'utilisateur)**
   - Stack Swarm `rita` (`docker stack deploy`) sur le même moteur Swarm que lampy, réseaux overlay externes `proxylampy` et `serverlampy`.
   - MariaDB de lampy utilisé comme serveur SQL mutualisé, utilisateur `rita` et base `rita_bdd` dédiés créés explicitement (même convention que `labstag` / `labstag_bdd` : identifiant SQL `rita`, base `rita_bdd`) à l'initialisation.
   - Traefik de lampy route `https://rita.traefik.me` vers l'app et le hub Mercure de Rita.
   - Aucun fichier du dépôt `lampy` n'est modifié ; cycle de vie de Rita indépendant (`docker stack rm rita` ne touche pas à lampy).
2. **Approche B — Intégrer Rita directement dans la stack compose de lampy** : écartée car elle couple le cycle de vie de Rita à la configuration infra de lampy et oblige à modifier le dépôt `lampy`.
3. **Approche C — `docker compose up` classique hors Swarm** : écartée car les réseaux overlay `serverlampy` (et `proxylampy` en mode swarm) ne sont pas attachables par des conteneurs `docker run`/`docker compose` hors Swarm (`network serverlampy not manually attachable`), et l'accès à MariaDB de lampy passe par `serverlampy`.

Pour le temps réel, **hub Mercure dédié à Rita** retenu plutôt que le hub `lampy_mercure` existant : des tests réels contre `lampy_mercure` (`dunglas/mercure:v1.1.7`) ont montré une souscription anonyme refusée (`401`), une redirection HTTP 308 vers `https://localhost` et un rejet systématique des JWT (`401 invalid_token`, hub configuré en OAuth2 strict avec `MERCURE_TRUSTED_ISSUERS` et sans directive `anonymous`). Modifier `lampy_mercure` aurait exigé de toucher à la config de lampy et de risquer de casser d'autres projets. Un petit conteneur `dunglas/mercure:v0.20` dans la stack `rita` est isolé, testé et sous contrôle de Rita.

## 3. Contraintes techniques vérifiées sur la machine

Constats issus de l'inspection réelle de l'environnement :

- **Docker Swarm actif**, services lampy en cours : `lampy_mariadb` (`mariadb:13.1.2`), `lampy_redis`, `lampy_traefik` (ports 80/443), `lampy_phpmyadmin`, etc.
- **`lampy_mariadb`** est sur le réseau `serverlampy` avec l'alias réseau `mariadb`. Son mot de passe root est dans la variable d'env `MYSQL_ROOT_PASSWORD` de son conteneur. La base `rita_bdd` et l'utilisateur `rita` **n'existent pas encore** et `/docker-entrypoint-initdb.d` de lampy ne se relance pas sur un volume déjà initialisé → Rita crée sa base explicitement par script (tâche `task rita:db-init`).
- **`lampy_traefik`** :
  - providers `docker` et `swarm` avec `exposedByDefault: false` et `network: proxylampy`. Pour être joignable par Traefik, un service backend doit avoir `traefik.enable=true`, des labels sous **`deploy.labels`** (format Swarm, pas `labels:` racine de compose) et être rattaché à **`proxylampy`**. Traefik joint le conteneur via le réseau `proxylampy` (port 80).
  - entrypoint `web` (`:80`) redirige tout en HTTPS vers `websecure` (`:443`, `tls=true` sur les routers, certificat par défaut chargé dans `traefik/middlewares.yml`, `tls.domains[0].main` utilisé par les services existants comme IMM).
- **Images PHP (modèle `labstag/core`)** :
  - `koromerzhin/php-apache:8.5.12-symfony` (service web `www`) : PHP 8.5 avec `pdo_mysql`, `sodium`, `intl`, `curl`, `mbstring`, `xml`, `zip`, `gd`, `rewrite`, `headers` déjà activés, **`composer` 2.11.2 (`/usr/local/bin/composer`)** et `apache2-foreground`. Le vhost par défaut pointe sur `DocumentRoot /var/www/html` → Rita monte `conf/apache2/000-default.conf` vers `/etc/apache2/sites-available/000-default.conf` pour définir `DocumentRoot /var/www/public` avec `<Directory /var/www/public> AllowOverride All Require all granted </Directory>` + `FallbackResource /index.php` (et `DirectoryIndex index.php`).
  - `koromerzhin/php-apache:8.5.12-symfony-messenger` (service `messenger`) : mêmes extensions PHP + `/usr/bin/supervisord`, `/usr/bin/supervisorctl`, `/usr/bin/symfony`. Le `supervisord.conf` par défaut de l'image écrit dans `/var/log/supervisor` et `/var/run` → Rita monte son propre `conf/supervisor/supervisord.conf` (chemins `/tmp`, sans section root `unix_http_server`) et `conf/supervisor/conf.d/messenger.conf` (sans directive `user=`, `stdout_logfile=/dev/fd/1`).
  - Modèle `labstag/core` : code Symfony dans **`apps/`** monté en bind-mount `${PWD}/apps:/var/www/:rw` sur `www` et `messenger` (pas de `Dockerfile` multi-stage requis pour l'exécution locale lampy), `user: "${UID:-1000}:${GID:-1000}"` (vérifié au premier déploiement : `apps/var` créé en `chmod -R 777` via tâche `rita:fix-permissions` ; si Apache non-root bute sur `/run/apache2` ou `/var/log/apache2`, ajuster `APACHE_RUN_DIR`/`APACHE_LOG_DIR` vers `/tmp` ou exécuter le parent Apache en root comme le fait l'image par défaut).
- **Hôte** : `task` v3.53.1, Node 26 / npm, `gh` authentifié (`koromerzhin`). **PHP, composer et `git-flow` absents de l'hôte** : toutes les commandes PHP/composer/PHPUnit passent dans un conteneur Docker (image applicative construite ou `docker run` sur l'image).
- **API externes testées en direct** :
  - Open-Meteo forecast, air-quality et geocoding : sans clé, HTTP 200.
  - Nager.Date `https://date.nager.at/api/v3/PublicHolidays/{annee}/FR` : sans clé.
  - GamerPower `https://www.gamerpower.com/api/giveaways?platform=pc&type=game` : sans clé, HTTP 200.
  - CheapShark `https://www.cheapshark.com/api/1.0/deals?storeID=1` : rejette les User-Agent manquants ou génériques type `curl/x.y` (réponse d'erreur JSON « Missing or generic User-Agent header »). Avec `User-Agent: Rita/1.0 (https://github.com/koromerzhin/rita)` → HTTP 200 (un UA navigateur complet fonctionne aussi). Imposer systématiquement l'UA `Rita/1.0 (https://github.com/koromerzhin/rita)`.
  - Libraries.io `https://libraries.io/api/...` : en ligne, `401 application/json` sans clé. Endpoint détail `GET /api/{platform}/{name}?api_key=...` (`platform` ∈ `npm`, `packagist`, `pypi`, `cargo`, `go`, etc. telle que retournée par la recherche ; le nom peut contenir `/` comme `laravel/framework`) et recherche `GET /api/search?q=...&api_key=...`. Champs utiles du `ProjectSerializer` : `name`, `platform`, `description`, `latest_release_number`, `latest_release_published_at`, `latest_stable_release_number`, `latest_stable_release_published_at`, `package_manager_url`, `repository_url`, `stars`, `status`. En-têtes de quota `X-RateLimit-Limit` / `X-RateLimit-Remaining` / `X-RateLimit-Reset` à surveiller.

## 4. Architecture de déploiement (Docker Swarm + lampy)

### Fichiers racine d'infrastructure (inspirés de `labstag/core`)

- `docker-compose-lampy.yml` : **seul** fichier stack Swarm (`docker stack deploy -c docker-compose-lampy.yml rita`), chemin stocké dans `.env` sous `DOCKERCOMPOSEFILE=docker-compose-lampy.yml`. Pas de `docker-compose.yml` séparé ni de `Dockerfile` obligatoire en local : on reprend le modèle `labstag/core` (images PHP prêtes à l'emploi + bind-mount du code).
- `conf/apache2/000-default.conf` : vhost `ServerName rita.traefik.me`, `DocumentRoot /var/www/public`, `<Directory /var/www/public> AllowOverride All Require all granted FallbackResource /index.php </Directory>`. Monté en lecture seule sur `/etc/apache2/sites-available/000-default.conf` (on ne lance **pas** la tâche `apache:updateconfig` du sous-module, dont la fin contient des appels parasites à d'autres stacks).
- `conf/php.ini-production` : `date.timezone=Europe/Paris`, `memory_limit=256M`, monté sur `/usr/local/etc/php/conf.d/99-rita.ini`.
- `conf/supervisor/supervisord.conf` et `conf/supervisor/conf.d/messenger.conf` : configuration supervisor non-root montée sur `messenger` (chemins `/tmp`, commande `php /var/www/bin/console messenger:consume scheduler_rita async --time-limit=3600 --memory-limit=256M`).
- `docker/start-messenger.sh` (exécutable `chmod +x` sur l'hôte) : `#!/bin/bash`, `set -e`, boucle d'attente DB `until php /var/www/bin/console doctrine:query:sql "SELECT 1" >/dev/null 2>&1; do echo "⏳ Attente DB..."; sleep 2; done`, puis `exec /usr/bin/supervisord -n -c /etc/supervisor/rita-supervisord.conf`. Monté sur `/usr/local/bin/start-messenger.sh` en `:ro`.
- `database_init/01_rita.sql` : script SQL idempotent avec jeton `__MYSQL_PASSWORD__` (remplacé à la volée par `sed` en mémoire dans le pipe vers `docker exec -i`, jamais écrit avec le vrai mot de passe sur disque).
- `.env` : **non versionné**, généré une seule fois par `task rita:init` (ou `task rita:env`) avec des secrets aléatoires s'il n'existe pas — **jamais régénéré s'il existe** (sinon `APP_SECRET` changerait et les secrets chiffrés en base deviendraient illisibles). Contenu (configuration technique uniquement, jamais de token métier) :
  - `APP_ENV=prod`, `APP_DEBUG=0`, `APP_SECRET` (`openssl rand -hex 32`)
  - `MYSQL_USER=rita`, `MYSQL_PASSWORD` (`openssl rand -hex 16`), `MYSQL_DB=rita_bdd`, `MYSQL_HOST=mariadb`
  - `DATABASE_URL="mysql://rita:${MYSQL_PASSWORD}@mariadb:3306/rita_bdd?serverVersion=mariadb-13.1.2&charset=utf8mb4"` (ou `serverVersion` réel détecté de `mariadb:13.1.2` : `mariadb-13.1.2`, écrit littéralement dans `.env` à l'init)
  - `MESSENGER_TRANSPORT_DSN=doctrine://default`
  - `MERCURE_URL=http://rita-mercure/.well-known/mercure`, `MERCURE_PUBLIC_URL=https://rita.traefik.me/.well-known/mercure`
  - `MERCURE_PUBLISHER_JWT_KEY` (`openssl rand -hex 32`), `MERCURE_SUBSCRIBER_JWT_KEY` (`openssl rand -hex 32`)
  - `SERVERNAME=rita.traefik.me`, `TZ=Europe/Paris`, `UID=1000`, `GID=1000`, `DOCKERCOMPOSEFILE=docker-compose-lampy.yml`, `STACK_NAME=rita`
- `.env.example` : versionné, avec placeholders sans secrets.
- Piège connu : `docker stack deploy` n'interpole pas `.env` tout seul ; la tâche `rita:deploy` fait `set -a; . ./.env; set +a; docker stack deploy --resolve-image never -c "${DOCKERCOMPOSEFILE:-docker-compose-lampy.yml}" rita` (déploiement par défaut en utilisant `task docker:stack:deploy` du sous-module avec `STACK_NAME: rita` et `COMPOSE_FILE: docker-compose-lampy.yml` après export de l'environnement via `set -a; . ./.env; set +a`).
- `extra_hosts: ["host.docker.internal:host-gateway"]` ajouté à `www` et `messenger` (pour joindre un Jellyfin tournant sur l'hôte).

### Services de la stack `rita` (`docker-compose-lampy.yml`)

Réseaux racine externes : `proxylampy: { external: true }` et `serverlampy: { external: true }`. Tous les labels Traefik sont placés sous **`deploy.labels`** (format Swarm, `exposedByDefault: false` chez Traefik lampy).

| Service (nom Swarm) | Image / commande | Volumes montés | Réseaux | Replicas | Exposition |
|---|---|---|---|---|---|
| `www` (`rita_www`) | `koromerzhin/php-apache:8.5.12-symfony` (CMD `apache2-foreground` par défaut), `user: "${UID:-1000}:${GID:-1000}"` | `${PWD}/apps:/var/www/:rw`, `000-default.conf`, `conf/php.ini-production` | `proxylampy`, `serverlampy` | 1 | Traefik router `rita` : `Host(\`rita.traefik.me\`)`, `tls=true`, `entrypoints=websecure`, `tls.domains[0].main=rita.traefik.me`, `service=rita`, port `80` |
| `messenger` (`rita_messenger`) | `koromerzhin/php-apache:8.5.12-symfony-messenger`, `command: ["/usr/local/bin/start-messenger.sh"]`, même `user` | `${PWD}/apps:/var/www/:rw`, `conf/php.ini-production`, `docker/start-messenger.sh:/usr/local/bin/start-messenger.sh:ro`, `conf/supervisor/supervisord.conf:/etc/supervisor/rita-supervisord.conf:ro`, `conf/supervisor/conf.d:/etc/supervisor/conf.d:ro` | `serverlampy` | 1 (`restart_policy.condition: any`) | Aucune (`traefik.enable=false` explicite) |
| `mercure` (`rita_mercure`) | `dunglas/mercure:v0.20` | aucun | `proxylampy`, `serverlampy` | 1 | Traefik router `rita-mercure` : `Host(\`rita.traefik.me\`) && PathPrefix(\`/.well-known/mercure\`)`, `priority=100`, `tls=true`, `entrypoints=websecure`, `tls.domains[0].main=rita.traefik.me`, `service=rita-mercure`, port `80` |

- Variables d'environnement communes à `www` et `messenger` : `TZ: Europe/Paris`, `APP_ENV: ${APP_ENV:-prod}`, `APP_SECRET: ${APP_SECRET}`, `DATABASE_URL: ${DATABASE_URL}`, `MESSENGER_TRANSPORT_DSN: doctrine://default`, `MERCURE_URL: http://rita-mercure/.well-known/mercure`, `MERCURE_PUBLIC_URL: https://rita.traefik.me/.well-known/mercure`, `MERCURE_PUBLISHER_JWT_KEY: ${MERCURE_PUBLISHER_JWT_KEY}`, `HOME: /var/www` (pour que composer/symfony CLI et le cache trouvent un home accessible). `LOCK_DNS: semaphore` si utilisé.
- `www` sert à la fois l'API Symfony et le front Vue compilé (`apps/public/build`), et peut publier sur Mercure (`http://rita-mercure/.well-known/mercure`, joignable via `serverlampy`).
- `messenger` recycle proprement le consommateur toutes les heures (`--time-limit=3600`, relancé par supervisor `autorestart=true`).

### Configuration du conteneur `mercure` (`dunglas/mercure:v0.20`)

Variables d'environnement (configuration validée par `caddy adapt` en conditions réelles) :

- `SERVER_NAME: "http://rita.traefik.me, http://rita-mercure"` → sert en HTTP pur sur `:80` pour ces deux Host, sans redirection 308 (TLS terminé par Traefik). À noter : pour que le routage Traefik fonctionne, le Host vu par Mercure est `rita.traefik.me` (navigateur) ou `mercure` (appel interne Symfony) — les deux sont couverts par `SERVER_NAME`.
- `MERCURE_PUBLISHER_JWT_KEY: ${MERCURE_PUBLISHER_JWT_KEY}` (reprise depuis `.env` par `docker stack deploy`)
- `MERCURE_SUBSCRIBER_JWT_KEY: ${MERCURE_SUBSCRIBER_JWT_KEY}`
- `MERCURE_EXTRA_DIRECTIVES` : chaîne multiligne contenant exactement :
  ```
  anonymous
  cors_origins *
  ```

### Configuration Mercure dans Symfony (`apps/config/packages/mercure.yaml`)

Valeurs exactes vérifiées en conditions réelles (`symfony/mercure-bundle` `^0.7.0` + `symfony/mercure` `0.7.2` + `lcobucci/jwt` `^5.5` ajouté explicitement à `require`) :

```yaml
mercure:
  default_hub: default
  hubs:
    default:
      url: '%env(MERCURE_URL)%'
      public_url: '%env(MERCURE_PUBLIC_URL)%'
      protocol_version: '0.x'
      jwt:
        secret: '%env(MERCURE_PUBLISHER_JWT_KEY)%'
        algorithm: 'hmac.sha256'
        publish: ['https://rita.traefik.me/topics/widgets']
```

La publication PHP se fait par `HubInterface::publish(new Update(self::TOPIC, $json, false))` (mise à jour **publique** : `private=false` obligatoire pour un souscripteur anonyme ; testé en réel avec succès). Les objets `Update` ne passent jamais par Messenger.

### Principe des messages temps réel (confidentiel par design)

Le worker publie sur un **topic fixe unique** `https://rita.traefik.me/topics/widgets` un message JSON minimal sans aucune donnée personnelle :

```json
{ "type": "widget.updated", "widget": "gmail", "syncedAt": "2026-12-29T10:15:00+01:00" }
```

Le navigateur ouvre **un seul** flux :

```ts
new EventSource('/.well-known/mercure?topic=https%3A%2F%2Frita.traefik.me%2Ftopics%2Fwidgets')
```

(URL relative → même origine `https://rita.traefik.me`, abonnement anonyme activé sur le hub dédié.) À chaque événement reçu, le front recharge `GET /api/widgets/{id}` (qui lit MariaDB, zéro appel API externe). `EventSource` gère nativement la reconnexion automatique. Si un événement est manqué (onglet en veille), un rechargement au retour sur l'onglet (`visibilitychange`) et au chargement initial garantit la fraîcheur. Un filet de sécurité optionnel : re-fetch paresseux d'un widget dont `lastSyncAt` dépasse `2 × interval` quand l'onglet est visible (sans déclencher d'appel externe, juste lecture du cache MariaDB).

### Symfony Scheduler, Messenger et verrous

- Transport `async` Doctrine : `doctrine://default?queue_name=async` sur la base `rita_bdd` (table `messenger_messages`, créée par migration ou `messenger:setup-transports`). Le transport interne `scheduler_rita` est déclaré dans `framework.messenger.transports` (exigé par le Scheduler pour consommer les messages récurrents via `messenger:consume scheduler_rita async`).
- Routage : `SyncWidgetMessage` → `async`. Le consommateur `messenger:consume scheduler_rita async` consomme le déclencheur du planificateur (transport `scheduler_rita`) et exécute les `SyncWidgetMessage` routés sur `async`.
- Planificateur : classe `App\Schedule\RitaScheduleProvider` avec `#[AsSchedule('rita')]` implémentant `ScheduleProviderInterface`. Elle lit en BDD la la configuration des widgets lue via `SettingsService` (`widgets[id].intervalSeconds`, `widgets[id].enabled`) et construit `new Schedule()->add(...)` avec un `RecurringMessage::every("{$interval}s", new SyncWidgetMessage($widgetId))` par widget activé. Le Scheduler vérifie périodiquement les messages dus (cache des récurrences géré par Symfony). Un `CacheInterface` (adapter Doctrine/PHP files) stocké dans `var/cache` pour le schedule lock.
- Verrou anti-chevauchement par widget : `symfony/lock` (store `semaphore` ou `flock` local au worker, suffisant car `messenger` a 1 seul replica) : si le verrou n'est pas disponible, le message est ignoré (`return` silencieux). Ainsi un clic manuel « Rafraîchir » pendant une synchro auto ne lance pas deux appels concurrents.
- Au tout premier démarrage (table `widget_cache` vide), un déclencheur au démarrage du worker (`WorkerMessageReceivedEvent` premier passage ou commande de post-deploy `app:sync-due --missing-only`) planifie une synchro initiale de tous les widgets activés afin que l'écran ne reste pas vide jusqu'au premier tick.

## 5. Stockage MariaDB et sécurité des secrets

Base `rita_bdd` et utilisateur `rita` sur `mariadb:3306` (`serverlampy`) — convention `labstag` : identifiant SQL `rita`, base `rita_bdd` — créés par `task rita:db-init` via `database_init/01_rita.sql` (script SQL idempotent exécuté via `docker exec` sur le conteneur `lampy_mariadb` en root) :

```sql
CREATE DATABASE IF NOT EXISTS `rita_bdd` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'rita'@'%' IDENTIFIED BY '__MYSQL_PASSWORD__';
ALTER USER 'rita'@'%' IDENTIFIED BY '__MYSQL_PASSWORD__';
GRANT ALL PRIVILEGES ON `rita_bdd`.* TO 'rita'@'%';
FLUSH PRIVILEGES;
```

Migrations Doctrine (`doctrine/doctrine-migrations-bundle`) versionnées dans `migrations/`, appliquées via `task rita:migrate` (et en fin de `task rita:deploy`). Schéma logique minimal (tables créées par les migrations Doctrine DBAL) :

1. **`settings`** (`setting_key` VARCHAR(64) PK — `key` étant un mot réservé SQL —, `value` LONGTEXT, `updated_at` DATETIME)
   - Stocke un seul enregistrement clé `app` contenant un JSON de configuration complet (thème, ordre des widgets, configuration par service et par widget), **dont un sous-objet `secrets` chiffré** globalement.
   - Alternative tout aussi simple acceptée au choix de l'implémenteur : lignes individuelles `key`/`value` avec les clés préfixées `secret.*` stockées chiffrées. La spec impose le contrat externe (voir §6), pas la granularité interne de la table.
   - Chiffrement des secrets : libsodium `sodium_crypto_secretbox()` avec clé de 32 octets = `hash('sha256', APP_SECRET, true)` et nonce aléatoire 24 octets ; stocké en base64 (`nonce . ciphertext` base64). Déchiffrement uniquement côté serveur au moment d'appeler le service externe.
   - Secrets stockés : `github_token`, `google_client_id`, `google_client_secret`, `google_access_token`, `google_refresh_token`, `google_token_expires_at`, `jellyfin_api_key`, `librariesio_api_key`.
   - Règle absolue : **aucune valeur secrète n'est jamais renvoyée par l'API**. L'API renvoie pour chaque secret `{ configured: true|false }` (et éventuellement un indicateur non sensible comme le `client_id` non secret, la `jellyfin_url`, l'email du compte Google connecté lu via profil/tokeninfo). Lors d'un `PUT /api/settings`, un champ secret vide, absent ou égal à la chaîne `"__KEEP__"` conserve l'ancienne valeur ; une valeur non vide non masquée la remplace (et la chiffre). `null` explicite sur un champ spécial `clearSecrets: ["github_token", ...]` efface un secret.

2. **`widget_cache`** (`widget` VARCHAR(32) PK, `payload` LONGTEXT JSON, `status` VARCHAR(16) — `ok` | `error` | `partial` | `never_synced`, `error_message` TEXT NULL, `last_sync_at` DATETIME NULL, `next_sync_at` DATETIME NULL, `updated_at` DATETIME)
   - En cas d'échec de synchro : **le dernier `payload` réussi est conservé et affiché**, avec `status = 'error'` et un `error_message` court et assaini (code HTTP / message métier sans URL ni query string, donc jamais de `api_key` ni `access_token` fuitant dans les logs ou l'UI).
   - `next_sync_at` permet à la fois l'affichage « prochaine synchro » et le calcul « périmé ».

3. Sessions PHP (pour le `state` OAuth Google uniquement) : fichiers de session natifs dans `var/sessions` du conteneur `www` (`replicas: 1`, cookie `SameSite=Lax`, `HttpOnly`).

Protection CSRF sans système d'authentification : sur toutes les méthodes non-GET de `/api` et `/auth`, middleware/listener Symfony qui rejette en `403` si l'en-tête `Sec-Fetch-Site` vaut `cross-site` (les navigateurs modernes l'envoient toujours ; si absent — ex. `curl` local — on accepte ou on vérifie `Origin` correspondant au `Host`). Cela empêche un site web quelconque visité dans le navigateur de modifier les réglages de Rita.

## 6. Interface utilisateur (Vue 3 + TypeScript + Vite)

### Structure front (`frontend/`)

- `frontend/main.ts`, `frontend/App.vue`, `frontend/router.ts` (Vue Router en mode `createWebHistory`, routes `/` Tableau de bord et `/reglages` Réglages ; Symfony renvoie `index.html` pour toute route non-API/non-Mercure/non-asset).
- Une seule page principale **Tableau de bord** : grille responsive de cartes (CSS Grid auto-fit minmax ~340px), ordre personnalisable (boutons monter/descendre ou drag-and-drop simple dans Réglages — boutons suffisent et sont robustes).
- Page **Réglages** découpée en sections : Général (thème, intervalle global par défaut), Google (import `client_secret.json` + OAuth), GitHub (PAT + sélection de dépôts/orgs), Météo (recherche et choix de ville), Jellyfin (URL + clé API + test), Libraries.io (clé API + packages suivis), chaque widget ayant aussi son bloc activation / intervalle / ordre.
- Thème via attribut `data-theme="dark|light"` sur `<html>` et variables CSS custom properties (`--bg`, `--surface`, `--border`, `--text`, `--muted`, `--accent`, `--danger`, `--success`, `--warning`). Thème `dark` par défaut au tout premier chargement (même avant le premier `GET /api/settings`, `defaultSettings.theme = 'dark'`). Toggle instantané dans l'en-tête qui persiste via `PUT /api/settings` (`theme`).
- Ton visuel : sombre élégant par défaut (fond anthracite profond, surfaces légèrement surélevées, accents bleus/violets discrets), typographie système propre, icônes SVG simples (pas de librairie d'icônes lourde), pastilles de statut colorées, `time` en relatif en français (« il y a 5 min » via `Intl.RelativeTimeFormat('fr')`) et heure exacte au survol.
- État d'une carte : en-tête (titre, pastille statut, heure de dernière synchro, bouton icône « Rafraîchir » avec spinner local), corps (données du cache ou état vide explicite), bandeau d'avertissement discret si `status === 'error'` (« Dernière synchro en échec — affichage des données du … »), ou invitation à configurer le service (« Connecter Google », « Renseigner le token GitHub » → lien `/reglages`).
- Bouton global « Tout synchroniser » dans l'en-tête : appelle `POST /api/widgets/sync-all` (dispatch un `SyncWidgetMessage` par widget activé). Repli sans Mercure : après un clic « Rafraîchir » manuel, si aucune mise à jour Mercure reçue sous 5 s, le front refait un `GET /api/widgets/{id}`.

### Build et intégration Vite dans Symfony (sans Encore)

- `package.json` **unique à la racine du dépôt** contenant les dépendances Vue 3 / Vite / TypeScript / vue-tsc / release-it / auto-changelog. Pas de `package.json` imbriqué.
- `vite.config.ts` à la racine : `root: 'frontend'`, `build: { outDir: '../apps/public/build', emptyOutDir: true, manifest: true, rollupOptions: { input: 'main.ts' } }`, plugin `@vitejs/plugin-vue`, `server.proxy` en dev optionnel pour `/api` et `/auth` vers `https://rita.traefik.me` (`secure: false`).
- Le build (lancé sur l'hôte via `npm ci && npm run build`, Node 26 présent) produit directement **`apps/public/build/.vite/manifest.json`**, immédiatement visible dans le conteneur grâce au bind-mount `${PWD}/apps:/var/www/`. Un petit service PHP `App\Service\FrontendAssets` lit ce manifest et fournit à `apps/templates/base.html.twig` les chemins `/build/...` des fichiers JS (`<script type="module">`) et CSS générés. Symfony sert `apps/public/build` comme fichiers statiques via Apache (sans passer par `index.php`).
- Pas de CORS à configurer pour l'API interne car tout est servi sous `https://rita.traefik.me`.

## 7. API interne (Symfony JSON)

Préfixe `/api`, réponses JSON, codes HTTP cohérents (`200`, `202` pour sync demandée, `400` validation, `404` widget inconnu, `409` sync déjà en cours non bloquant — on peut aussi renvoyer `202` avec `alreadyRunning: true`).

| Méthode & route | Rôle |
|---|---|
| `GET /api/dashboard` | Retourne en un seul appel : `{ theme, widgets: [ { id, title, enabled, order, intervalSeconds, status, lastSyncAt, nextSyncAt, errorMessage, data } ] }` trié par `order`, uniquement les widgets activés (les désactivés restent listés dans `settings`). |
| `GET /api/widgets/{id}` | Retourne l'état complet d'un widget (`status`, `lastSyncAt`, `data`…). |
| `POST /api/widgets/{id}/sync` | Vérifie widget connu et activé, dispatch `SyncWidgetMessage($id)` vers `async`, renvoie `202 { dispatched: true }`. (Si `status` cache absent, `data` reste `null`.) |
| `POST /api/widgets/sync-all` | Dispatch `SyncWidgetMessage` pour tous les widgets activés → `202`. |
| `GET /api/settings` | Configuration complète **sans secrets en clair** (`secrets: { github_token: { configured: true }, ... }`), liste des dépôts GitHub connus (pour les cases à cocher), liste des packages Libraries.io, ville météo. |
| `PUT /api/settings` | Valide et persiste thème, activation/ordre/intervalle de chaque widget (`intervalSeconds` entier entre 60 et 86400), ville météo, dépôts suivis, packages Libraries.io, nouvelles valeurs de secrets éventuelles. Renforce les contraintes côté serveur. |
| `POST /api/settings/google-client-json` | Upload JSON (`client_secret.json` Google) en `multipart/form-data` : extrait `web.client_id` / `web.client_secret` (ou `installed.*` accepté à titre de secours, même si `web` est recommandé) et les enregistre chiffrés. Renvoie `{ ok: true, clientId }` et l'URI de redirection à autoriser. |
| `POST /api/settings/test/{service}` | `service` ∈ `github`, `jellyfin`, `librariesio` : effectue un appel minimal à l'API externe et renvoie `{ ok, message }` (ex. login GitHub, version Jellyfin, `rateLimitRemaining` Libraries.io) pour feedback immédiat dans Réglages. |
| `GET /api/integrations/status` | Renvoie l'état de configuration des intégrations : Google (`clientConfigured`, `connected`, `email?`), GitHub (`configured`, `login?`), Jellyfin (`configured`), Libraries.io (`configured`). |
| `GET /api/github/repos` | Liste rafraîchie (ou cache 15 min) des dépôts accessibles pour la sélection dans Réglages (`fullName`, `private`, `org`, `archived`, `defaultBranch`, `htmlUrl`), groupés perso / par org. |
| `GET /api/weather/cities?q=...` | Proxy vers Open-Meteo Geocoding (`count=8`, `language=fr`, `format=json`) → liste `[ { id, name, admin1, country, latitude, longitude, timezone } ]`. |
| `GET /api/librariesio/search?q=...` | Proxy vers `https://libraries.io/api/search?q=...&api_key=...&per_page=8` → `[ { platform, name, description, latest_release_number } ]` pour l'autocomplete d'ajout de package. `503`/message clair si clé absente. |
| `GET /api/jellyfin/image/{itemId}?width=300` | Proxy d'image serveur (téléchargée avec en-tête `X-Emby-Token`, renvoyée en binaire avec `Cache-Control: private, max-age=86400`, validation stricte `itemId` alphanumérique et `width` entier borné 32–800). Aucune clé Jellyfin dans les URLs côté navigateur. |

### Flux OAuth Google

- `GET /auth/google/connect` :
  - Vérifie que `google_client_id` et `google_client_secret` sont configurés (sinon redirige vers `/reglages?google=missing_client`).
  - Scopes demandés (lecture seule uniquement) :
    - `https://www.googleapis.com/auth/gmail.readonly`
    - `https://www.googleapis.com/auth/calendar.readonly`
  - Paramètres : `response_type=code`, `access_type=offline`, `prompt=consent`, `include_granted_scopes=true`, `redirect_uri=https://rita.traefik.me/auth/google/callback`, `state=<aléatoire 32 octets stocké en session PHP>`.
- `GET /auth/google/callback` :
  - Vérifie `state` (session) et absence de `error` ; échange `code` contre tokens sur `https://oauth2.googleapis.com/token`.
  - Sauvegarde chiffrée de `refresh_token` (Google n'en renvoie un nouveau qu'au premier consentement `prompt=consent` : **conserver l'ancien refresh token si la réponse n'en contient pas**) + `access_token` + `google_token_expires_at`.
  - Récupère l'email du compte (ex. endpoint Gmail `https://gmail.googleapis.com/gmail/v1/users/me/profile` champ `emailAddress` ou tokeninfo) pour l'afficher dans Réglages.
  - Redirige vers `/reglages?google=connected` (ou `/reglages?google=error&message=...` en cas d'échec).
- `POST /auth/google/disconnect` : révoque le token auprès de Google (`https://oauth2.googleapis.com/revoke`) best-effort, efface tokens chiffrés en base, renvoie `200`.
- Rafraîchissement automatique du `access_token` par un service `GoogleTokenProvider` partagé (Gmail + Calendar) : si `expires_at` < maintenant + 60 s (ou token absent), appel `refresh_token` grant, mise à jour chiffrée en base. Si Google renvoie `invalid_grant` : statut widget `error` avec message invitant à reconnecter Google dans Réglages (pas de crash).
- **Action externe unique côté Google Cloud Console** (documentée dans Réglages et README) : le client OAuth « Application Web » utilisé doit autoriser l'URI exacte `https://rita.traefik.me/auth/google/callback`. L'utilisateur peut réutiliser son client OAuth Web existant (celui de IMM, en ajoutant cette URI dans Google Cloud Console) ou en créer un dédié ; l'import du JSON ne nécessite aucune manipulation de fichier sur le serveur.

## 8. Contrat détaillé des 8 widgets et connecteurs

Chaque connecteur implémente une interface commune (concept simple, 2 méthodes, pas d'usine complexe) :

```php
interface WidgetConnectorInterface
{
    public static function widgetId(): string; // ex. 'gmail'
    public function fetch(): array;            // données à stocker dans widget_cache.payload
}
```

`SyncWidgetHandler` (consommateur de `SyncWidgetMessage`) : pose le verrou du widget, appelle `fetch()`, sérialise le résultat JSON dans `widget_cache` (`status='ok'`, `last_sync_at=now`, `error_message=null`), calcule `next_sync_at = now + interval`, publie sur Mercure `{type:'widget.updated', widget:id, syncedAt}` en topic fixe. En cas d'exception : capture, `status='error'`, `error_message` nettoyé (aucun paramètre d'URL, tronqué à 300 caractères), `last_sync_at` **conservé** (pour refléter l'âge réel des données affichées), publication Mercure de l'événement quand même (le front verra le bandeau d'erreur), pas de relance folle en boucle (retry naturel au prochain intervalle). Un appel HTTP externe a un timeout strict (`timeout: 8`, `max_duration: 20`) et un `User-Agent: Rita/1.0 (https://github.com/koromerzhin/rita)` par défaut sur le client HTTP global.

Toutes les dates sérialisées dans `data` sont au format ISO 8601 avec offset (`2026-12-29T09:00:00+01:00`).

### 8.1 `gmail` — Messages non lus (Gmail API v1, lecture seule)

- Prérequis : OAuth Google connecté. Sinon `data` renvoie `{ connected: false, messages: [] }` avec statut `ok` et carte invitant à connecter Google (pas une erreur système).
- Requête `GET https://gmail.googleapis.com/gmail/v1/users/me/messages` avec `q = is:unread category:primary newer_than:7d` (ou `labelIds=INBOX&is:unread` : retenir `q=in:inbox is:unread`, plus simple et prévisible pour l'utilisateur), `maxResults=15`.
- Pour chaque message (jusqu'à 15), `GET /gmail/v1/users/me/messages/{id}?format=metadata&metadataHeaders=From&metadataHeaders=Subject&metadataHeaders=Date`. Parallélisation via `HttpClientInterface` (requêtes lancées ensemble puis consommées) pour limiter la latence.
- `data` stocké : `{ connected: true, unreadShown: 15, messages: [ { id, threadId, fromName, fromEmail, subject, snippet, dateIso, url } ] }` avec `url = "https://mail.google.com/mail/u/0/#inbox/{threadId}"`.
- Cache d'intervalle par défaut : **120 s** (plage 60–3600 s).

### 8.2 `calendar` — Agenda du jour + jours fériés français

- Jours fériés via Nager.Date : `GET https://date.nager.at/api/v3/PublicHolidays/{année}/FR` pour l'année courante et l'année suivante (décembre). Cache interne des jours fériés **7 jours** (sous-clé dans `settings` ou cache Symfony Doctrine/Filesystem — ne pas appeler Nager.Date toutes les 5 min ; même en cas d'échec de Nager.Date, conserver le dernier cache annuel si présent).
- Agenda via Google Calendar API v3 si Google connecté : `GET https://www.googleapis.com/calendar/v3/calendars/primary/events` avec `timeMin` = minuit du jour dans `Europe/Paris`, `timeMax` = 23:59:59 du jour, `singleEvents=true`, `orderBy=startTime`, `maxResults=30`, `timeZone=Europe/Paris`.
- `data` stocké : `{ googleConnected: bool, timezone: 'Europe/Paris', holidaysToday: [ { localName, date } ], nextHoliday: { localName, date, daysUntil } | null, events: [ { id, summary, startIso, endIso, allDay, location, description? (tronquée 200 car., pas de HTML brut non nettoyé), htmlLink, meetLink? } ] }`.
- La carte affiche : bandeau jours fériés (férié aujourd'hui en avant, sinon « Prochain férié : … (dans N j) »), événements triés chronologiquement avec heure de début–fin ou badge « Journée entière », lieu et lien Meet si présent, clic → `htmlLink` (ouvre Google Calendar).
- Intervalle par défaut : **300 s** (5 min).

### 8.3 `github_issues` — Issues et PR qui me concernent

- Prérequis : token PAT GitHub (`github_token`, scopes recommandés affichés dans Réglages : `repo`, `read:org`, `workflow`).
- Login de l'utilisateur résolu via `GET https://api.github.com/user` (mis en cache 1 h dans cache Symfony / settings pour éviter un appel à chaque synchro).
- **Périmètre strictement limité à ses dépôts et organisations (décision utilisateur)** : `github_issues` ne retourne QUE les éléments appartenant aux dépôts dont l'owner est le `login` de l'utilisateur ou l'une de ses organisations dont il est membre (`GET /user/orgs`, mise en cache 1 h). Filtrage côté PHP sur `repository_url` (`https://api.github.com/repos/{owner}/...` dont `{owner}` ∈ `{login} ∪ orgs`), robuste et sans complexité de requêtes `user:`/`org:` multiples (car l'API Search GitHub n'autorise qu'un seul qualificateur `user:`/`org:` par requête — on ne tente donc pas de multiples requêtes par org ; on récupère via `involves:{login}` et on filtre par owner autorisé). Les dépôts tiers externes où l'utilisateur serait mentionné sont **exclus**.
- Filtre de sélection de dépôts **propre à la carte Issues/PR** (indépendant de celui de la CI — décision utilisateur) : réglage `issuesRepoFilter: { mode: 'all' | 'selected', repos: ['owner/name', ...] }`, `mode: 'all'` par défaut.
- Recherche via API REST Search (`GET https://api.github.com/search/issues?per_page=30&sort=updated&order=desc&q=...`) :
  - Requête 1 : `is:open is:issue (assignee:USER author:USER mentions:USER)` → formulation sans parenthèses si non supportée : lancer 2 requêtes simples et fusionner par `url` :
    - `is:open is:issue involves:{login}` (couvre auteur, assigné, mentionné, commentateur)
    - `is:open is:pr involves:{login}`
    - `is:open is:pr review-requested:{login}` (couvre explicitement les demandes de revue en attente)
  - Fusionner/dédupliquer par `repository_url` + `number` (3 requêtes simples bien supportées par l'API Search GitHub — pas d'opérateur OR multi-termes exotique). Filtrer ensuite côté PHP selon `githubRepoFilter.mode === 'selected'` et exclure les dépôts archivés si l'utilisateur le demande (option `excludeArchived` défaut `true`, sachant que Search ne filtre pas `archived:` par défaut — ajouter `-archived:true` ou filtrer via la liste de dépôts en cache).
- Tri final : d'abord PR où `review-requested` ou items récemment mis à jour (`updated_at` desc), limité à 30 éléments affichés (ou 40 — borne fixe 30 documentée).
- Chaque item : `{ type: 'issue'|'pr', repoFullName, number, title, htmlUrl, authorLogin, labels: [ { name, color } ], assigneesCount, isReviewRequested, updatedAtIso, draft, comments }`.
- En-têtes GitHub : `Authorization: Bearer <token>`, `Accept: application/vnd.github+json`, `X-GitHub-Api-Version: 2022-11-28`. Gérer `403` rate limit (abuser de `Retry-After`/`X-RateLimit-Reset` → message propre dans `error_message` avec heure de reset, pas de blocage infini).
- Intervalle par défaut : **120 s**.

### 8.4 `github_actions` — État CI par dépôt

- Prérequis : `github_token` (scope `workflow` nécessaire pour lire Actions des dépôts privés).
- Liste des dépôts suivis : mis en cache 15 min (dans `widget_cache` sous clé technique ou cache Symfony) pour limiter les appels de listage :
  - Dépôts perso : `GET /user/repos?affiliation=owner&per_page=100&sort=full_name` (paginé jusqu'à 3 pages max = 300 dépôts).
  - Orgs : `GET /user/orgs?per_page=100`, puis pour chaque org (max 10 orgs) `GET /orgs/{org}/repos?per_page=100&type=all`.
  - Filtres par défaut : `archived == false` ; forks exclus par défaut (option `ciIncludeForks: false` par défaut dans Réglages) ; puis filtre **propre à la carte CI et indépendant de celui d'Issues/PR** : `ciRepoFilter: { mode: 'all' | 'selected', repos: ['owner/name', ...] }` (`'all'` par défaut).
- Pour chaque dépôt retenu (plafond de 100 dépôts analysés au maximum pour CI — mentionné dans Réglages, dépôts sélectionnés explicitement prioritaires puis ordre alphabétique) : `GET /repos/{owner}/{repo}/actions/runs?branch={default_branch}&per_page=10` en parallèle par lots de 5 requêtes (`HttpClient` pool). Regroupement par `workflow_id` en conservant le **dernier run de chaque workflow**, puis on prend les **3 workflows les plus récemment exécutés** (les workflows `disabled` — champ `workflow_url` ou filtre API `status` — si `status` vaut `disabled`, le workflow n'est pas remonté en failure).
  - Pour chaque workflow conservé, on stocke `{ workflowId, name, status ('completed'|'in_progress'|'queued'|...), conclusion ('success'|'failure'|... ou null si en cours), htmlUrl, createdAtIso, runNumber }`.
  - `status` agrégé du dépôt (règle déterministe) : `'in_progress'` si au moins un de ces 3 workflows a un dernier run `in_progress`/`queued`/`waiting` ; sinon `'failure'` si au moins un a `conclusion == 'failure'` ; sinon `'cancelled'` si tous non-success et au moins un `cancelled` ; sinon `'success'` si au moins un `success` ; sinon `'none'` (aucun run trouvé).
- `data` stocké : `{ totalRepos, failingCount, runningCount, successCount, repos: [ { fullName, defaultBranch, htmlUrl, status, failingWorkflowName, lastRunAtIso, runsUrl: "https://github.com/{fullName}/actions", runs: [...] } ] }` trié par `failure` / `in_progress` d'abord puis ordre alphabétique. Filtre « Échecs uniquement » côté front dans la carte (toggle local).
- Intervalle par défaut : **300 s** (5 min).

### 8.5 `weather` — Météo + qualité de l'air (Open-Meteo)

- Ville choisie dans Réglages (recherche autocomplete via `/api/weather/cities`, sélection stockant `{ name, admin1, country, latitude, longitude, timezone }`). Défaut avant choix : Paris (`48.8566, 2.3522`, `Europe/Paris`) — la carte affiche un lien « Changer de ville » vers Réglages.
- 2 requêtes parallèles :
  - `https://api.open-meteo.com/v1/forecast` : params `latitude`, `longitude`, `current=temperature_2m,apparent_temperature,relative_humidity_2m,weather_code,wind_speed_10m,precipitation`, `daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,sunrise,sunset`, `timezone` de la ville (défaut `Europe/Paris`), `forecast_days=5`.
  - `https://air-quality-api.open-meteo.com/v1/air-quality` : params `latitude`, `longitude`, `current=european_aqi,pm2_5,pm10,ozone`, `timezone`, `forecast_days=1`. Si Air Quality échoue seul, la météo s'affiche quand même (`airQuality: null`).
- Correspondance des codes météo WMO (`0` Ciel dégagé, `1/2/3` Peu nuageux / Partiellement nuageux / Couvert, `45/48` Brouillard, `51/53/55/56/57` Bruine, `61/63/65/66/67` Pluie, `71/73/75/77` Neige, `80/81/82` Averses, `85/86` Averses de neige, `95/96/99` Orage) centralisée dans un petit tableau PHP → libellé français + nom d'icône (`sun`, `cloud-sun`, `cloud`, `fog`, `drizzle`, `rain`, `snow`, `storm`).
- `data` stocké : `{ city: { name, admin1, latitude, longitude, timezone }, current: { temperature, apparentTemperature, humidity, weatherCode, weatherLabel, weatherIcon, windSpeed, precipitation }, airQuality: { europeanAqi, category (Bon / Moyen / Dégradé / Mauvais / Très mauvais — échelle EAQI : ≤20 Bon, ≤40 Correct/Moyen, ≤60 Dégradé, ≤80 Mauvais, ≤100 Très mauvais, >100 Extrêmement mauvais), pm25, pm10, ozone } | null, daily: [ { date, weatherCode, weatherLabel, min, max, precipitationProbability, sunriseIso, sunsetIso } ] }`.
- Intervalle par défaut : **900 s** (15 min).

### 8.6 `jellyfin` — Statistiques du serveur Jellyfin

- Config Réglages : `jellyfinUrl` (ex. `https://jellyfin.exemple.fr` ou `http://192.168.x.x:8096`, trailing `/` nettoyé), `jellyfin_api_key` (clé API créée par l'utilisateur dans Jellyfin → Tableau de bord → Clés API ; pas de mot de passe utilisateur stocké). Bouton « Tester la connexion » appelant `/api/settings/test/jellyfin`.
- Appels avec en-tête `X-Emby-Token: <api_key>` (et `Accept: application/json`) :
  - `GET {url}/System/Info` → version serveur (`Version`), nom du serveur (`ServerName` ou `Name`), OS.
  - `GET {url}/Items/Counts` → `MovieCount`, `SeriesCount`, `EpisodeCount`, `SongCount`, `AlbumCount` (selon version : `ItemCount` réponse `/Items/Counts` retourne `MovieCount`, `SeriesCount`, `EpisodeCount`, `SongCount`, `BoxSetCount`, etc.).
  - `GET {url}/Sessions` → sessions actives (`IsActive`), filtrées sur `NowPlayingItem` présent ou `PlayState.IsPlaying == true` (ou état paused affiché aussi, intéressant) : `{ userName, itemName (pour un épisode : SeriesName + SxxEyy + Name), client, deviceName, playState (playing/paused), positionTicks, runtimeTicks, progressPercent, itemId, imageTag (ImageTags.Primary de NowPlayingItem ou SeriesPrimaryImageTag) }`.
  - `GET {url}/Items?SortBy=DateCreated&SortOrder=Descending&Limit=8&Recursive=true&IncludeItemTypes=Movie,Series,Audio&Fields=DateCreated` (sans `userId` Jellyfin peut exiger un utilisateur pour `/Items` ; si `400` demandant un `userId`, récupérer le premier utilisateur via `GET {url}/Users` puis rappeler `/Users/{userId}/Items?...` — stratégie de secours simple et documentée) → derniers ajouts `{ id, name, type, dateCreatedIso, hasPrimaryImage }`.
- Les vignettes passent par `/api/jellyfin/image/{itemId}?width=300` (avec support du tag via param optionnel ou requête directe `/Items/{itemId}/Images/Primary?maxWidth=...` côté serveur — l'image proxy gère simplement la redirection/fetch `/Items/{itemId}/Images/Primary` et `/Items/{parentId}/Images/Primary` le cas échéant, sans exposer la clé).
- Si Jellyfin est inaccessible (timeout/DNS hors réseau local) : `status='error'`, message clair indiquant de vérifier URL/clé et accessibilité depuis les conteneurs Docker (l'URL Jellyfin doit être joignable depuis la stack Docker Swarm, pas seulement `127.0.0.1` de l'hôte — **point important documenté dans Réglages** : si Jellyfin tourne sur la machine hôte hors Docker, renseigner une URL LAN `http://<ip-lan>:8096` ou `host.docker.internal` configuré avec `extra_hosts: host-gateway` sur les services Swarm ; `extra_hosts: ["host.docker.internal:host-gateway"]` est ajouté au `docker-compose-lampy.yml` des services `www` et `messenger` pour simplifier).
- Intervalle par défaut : **120 s** (2 min, pour suivre les sessions en cours).

### 8.7 `librariesio` — Versions des dépendances suivies

- Config Réglages : `librariesio_api_key` (obtenue gratuitement sur libraries.io → compte → API key) et liste `trackedPackages: [ { platform: 'npm'|'packagist'|'pypi'|..., name: 'vue'|'symfony/framework-bundle'|... } ]` (ajout via autocomplete `/api/librariesio/search`, suppression d'un clic, maximum 100 packages).
- Pour chaque package suivi : `GET https://libraries.io/api/{platform}/{namePath}?api_key={key}` où `namePath` encode chaque segment séparé par `/` via `rawurlencode` puis ré-assemble par `/` (préserve `laravel/framework`). Param `api_key` transmis en query — l'URL complète **n'apparaît jamais** dans `error_message` ni les logs.
- Concurrence HTTP limitée à 5 requêtes simultanées (`max_duration` global par batch). Lecture des en-têtes `X-RateLimit-Remaining` et `X-RateLimit-Reset` sur la dernière réponse : si `Remaining <= 2`, arrêter proprement la boucle du lot, conserver ce qui a été récupéré, positionner `status='partial'` et `error_message` indiquant « Quota Libraries.io atteint, reprise à HH:MM », sans spammer l'API. Sur HTTP `429` ou `401` : message explicite (clé invalide ou quota dépassé).
- Détection de nouveauté : pour chaque package, comparer `latest_release_number` (et `latest_stable_release_number`) à la valeur précédente enregistrée dans le `payload` du cache précédent → champ `changedSinceLastCheck: true` pour mettre en évidence visuellement une nouvelle version détectée depuis la synchro précédente. On stocke aussi un champ `releaseAgeDays` ou date ISO pour trier par version publiée le plus récemment.
- `data` stocké : `{ packages: [ { platform, name, description, latestVersion, latestStableVersion, latestReleaseAtIso, stars, status, packageManagerUrl, repositoryUrl, changedSinceLastCheck } ] }`, triés par `latestReleaseAtIso` desc (nulls en fin). Lien externe vers `packageManagerUrl` (ou `https://libraries.io/{platform}/{name}`).
- Si aucun package suivi : carte vide avec bouton vers Réglages (pas d'appel API effectué si liste vide ou clé absente).
- Intervalle par défaut : **3600 s** (1 h).

### 8.8 `free_games` — Jeux PC gratuits et promos Steam

- Pas de clé API requise.
- Deux sources récupérées en parallèle :
  1. **GamerPower** : `GET https://www.gamerpower.com/api/giveaways?platform=pc&type=game` → prendre les 12 premiers (triés par popularité/valeur : trier par `worth` numérique desc décroissant avec valeur inconnue en fin, ou conserver l'ordre de popularité de l'API — conserver l'ordre de l'API qui est déjà par popularité, c'est le plus pertinent). Mapper `{ id, title, worth (ex. "$19.99" ou "N/A"), thumbnail, description (nettoyée, tronquée à 220 car.), platforms, endDateIso, url (open_giveaway_url sinon https://www.gamerpower.com/giveaway/{id}) }`.
  2. **CheapShark** : `GET https://www.cheapshark.com/api/1.0/deals?storeID=1&upperPrice=30&metacritic=50&pageSize=15&pageNumber=0` avec **en-tête obligatoire `User-Agent: Rita/1.0 (https://github.com/koromerzhin/rita)`** (explicite et testé HTTP 200 ; éviter un UA vide ou `curl/x` qui renvoie une erreur JSON). Mapper `{ dealId, title, salePrice, normalPrice, savingsPercent (arrondi entier), steamAppId, thumb, metacriticScore, steamRatingText, steamUrl: "https://store.steampowered.com/app/{steamAppID}/", dealUrl: "https://www.cheapshark.com/redirect?dealID=" . urlencode(dealID) }`. Les prix CheapShark sont en USD : l'afficher explicitement avec `$` (ex. `7,99 $`) sans conversion fictive en EUR.
- `data` stocké : `{ giveaways: [...], deals: [...] }`. Si une des deux sources échoue et l'autre réussit : `status='partial'`, message non bloquant, la section réussie s'affiche. Le front propose deux onglets dans la carte (« Jeux gratuits » / « Promos Steam ») et affiche les vignettes via `<img loading="lazy" referrerpolicy="no-referrer">` pointant directement sur `thumbnail`/`thumb` (ce sont des CDN publics d'images, sans clé secrète, donc pas besoin de proxy d'image ici).
- Intervalle par défaut : **3600 s** (1 h).

## 9. Configuration initiale, Taskfile, sous-module et Gitflow

### Sous-module `taskfiles` et `Taskfile.yml`

- Le sous-module officiel est ajouté via `git submodule add https://github.com/koromerzhin/taskfiles.git taskfiles`.
- `Taskfile.yml` racine (modèle `labstag/core` et `IMM`) : `version: '3'`, `dotenv: ['.env']`, `includes` du sous-module : `docker: ./taskfiles/docker/Taskfile.yml`, `utils`, `env`, `nodejs`, `download`, `apache` (inclus pour cohérence du sous-module mais **sans appeler `apache:updateconfig`**), `lint`, `help`. Ne jamais modifier les fichiers dans `taskfiles/`.
- Variables globales Taskfile : `STACK_NAME: rita`, `SERVICE_NAME: www`, `COMPOSE_FILE: '{{.DOCKERCOMPOSEFILE | default "docker-compose-lampy.yml"}}'` (attention : chaque appel `task: docker:stack:exec` doit repasser explicitement en `vars` `STACK_NAME: rita`, `SERVICE_NAME: www` ou `messenger`, `INTERACTIVE: "false"` car la tâche incluse lit ses propres `{{.STACK_NAME}}`).
- Tâches projet dans `Taskfile.yml` (orchestration préfixée `rita:*`, tâches applicatives calquées sur `labstag/core`) :
  - `default` : affiche la liste des tâches (`task --list`).
  - `rita:env` : crée `.env` **uniquement s'il est absent** avec secrets aléatoires (`openssl rand -hex 32/16`), `serverVersion` MariaDB réel détecté (`docker exec lampy_mariadb mariadb -uroot -p"$MYSQL_ROOT_PASSWORD" -Nse 'SELECT VERSION()'`), `UID`/`GID` de l'hôte, `DOCKERCOMPOSEFILE=docker-compose-lampy.yml`. Ne régénère jamais un `.env` existant.
  - `rita:fix-permissions` : `mkdir -p apps/var/cache apps/var/sessions apps/var/log` puis `chmod -R 777 apps/var`.
  - `rita:composer-first` : installe `apps/vendor` avant le premier déploiement via conteneur jetable `docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -v "$PWD/apps":/var/www -w /var/www koromerzhin/php-apache:8.5.12-symfony composer install --no-interaction` (modèle `labstag:install-first`).
  - `rita:db-init` : vérifie que le conteneur `lampy_mariadb` tourne (sinon erreur claire « Démarrer la stack lampy d'abord »), lit `MYSQL_ROOT_PASSWORD` via `docker exec lampy_mariadb printenv MYSQL_ROOT_PASSWORD` (jamais stocké dans le dépôt), exécute `sed "s/__MYSQL_PASSWORD__/${MYSQL_PASSWORD}/g" database_init/01_rita.sql | docker exec -i lampy_mariadb mariadb -uroot -p"$ROOT_PW"`.
  - `rita:deploy` : `rita:env` + `rita:db-init` + `rita:fix-permissions` + build front (`rita:build-assets`) puis `set -a; . ./.env; set +a; task docker:stack:deploy STACK_NAME=rita COMPOSE_FILE=docker-compose-lampy.yml` (et `docker stack deploy --resolve-image always` pour forcer la prise en compte d'un nouveau code/config Swarm ; les bind-mounts rendant le code immédiatement présent, `--force` sur les services si nécessaire).
  - `rita:setup` (ou `rita:init` complet) : `rita:deploy` → attente du service `rita_www` actif (`rita:waiting`) → `rita:migrate` → `messenger:setup-transports` (via `symfony:console CMD="messenger:setup-transports"`) → première synchro initiale (`app:sync-due --missing-only`) lancée dans `www` (ou déjà dispatchée côté worker).
  - `rita:cmd-exec` : exécute `{{.CMD}}` dans le service `www` via `task: docker:stack:exec` avec `vars: { STACK_NAME: rita, SERVICE_NAME: www, INTERACTIVE: "false", COMMAND: "{{.CMD}}" }` (modèle `labstag:cmd-exec`). Si `docker:stack:exec` pose un souci de quoting sur une commande complexe, implémentation interne robuste via `docker ps -q --filter name=rita_www.` puis `docker exec <id> sh -lc '<cmd>'`.
  - `symfony:console` : lance `php bin/console {{.CMD}}` dans `www` via `rita:cmd-exec` (param `CMD`).
  - `composer:exec` : lance `composer {{.CMD}}` dans `www` via `rita:cmd-exec` ; `composer:install` → `task composer:exec CMD="install"`.
  - `rita:migrate` : `task symfony:console CMD="doctrine:migrations:migrate --no-interaction"`.
  - `rita:build-assets` : `npm ci && npm run build` exécutés sur l'hôte (Node 26 présent) → produit `apps/public/build`.
  - `rita:install` / `rita:update` : composer install (dans conteneur jetable si `vendor` absent, sinon dans `www`) + `rita:build-assets` + `rita:migrate` + `docker service update --force rita_messenger` (pour recharger le worker après un changement de code PHP monté en bind-mount — point clé : le bind-mount change les fichiers PHP tout de suite, mais les processus PHP CLI longs du worker gardent l'ancien code en mémoire jusqu'à `--time-limit` ou un `docker service update --force` !).
  - `bash:www` et `bash:messenger` : shell interactif (`INTERACTIVE: "true"`) dans le service correspondant ; `messenger:stats` → `php bin/console messenger:stats`.
  - `rita:status` : `docker stack services rita` ; `rita:logs` (`SERVICE=www|messenger|mercure` défaut `www`) : `docker service logs -f --tail 100 rita_{{.SERVICE}}` ; `rita:ls` : `docker stack ps rita --no-trunc` ; `rita:stop` (scale `rita_www` et `rita_messenger` à 0) / `rita:start` (`rita:deploy`) / `rita:restart` (`docker service update --force`) ; `rita:down` (`docker stack rm rita`, sans toucher à la base `rita_bdd` sauf `rita:drop-db` explicite).
  - `test` : lance les tests PHPUnit dans Docker (`php vendor/bin/phpunit` depuis `/var/www` — si `vendor/bin/phpunit` absent car `phpunit/phpunit` installé en dev et binaire `vendor/bin/phpunit` présent avec package `phpunit/phpunit` direct, sinon `php bin/phpunit` du bridge ; choisir `phpunit/phpunit` en `require-dev` → binaire standard `vendor/bin/phpunit` avec `apps/phpunit.xml.dist` configuré `bootstrap="tests/bootstrap.php"` sans symfony/phpunit-bridge obligatoire, ou les deux en require-dev sans `bin/phpunit` généré par Flex — retenir **`vendor/bin/phpunit`** qui existe toujours avec `phpunit/phpunit`) + lint YAML/Twig/container + `npx vue-tsc --noEmit` + `npm run build` sur l'hôte. Utilisée par release-it.

### PHP & Composer sans PHP sur l'hôte

- Avant le premier déploiement Swarm (ou hors ligne) : conteneur jetable `docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -v "$PWD/apps":/var/www -w /var/www koromerzhin/php-apache:8.5.12-symfony composer ...` (ou `php vendor/bin/phpunit`).
- Une fois `rita_www` déployé : tout passe par `task rita:cmd-exec CMD="..."` / `task symfony:console CMD="..."` / `task test` (qui exécute `php vendor/bin/phpunit` dans `www` via `docker exec`), comme `labstag/core`. Le `-u` non-root + `HOME=/tmp` évite des fichiers `vendor/` ou cache appartenant à `root` sur l'hôte.

### Gitflow et releases (`release-it`)

- Après validation explicite de cette conception par l'utilisateur :
  1. Création du dépôt GitHub **`koromerzhin/rita` en public** via `gh repo create koromerzhin/rita --public --source . --remote origin` (avec `--push` après premier commit, ou push initial après commit sur `main`).
  2. `git init -b main`, `.gitignore` (`.env`, `apps/vendor/`, `node_modules/`, `apps/public/build/`, `apps/var/`, `composer.phar`, `.phpunit.cache/`), `git submodule add https://github.com/koromerzhin/taskfiles.git taskfiles`.
  3. **Contenu du commit initial sur `main`** : squelette gitflow de base uniquement (`.gitignore`, `README.md`, sous-module `taskfiles/`, `.env.example`, `docs/` incluant cette conception). Ce commit initial est poussé sur `origin/main`, puis `develop` est créée depuis `main` et poussée sur `origin/develop`. L'application complète n'arrive sur `main` qu'au moment d'une release (merge de `release/*` puis tag `v*`) ; `develop` la reçoit au merge de la branche `feature/*` après accord.
  4. **Autorisations Git/GitHub exactes à la validation de ce document (décision utilisateur)** :
     - Autorisé sans nouvelle question dès l'approbation du cahier des charges : `git init -b main`, ajout du sous-module `taskfiles`, création du dépôt public `koromerzhin/rita` via `gh repo create`, commit initial squelette sur `main` et push de `main` et `develop`, création de `feature/init-rita` depuis `develop`, et **tout le développement + le déploiement local de test depuis `feature/init-rita`**.
     - Point d'arrêt obligatoire de fin de plan : une fois `feature/init-rita` terminée, testée et déployée localement depuis cette branche, **le plan s'arrête et demande l'accord explicite de l'utilisateur** avant tout merge vers `develop` ou `main`, tout push ultérieur, tout tag ou toute release (`release-it`).
- Convention stricte des branches : `main` (production/release taguée), `develop` (intégration), `feature/*`, `release/*`, `hotfix/*`. Pas d'outil `git-flow` requis (commandes `git` standard documentées dans `Taskfile.yml` et README).
- Règle d'or : **jamais de push, merge vers `main`/`develop`, création de release ou tag sans accord explicite de l'utilisateur** au moment de l'action (sauf le push initial de création du dépôt qu'il aura validé).
- `release-it` (configuré dans `.release-it.json` à la racine, inspiré de lampy adapté à Gitflow) :
  - `npm: { publish: false }`, `git: { requireBranch: "main", requireCleanWorkingDir: true, commit: true, commitMessage: "chore(release): v${version}", tag: true, tagName: "v${version}" }`, `github: { release: true, releaseName: "v${version}" }`.
  - `hooks` : `before:init: ["task test"]` (tests rapides), `after:bump: ["npx auto-changelog -p"]` (génère `CHANGELOG.md`, non commité automatiquement par git-commit de release-it sauf `git.commitFiles` configuré avec `["package.json", "package-lock.json", "CHANGELOG.md"]` — configurer `git.commitFiles` explicitement pour inclure `CHANGELOG.md` ; version unique suivie dans `package.json`).
  - Workflow release Gitflow avec release-it : branche `release/X.Y.Z` créée depuis `develop` ; `release-it --no-git.requireBranch` (ou `git.requireBranch` en regex `/^(main|release\/.*)$/` — release-it accepte une regex ou string ; utiliser une config autorisant `main` et `release/*` : tester la valeur regex JSON string de release-it à l'implémentation) depuis `release/X.Y.Z` bump la version et prépare les fichiers, merge `--no-ff` de `release/X.Y.Z` dans `main`, tag `vX.Y.Z` sur `main` (via `release-it` exécuté sur `main` après le merge de `release/*` dans `main`, ce qui est le plus simple et fiable avec `git.requireBranch: "main"` : la branche `release/X.Y.Z` prépare/changelog puis merge vers `main`, `release-it` crée commit bump + tag + GitHub Release sur `main`, puis `main` est fusionné `--no-ff` dans `develop` et `develop` mis à jour). Cette séquence simple est documentée dans README et automatisée partiellement via `release-it` sur `main` avec garde-fou de confirmation utilisateur.

## 10. Structure de fichiers attendue du projet

```text
rita/
├── .env.example
├── .gitignore
├── .gitmodules
├── .release-it.json
├── Taskfile.yml
├── docker-compose-lampy.yml          # stack Swarm (services www, messenger, mercure)
├── database_init/
│   └── 01_rita.sql                   # jeton __MYSQL_PASSWORD__, exécuté sur lampy_mariadb
├── conf/
│   ├── apache2/000-default.conf      # DocumentRoot /var/www/public + FallbackResource /index.php
│   ├── php.ini-production
│   └── supervisor/
│       ├── supervisord.conf          # non-root, chemins /tmp
│       └── conf.d/messenger.conf     # messenger:consume scheduler_rita async
├── docker/
│   └── start-messenger.sh            # attente DB + supervisord
├── package.json                      # Vue 3, Vite, TS, vue-tsc, release-it, auto-changelog
├── package-lock.json
├── vite.config.ts                    # root frontend -> outDir ../apps/public/build
├── tsconfig.json
├── README.md                         # install, config OAuth Google, GitHub PAT, Jellyfin, Gitflow, Task, releases
├── CHANGELOG.md
├── apps/                             # application Symfony 8 (montée dans /var/www)
│   ├── composer.json
│   ├── composer.lock
│   ├── symfony.lock
│   ├── phpunit.xml.dist
│   ├── bin/console
│   ├── config/
│   │   ├── bundles.php
│   │   ├── packages/ (doctrine.yaml, messenger.yaml, mercure.yaml, framework.yaml, cache.yaml, lock.yaml, monolog.yaml, twig.yaml…)
│   │   ├── routes.yaml               # chargement des attributs #[Route] (controllers)
│   │   └── services.yaml
│   ├── migrations/
│   │   └── Version….php
│   ├── public/
│   │   ├── index.php                 # + public/build/ généré par Vite
│   │   └── .htaccess                 # optionnel (FallbackResource déjà dans 000-default.conf)
│   ├── src/
│   │   ├── Kernel.php
│   │   ├── Controller/
│   │   │   ├── WidgetController.php  # /api/dashboard, /api/widgets/{id}, sync, sync-all
│   │   │   ├── SettingsController.php# /api/settings*, /api/integrations/status, proxies autocomplete/repos
│   │   │   ├── GoogleOAuthController.php # /auth/google/connect|callback|disconnect
│   │   │   └── SpaController.php     # fallback / et /reglages -> base.html.twig
│   │   ├── EventListener/CsrfHeaderListener.php # bloque Sec-Fetch-Site: cross-site sur non-GET /api et /auth
│   │   ├── Entity/                   # AppSetting, WidgetCache
│   │   ├── Repository/
│   │   ├── Security/SecretBox.php
│   │   ├── Settings/SettingsService.php
│   │   ├── Service/FrontendAssets.php
│   │   ├── Service/ErrorSanitizer.php # message court sans URL/query/token
│   │   ├── Google/GoogleTokenProvider.php # OAuth, refresh token, appels Gmail/Calendar authentifiés
│   │   ├── GitHub/GitHubClient.php
│   │   ├── Widget/
│   │   │   ├── WidgetConnectorInterface.php # static widgetId(): string + fetch(): array
│   │   │   ├── WidgetRegistry.php    # métadonnées 8 widgets + résolution connecteur par id
│   │   │   ├── SyncWidgetMessage.php # readonly message avec public string $widgetId
│   │   │   ├── SyncWidgetHandler.php
│   │   │   ├── WidgetPublisher.php   # Mercure Update public sur topic fixe
│   │   │   ├── Command/SyncDueCommand.php # app:sync-due --missing-only
│   │   │   └── Connector/
│   │   │       ├── GmailConnector.php
│   │   │       ├── CalendarConnector.php # + Nager.Date
│   │   │       ├── GitHubIssuesConnector.php
│   │   │       ├── GitHubActionsConnector.php
│   │   │       ├── WeatherConnector.php
│   │   │       ├── JellyfinConnector.php
│   │   │       ├── LibrariesIoConnector.php
│   │   │       └── FreeGamesConnector.php # GamerPower + CheapShark
│   │   └── Schedule/RitaScheduleProvider.php
│   ├── templates/
│   │   └── base.html.twig             # injecte assets Vite + data-theme initial
│   └── tests/
│       ├── bootstrap.php
│       └── Unit/ & Integration/      # tests PHPUnit (MockHttpClient, WebTestCase)
├── frontend/
│   ├── index.html
│   ├── main.ts
│   ├── App.vue
│   ├── router.ts
│   ├── api.ts                        # client fetch wrapper JSON
│   ├── mercure.ts                    # EventSource topic fixe -> refresh store
│   ├── styles.css                    # variables thème dark/light + layout grille
│   ├── types.ts                      # types TS partagés des payloads et settings
│   ├── stores/dashboard.ts           # état réactif simple (reactive() + fonctions, pas besoin de Pinia)
│   ├── components/                   # WidgetCard.vue + 8 cartes XxxWidget.vue
│   └── views/
│       ├── DashboardView.vue
│       └── SettingsView.vue          # sections par intégration + tableaux ordre/intervalle/thème
├── taskfiles/                        # sous-module koromerzhin/taskfiles (jamais modifié)
└── docs/
    └── superpowers/specs/2026-12-29-rita-design.md
```

## 11. Vérification et qualité

- **PHP / Symfony** :
  - Tests unitaires PHPUnit (`phpunit/phpunit` en `require-dev`) couvrant la logique non triviale : `SecretBox` (aller-retour chiffré, mauvaise clé refusée), `SettingsService` (un secret vide ou `"__KEEP__"` n'écrase pas l'ancien secret et jamais de secret en clair dans la sérialisation sortante), mapping des connecteurs via `Symfony\Component\HttpClient\MockHttpClient` avec vraies structures JSON de réponse (Gmail, Calendar, GitHub search/runs, Open-Meteo + WMO labels + EAQI, Jellyfin counts/sessions, Libraries.io + gestion quota, GamerPower + CheapShark incluant vérification que l'en-tête User-Agent est bien envoyé à CheapShark et `api_key` absente des messages d'erreur), logique OAuth `refresh_token` (conservation de l'ancien refresh token si non renvoyé, `invalid_grant` → message de reconnexion).
  - Commandes de lint Symfony : `php bin/console lint:container`, `lint:yaml config`, `lint:twig templates`.
- **Front** : `vue-tsc --noEmit` + `npm run build` sans erreur dans l'étape de build Docker et testables via tâche `task test`.
- **Vérifications d'intégration sur machine réelle après `task rita:init`** :
  - `docker stack services rita` : `www`, `messenger`, `mercure` à `1/1`.
  - `https://rita.traefik.me/api/dashboard` répond `200` en JSON.
  - Connexion `EventSource` sur `https://rita.traefik.me/.well-known/mercure?topic=...` reçoit bien les messages publiés lors d'un `POST /api/widgets/{id}/sync` (testé en réel avec `curl -N` sur l'URL HTTPS — ou http://interne si redirection — et vérification de bout en bout).
  - Cache MariaDB peuplé (`widget_cache` a une ligne par widget synchronisé).
  - Mode sombre actif par défaut ; changement de thème persisté après rechargement.

## 12. Pré-remplissage local, tests réels et étape guidée finale (décision utilisateur)

Après livraison et déploiement local depuis `feature/init-rita`, tous les réglages restent modifiables dans l'UI **Réglages** (aucune édition de fichier n'est requise par l'utilisateur).

### Ce que fait automatiquement l'implémenteur en fin de plan (pré-remplissage local uniquement)

- **Jamais de secret commité** dans git (ni dans les fixtures de tests, ni dans `.env` versionné — `.env` lui-même n'est pas versionné). Aucune lecture/écriture dans les dépôts `lampy` ou `taskfiles` hormis le sous-module.
- **GitHub** : récupère le token existant via `gh auth token` (scopes vérifiés `repo`, `read:org`, `workflow`) et l'enregistre via l'API de Rita dans la base MariaDB locale chiffrée (`PUT /api/settings` avec `github_token`).
- **Google OAuth client** : importe automatiquement le fichier JSON de type client **`web`** `/home/koromerzhin/Téléchargements/client_secret_135925006270-qqf4u96eivpsduhbvjamh0nsgnmdbjmk.apps.googleusercontent.com.json` via `POST /api/settings/google-client-json` (celui qui est de type `web`, contrairement aux deux autres fichiers de `Téléchargements` de type `installed` qui ne fonctionneraient pas avec l'URI HTTPS). Les `client_id`/`client_secret` sont chiffrés en base MariaDB locale. N'importe aucun autre fichier de credentials.
- **Tests réels exécutés sans intervention utilisateur** :
  - Synchro réelle réussie pour `github_issues` et `github_actions` (token GitHub pré-rempli).
  - Synchro réelle réussie pour `weather` (ville par défaut Paris, ou ville détectée/configurée), `calendar` uniquement pour la partie **jours fériés** (`googleConnected: false` attendu, pas d'erreur), et `free_games` (GamerPower + CheapShark).
  - Test technique Mercure vérifié de bout en bout (`EventSource`/`curl` reçoit le signal publié lors d'une synchro).

### Étape guidée où le plan fait une pause et attend l'utilisateur

Le plan **s'arrête sur cette pause guidée** (laissant l'application déployée et fonctionnelle sur `feature/init-rita`) pour que l'utilisateur fasse dans son navigateur / comptes personnels ce que seul lui peut faire :

1. **Google Cloud Console** : ajouter l'URI exacte **`https://rita.traefik.me/auth/google/callback`** aux « URI de redirection autorisées » du client OAuth Web `135925006270-qqf4u...` (l'URI est aussi affichée avec un bouton copier dans Réglages → section Google). Puis cliquer sur **« Connecter Google »** dans Réglages et valider l'écran de consentement Google (scopes `gmail.readonly` et `calendar.readonly` ; si le projet Google Cloud est en mode « Testing », l'adresse Gmail doit être dans les utilisateurs test — note d'aide affichée dans Réglages).
2. **Jellyfin** : saisir l'URL accessible depuis les conteneurs Docker (ex. URL LAN ou `http://host.docker.internal:8096` grâce à `extra_hosts: host-gateway`, ou domaine HTTPS du serveur) et une **clé API** créée dans Jellyfin (Tableau de bord → API Keys / Clés API), puis vérifier avec le bouton « Tester la connexion ».
3. **Libraries.io** (optionnel si l'utilisateur n'a pas de clé sous la main) : saisir la clé API gratuite et ajouter quelques packages via l'autocomplete ; l'implémenteur vérifie alors la synchro réelle si la clé est fournie pendant la pause.

Une fois que l'utilisateur indique avoir terminé ces actions (ou décide de s'arrêter là), l'implémenteur **vérifie en conditions réelles** les synchros Gmail, Agenda Google, Jellyfin (et Libraries.io si clé fournie) et confirme que le front se met à jour en direct via Mercure. Puis il rappelle le point d'arrêt Gitflow : aucun merge vers `develop`/`main` ni push ni release sans nouvel accord explicite.

## 13. Choix laissés au constructeur (implémenteur)

- Organisation précise en entités Doctrine ORM vs DBAL pour les deux petites tables `settings` / `widget_cache` (recommandation : entités ORM simples + Doctrine Migrations, cohérent avec IMM).
- Choix du store de verrou Symfony Lock (`semaphore` natif recommandé car non dépendant d'un fichier partagé, worker unique).
- Présentation CSS exacte, espacements, icônes SVG internes, et animations discrètes (thème sombre soigné demandé par l'utilisateur).
- Nommage interne des méthodes PHP et découpage des composants Vue à l'intérieur de la structure proposée.
