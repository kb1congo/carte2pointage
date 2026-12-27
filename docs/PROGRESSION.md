# Progression — Carte de Pointage

> Ce document permet de reprendre le travail sans perte de contexte.
> Il doit être mis à jour après chaque phase et avant la fin de chaque session.

## État actuel

- **Dernière mise à jour** : 2026-12-27
- **Phase courante** : Phase 1 — Socle terminée (dépôt Git dédié `kb1congo/carte2pointage`, CI GitHub Actions validée le 2026-12-27)
- **Statut** : socle Docker, backend Symfony 7.4/PHP 8.4 et frontend React/Vite/TS opérationnels et vérifiés en local ; base PostgreSQL migrée ; tests PHPUnit (11 tests, 59 assertions) et Vitest (1 test) au vert en local et en CI.
- **Prochaine action** : démarrer la phase 2 (Cartes) par les règles métier pures et testables (échéances, frais, imputation, renouvellement) avant les entités et l'API.

## Phases

| Phase | Statut | Dates | Notes |
|---|---|---|---|
| 0. Cadrage | Terminée (documentation) | 2026-12-26 | Cahier des charges, architecture et décisions rédigés |
| 1. Socle | Terminée (CI validée le 2026-12-27) | 2026-12-26 | Docker, Symfony, PostgreSQL, Redis, auth JWT, OTP SMS journal, EasyAdmin, React/Vite, tests, CI |
| 2. Cartes | À faire | — | Création, échéances, grille, frais, renouvellement |
| 3. Paiements | À faire | — | MTN Collections, webhook, réconciliation, imputation, grand livre |
| 4. Client PWA | À faire | — | React PWA, tableau de bord, grille, notifications |
| 5. Clôture | À faire | — | Retrait, renouvellement, MTN Disbursements |
| 6. Admin | À faire | — | EasyAdmin, audit, actions manuelles |
| 7. Durcissement | À faire | — | Sécurité, tests, sauvegardes, supervision, pilote |

## Fait

### Phase 0 — Cadrage

- Analyse du besoin et accompagnement fonctionnel.
- Définition du modèle de cartes, échéances, paiements, frais et renouvellement.
- Validation des règles financières principales.
- Choix de la stack : Symfony + React + PostgreSQL + Redis + Docker.
- Rédaction de `README.md`, `AGENTS.md` et des documents `docs/` (`CAHIER_DES_CHARGES.md`, `ARCHITECTURE.md`, `DECISIONS.md`, `PROGRESSION.md`).

### Phase 1 — Socle

- `compose.yaml` à la racine et Dockerfiles dans `infra/docker/` : `nginx`, `php` (PHP 8.4-FPM avec `intl`, `opcache`, `pcntl`, `pdo_pgsql`, `pgsql`, `redis`, Composer), `worker`, `scheduler`, `frontend`, `postgres`, `redis`.
- Script `infra/docker/postgres/init-test-db.sh` pour créer la base `carte_pointage_test` sur volume neuf ; volume nommé `backend_var` pour les performances sur montage Windows.
- Backend Symfony 7.4.27 dans `backend/` :
  - entités `users`, `phone_verifications`, `audit_logs` et migration `Version20261226000000` validée (`doctrine:schema:validate` OK) ;
  - authentification API par JWT HS256 (`firebase/php-jwt`) : `POST /api/auth/register`, `/verify-otp`, `/resend-otp`, `/login`, `/logout`, `GET /api/me` ;
  - OTP SMS à l'inscription via `SmsSenderInterface` : `ConfiguredSmsSender`, `LogSmsSender` (`SMS_DRIVER=log`, code OTP visible dans les logs du conteneur `php`), `MtnSmsSender` (`SMS_DRIVER=mtn`, obligatoire en production) ;
  - normalisation téléphone, limitation de débit par limiteur Symfony (registre, vérification OTP, renvoi OTP, connexion), hachage Argon2id, journal d'audit ;
  - back-office EasyAdmin : tableau de bord, gestion des utilisateurs, sécurité par téléphone + mot de passe, protection CSRF ; commande interactive `app:create-admin` ;
  - endpoints de santé `/api/health` et `/api/health/database` ;
  - tests fonctionnels PHPUnit : 11 tests, 59 assertions, tous verts sur PostgreSQL `carte_pointage_test`.
