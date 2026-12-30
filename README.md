# Rita

Dashboard local (sans authentification) pour suivre en un seul écran :

- **Gmail** — messages non lus (lecture seule, lien direct vers Gmail)
- **Agenda Google** — événements du jour + jours fériés français (Nager.Date)
- **Calendrier** — vue complète (FullCalendar, jour/semaine/mois) avec événements Google + jours fériés
- **GitHub Issues / Pull Requests** — ce qui vous concerne (assigné, auteur, mentionné, review demandé), filtré sur vos dépôts et organisations
- **GitHub Actions** — dernier run des workflows, statut par dépôt
- **GitHub — dépôts** — nombre d'issues et de PR ouverts par dépôt
- **GitHub — releases, commits, sécurité** — releases, commits récents, advisories, alertes Dependabot / code scanning / secret scanning, tags & branches
- **GitHub — stars** — dépôts étoilés
- **Météo** — ville(s) sélectionnée(s) + qualité de l'air (Open-Meteo)
- **Jellyfin** — sessions en cours, dernier média par compte, compteurs, serveur
- **Libraries.io** — nouvelles versions de dépendances suivies
- **Jeux gratuits / promos** — giveaways PC (GamerPower) et promos Steam (CheapShark)
- **Steam** — bibliothèque, temps de jeu, succès, compte

Les données sont cachées dans **MariaDB** (base `rita_bdd`) pour limiter les appels API, et mises à jour automatiquement via **Mercure** (signal léger, re-fetch depuis le cache).

URL locale : `https://rita.traefik.me`

## Architecture

```
navigateur  <->  Traefik (rita.traefik.me)  <->  rita_www (Symfony + assets Vite)
                                              \->  rita-mercure (dunglas/mercure:v0.20)
rita_messenger (supervisor: messenger:consume scheduler_rita async)
   -> API externes (Gmail, Calendar, GitHub, Jellyfin, Libraries.io, Open-Meteo, Nager.Date, GamerPower, CheapShark, Steam)
   -> cache MariaDB rita_bdd (lampy_mariadb, serverlampy)
publication Mercure = signal uniquement {type, widget, syncedAt}
```