- Frontend React + Vite + TypeScript dans `frontend/` : squelette sans écrans d'authentification définitifs (D-027), proxy Vite `/api` et `/admin`, test de fumée Vitest ; `npm run build` et `npm test` réussis ; `npm audit` sans vulnérabilité.
- Workflow CI `.github/workflows/ci.yml` du dépôt dédié `kb1congo/carte2pointage` : backend (PHP 8.4, PostgreSQL 17, Redis 7, migrations, PHPUnit) et frontend (Node 24, `npm ci`, build, Vitest), filtre `backend/**`, `frontend/**` et `.github/workflows/**` (D-035).
- Validation locale : stack démarrée, `/api/health`, `/api/health/database`, frontend `http://localhost:8080`, `/admin` (connexion et CRUD utilisateurs), parcours inscription → OTP → connexion → `/api/me` → déconnexion vérifiés.

## En cours

- Aucun développement en cours. Phase 1 clôturée le 2026-12-27 : dépôt Git dédié lié et CI GitHub Actions verte ; la phase 2 peut démarrer.

## Prochaines actions

1. Phase 2 — Cartes : trancher les règles métier restantes (calendrier des échéances, objectif minimum, paiements partiels, statuts/dormance, périmètre du renouvellement, CGU), puis isoler les règles pures (calcul des échéances selon durée/fréquence, minimum arrondi au franc supérieur, frais 3 %/3,5 %/0 %, imputation des paiements, renouvellement) avec tests unitaires sans HTTP ni base.
2. Ajouter les entités et migrations des cartes, échéances et paiements, puis l'API client correspondante.
3. Phase 3 — Paiements : obtenir les credentials MTN MoMo et la procédure de tunnel webhook, puis implémenter la demande de paiement, le webhook et la réconciliation.

## Blocages et points ouverts

- **MTN MoMo** : credentials réels et tunnel webhook à mettre en place avant la phase 3.
- **MTN SMS** : credentials réelles à configurer avant la mise en production (`SMS_DRIVER=mtn` obligatoire en production) ; l'envoi réel `MtnSmsSender` devra être testé à ce moment.
- **CGU** : contenu et versions initiales à rédiger en phase 2/4 (D-032).
- **Production** : fournisseur VPS, outil de supervision et rétention des sauvegardes à préciser avant la phase 7 (D-033).

## Journal

### 2026-12-26 — Phase 0 : cadrage et documentation

- Définition complète du concept de carte de pointage.
- Validation des durées, fréquences, arrondis, imputation, solde crédit, frais et renouvellement.
- Validation de la stack Symfony + React + PostgreSQL.
- Création de la documentation initiale du projet.
- Aucun fichier de code créé.

### 2026-12-26 — Phase 1 : démarrage du socle (point 1)

- Application du choix 1 : `compose.yaml` placé à la racine, Dockerfiles dans `infra/docker/`.
- Création de `infra/docker/php/Dockerfile`, `infra/docker/php/php.ini`, `infra/docker/nginx/Dockerfile`, `infra/docker/nginx/default.conf`.
- Création de `.env.example`, `.gitignore` et `.dockerignore`.
- Préparation des services Docker : `nginx`, `php`, `worker`, `scheduler`, `frontend`, `postgres`, `redis`.
- Aucun code applicatif Symfony ou React encore créé ; services non démarrés faute de Docker actif.
- Décision ajoutée : D-023 (Compose à la racine).

### 2026-12-26 — Phase 1 : socle livré et validé localement