- Code Symfony dans `apps/` monté en bind-mount sur `rita_www` et `rita_messenger`.
- Hub Mercure **dédié** à Rita (le hub `lampy_mercure` v1.1.7 refuse l'anonyme et redirige en 308).
- Base `rita_bdd` + utilisateur `rita` créés explicitement (`task rita:db-init`) car l'initdb de lampy ne se relance pas sur un volume existant.
- Front Vue 3 + TypeScript + Vite, thème sombre par défaut (toggle clair/sombre).
- Vues personnalisables (tableau de bord, GitHub, Médias, Jeux, Calendrier, …) avec éditeur visuel (drag & drop, redimensionnement, ajout/suppression de cartes) et sauvegarde automatique.

## Prérequis

- Stack `lampy` démarrée (Docker Swarm actif, `lampy_mariadb`, `lampy_traefik`, réseaux overlay `proxylampy` et `serverlampy`).
- `go-task` (v3.x), Node 20+/npm (Node 26 testé), `openssl`.
- `gh` CLI optionnel (pré-remplissage du token GitHub).
- PHP/composer **non requis sur l'hôte** (tournent en conteneurs).

## Démarrage rapide

```bash
task rita:init
```

Étapes effectuées : création unique du `.env` (jamais régénéré), création de l'utilisateur `rita` et de la base `rita_bdd` sur `lampy_mariadb`, `composer install` via Docker, compilation du front (`npm ci && npm run build`), déploiement Swarm `rita`, attente, migrations, `messenger:setup-transports`, première synchronisation immédiate (`app:sync-due --sync`).

Puis ouvrir `https://rita.traefik.me`.

## Commandes principales

| Commande | Description |
|---|---|
| `task rita:init` | Initialisation complète + premier déploiement |
| `task rita:deploy` | (Ré)deployer la stack Swarm `rita` |
| `task rita:update` | composer install + build assets + cache:clear + redémarrage www/messenger |
| `task rita:status` | État des services `rita` |
| `task rita:logs SERVICE=messenger` | Logs d'un service |
| `task rita:stop` / `task rita:start` / `task rita:restart` | Cycle de vie |
| `task rita:down` | Supprimer la stack `rita` |
| `task rita:cmd-exec CMD="..."` | Exécuter une commande dans un conteneur |
| `task symfony:console CMD="..."` | Lancer `bin/console` |
| `task rita:migrate` | Appliquer les migrations Doctrine |
| `task test` | PHPUnit + lints + vue-tsc + build Vite |
| `task bash:www` / `task bash:messenger` | Shell dans un conteneur |

`taskfiles/` est un sous-module en lecture seule. Fichier compose utilisé : `docker-compose-lampy.yml` (modèle `labstag/core` : `apps/` bind-mounté, `www` Apache, `messenger` supervisor non-root, `mercure` dédié).

## Configuration (depuis l'UI Réglages)

Toute la configuration métier et les secrets se gèrent sur `https://rita.traefik.me/reglages`. Aucune connexion applicative (usage strictement local).

### Google OAuth

1. Créer ou réutiliser un client OAuth « Application Web » dans Google Cloud Console.
2. Ajouter l'URI de redirection autorisée exacte `https://rita.traefik.me/auth/google/callback`.
3. Activer **Gmail API** et **Google Calendar API**.
4. Importer le `client_secret.json` dans Réglages, cliquer « Connecter Google ».
   - Scopes lecture seule : `gmail.readonly`, `calendar.readonly`.
   - En mode Testing, ajouter votre adresse Gmail dans « Utilisateurs test ».

### GitHub

Créer un token personnel (classic : scopes `repo`, `read:org`, `workflow` pour les repos privés/orgs/Actions privés ; le token `gh auth token` local possède ces scopes). Deux filtres indépendants : `issuesRepoFilter` et `ciRepoFilter`. Périmètre strict : uniquement vos dépôts et organisations.

### Météo

Recherche de ville Open-Meteo (stockage lat/lon/timezone), qualité de l'air incluse. Plusieurs villes possibles (max 6).

### Jellyfin

Créer une clé API (Jellyfin → Tableau de bord → Clés API). URL accessible depuis Docker : `http://host.docker.internal:8096` (grâce à `extra_hosts: host-gateway` déjà configuré sur `www` et `messenger`), ou IP LAN / domaine HTTPS. Les images sont proxifiées par Rita (aucune clé dans les URLs navigateur). Compteurs affichables au choix (films, séries, épisodes, morceaux, collections).

### Libraries.io (optionnel)

Clé gratuite sur https://libraries.io/ (compte → API key). Ajouter des packages via l'autocomplete (ex. `npm` `vue`, `packagist` `symfony/framework-bundle`). Respect du quota (`X-RateLimit-Remaining`, statut partiel sans spammer).

### Steam (optionnel)

Clé API Steam (https://steamcommunity.com/dev/apikey) + SteamID64. Affiche la bibliothèque, le temps de jeu, les succès et les infos de compte.

### Calendrier

Pays des jours fériés (défaut `FR`), vue par défaut (mois/semaine/jour/liste), premier jour de la semaine. Configurables dans Réglages.

### Sécurité

- Aucune auth applicative : usage strictement local sur `rita.traefik.me`.
- Secrets chiffrés par libsodium, clé dérivée d'`APP_SECRET`. **Ne jamais régénérer `APP_SECRET`** du `.env` sinon il faut ressaisir les secrets dans l'UI.
- Protection `Sec-Fetch-Site: cross-site` sur les requêtes mutantes.
- En CLI local, `curl -k` si le certificat Traefik auto-signé n'est pas reconnu (dans le navigateur, accepter/installer le certificat comme sur lampy).

## Gitflow & Releases

Convention sans `git-flow` :

- `main` : releases taguées
- `develop` : intégration
- `feature/*` depuis `develop` (`git checkout develop && git pull && git checkout -b feature/ma-feature`)
- `release/*` et `hotfix/*` depuis `main`

Règles : jamais de merge/push direct sur `main` hors release/hotfix, jamais de push/merge/release sans accord de l'utilisateur.

Releases via `release-it` (config `.release-it.json`, `requireBranch: main`, `before:init: task test`) :

1. `git checkout -b release/X.Y.Z develop`
2. `npm version X.Y.Z --no-git-tag-version`
3. `npx auto-changelog -p`
4. commit `chore: préparation release X.Y.Z`
5. merge `--no-ff` dans `main`
6. sur `main` : `npx release-it` (commit bump final, tag `vX.Y.Z`, GitHub Release)
7. merger `main` dans `develop` (`git checkout develop && git merge --no-ff main`)
8. supprimer `release/X.Y.Z`

Toujours uniquement sur accord explicite de l'utilisateur.

## Dépannage

- Conteneur `messenger` en redémarrage : `task rita:logs SERVICE=messenger`.
- Droits `apps/var` : `task rita:fix-permissions`.
- Jellyfin `host.docker.internal` / timeout : vérifier URL et clé API.
- Erreur `invalid_grant` Google : bouton « Reconnecter ».
- `X-RateLimit` GitHub / `api_key` Libraries.io : vérifier les réglages et le quota.
- Cache Symfony stale après mise à jour : `task rita:cmd-exec CMD="rm -rf var/cache/prod"` puis `task rita:cmd-exec CMD="php bin/console cache:clear"`.

## Pourquoi un hub Mercure dédié ?

Des tests réels contre `lampy_mercure` (`dunglas/mercure:v1.1.7`) ont montré une souscription anonyme refusée (`401`), une redirection HTTP 308 vers `https://localhost` et un rejet systématique des JWT. Modifier `lampy_mercure` aurait exigé de toucher à la config de lampy et de risquer de casser d'autres projets. Un petit conteneur `dunglas/mercure:v0.20` dans la stack `rita` est isolé, testé et sous contrôle de Rita.