- Choix 2 à 5 tranchés : D-024 (JWT navigateur), D-025 (SMS journal en dev, MTN en prod), D-026 (CI racine filtrée), D-027 (frontend squelette).
- D-022 tranchée par D-028 à D-034 (frais arrondis au franc supérieur, solde reporté dans l'assiette, réinitialisation admin, premier admin par commande, CGU versionnées, production VPS + sauvegardes chiffrées + supervision, décaissements MTN en échec définitif).
- Image PHP 8.4 reconstruite avec extensions `intl`, `opcache`, `pcntl`, `pdo_pgsql`, `pgsql`, `redis` ; volume `backend_var` appliqué ; cache Symfony nettoyé et base PostgreSQL migrée.
- Backend Symfony : entités, migration, auth JWT, OTP SMS, rate limiting, audit, EasyAdmin, commande `app:create-admin`, endpoints de santé.
- Tests PHPUnit : 11 tests, 59 assertions, tous verts (correctifs : `framework.test`, mapping/index Doctrine, menu EasyAdmin, cache de limiteur dédié aux tests, bootstrap d'environnement de test).
- Frontend React/Vite/TS : build TypeScript/Vite et test Vitest verts ; dépendances de test mises à jour (Vitest 5, jsdom 31) sans vulnérabilité `npm audit`.
- Workflow GitHub Actions créé pour backend et frontend.
- Documentation mise à jour : `README.md`, `AGENTS.md`, `docs/ARCHITECTURE.md`, `docs/CAHIER_DES_CHARGES.md`, `docs/DECISIONS.md`, `docs/PROGRESSION.md`.
- Reste : confirmer la CI après commit/push ; démarrer la phase 2.

### 2026-12-27 — Revue documentaire avant phase 2

- Documentation réalignée sur l'état réel du socle :
  - `docs/ARCHITECTURE.md` : arborescence effective de `backend/` et `frontend/`, dossiers futurs signalés comme prévus, routes API actuelles distinguées des routes planifiées, description exacte des services Docker et volumes, état réel de `MtnSmsSender`, bilan des tests de phase 1.
  - `README.md` : commandes d'installation vérifiées, variables utiles (dont cohérence `POSTGRES_PASSWORD`/`DATABASE_URL`, `HTTP_PORT`, `DEFAULT_URI`), commande PHPUnit simplifiée via `tests/bootstrap.php`, accès admin et assets EasyAdmin.
  - `AGENTS.md` : commande PHPUnit simplifiée et précisions sur le bootstrap de test et la dernière validation.
  - `docs/CAHIER_DES_CHARGES.md` : rappel des CGU versionnées/archivées (D-032) et de la création du premier admin par commande (D-031).
- Aucun changement de code fonctionnel ; aucun nouveau blocage.

### 2026-12-27 — Dépôt Git dédié et validation CI

- Initialisation du dépôt Git autonome `carte2pointage` sur `main` et liaison au remote `https://github.com/kb1congo/carte2pointage.git` (commit initial `053d2e6`).
- Workflow CI déplacé de `/mnt/d/Projets/.github/workflows/carte2pointage-ci.yml` vers `.github/workflows/ci.yml` ; chemins et répertoires adaptés au dépôt dédié.
- Premier passage CI : frontend vert, backend en échec sur `JWT_SECRET` trop court (28 octets) avec `firebase/php-jwt` v7. Secret JWT de test allongé dans le workflow et `backend/.env.test` aligné (commit `0d57fe8`).
- Second passage CI vert (`run 52140430862`) : backend (11 tests, 59 assertions) et frontend (build TypeScript/Vite + 1 test Vitest) réussis — https://github.com/kb1congo/carte2pointage/actions/runs/52140430862.
- Dépôt parent nettoyé : `/carte2pointage/` ajouté à `/mnt/d/Projets/.git/info/exclude` et ancien workflow supprimé après déplacement.
- Documentation mise à jour : D-035 ajoutée, D-026 marquée remplacée, README, AGENTS et ARCHITECTURE alignés.

## Modèle de mise à jour

À chaque fin de session ou phase, ajouter :

```text
### AAAA-MM-JJ — Phase X : titre
- Ce qui a été fait :
- Ce qui reste :
- Décisions ajoutées ou modifiées :
- Blocages :
```
