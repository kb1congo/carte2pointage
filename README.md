# Carte de Pointage

Application web mobile-first d'épargne numérique reposant sur des contrats appelés **cartes de pointage**. Le client crée une ou plusieurs cartes, verse régulièrement sur un compte marchand Mobile Money, suit sa progression dans une grille d'échéances, puis peut clôturer ou renouveler sa carte.

Projet porté par une société déclarée en République du Congo. Le MVP démarre avec **MTN MoMo** ; Airtel Money est prévu ensuite.

> **Statut du projet** : phase 1 (socle) terminée et validée par la CI GitHub Actions le 2026-12-27 sur le dépôt dédié `kb1congo/carte2pointage`. La phase 2 (cartes) est terminée et validée par la CI GitHub Actions le 2026-12-27 : domaine pur des échéances/devis/frais/imputation/renouvellement, entités et migrations (`card_settings`, `terms_versions`, `cards`, `installments`, `card_renewals`), API des cartes et des CGU, écrans EasyAdmin « Paramètres des cartes » et « CGU », commande de fixtures de développement. La phase 3 (paiements MTN MoMo) est terminée et validée par la CI GitHub Actions le 2026-12-30 : provider MTN (`PAYMENT_DRIVER`), initiation idempotente, webhook vérifié et dédupliqué, réconciliation programmée, imputation D-038, grand livre immuable, quarantaine des anomalies, écrans EasyAdmin en lecture seule — **104 tests PHPUnit / 648 assertions** à la livraison (117 tests / 673 assertions après l'audit de conformité MTN et les tests sandbox réels, D-047/D-048). La sous-phase 3.7 (branchement réel MTN) est validée le 2027-01-01 : audit de conformité (D-047), **tests sandbox réels 3.A→3.E réussis** (D-048 : jeton, `requesttopay`, statut, réconciliation, imputation, grand livre, invariants ; correction du rejet WAF du `#` dans le message de paiement), **CI GitHub Actions validée** (exécution `53135585928` sur `9aa488b`). Prochaine étape : phase 4 (client PWA) ; la checklist production MTN (confirmation XAF MTN Congo, callback HTTPS public, plages IP callbacks, credentials de production) reste à compléter avant toute activation de la production.

## Objectifs

- Permettre à un client de créer et suivre plusieurs cartes d'épargne indépendantes.
- Collecter les versements via Mobile Money avec un compte marchand central.
- Calculer automatiquement les échéances et le montant minimum à verser.
- Suivre chaque franc versé dans un grand livre financier.
- Notifier le client et automatiser les retraits à la clôture.
- Fournir un back-office simple et auditable.

## Fonctionnalités

### MVP

- Inscription, vérification OTP SMS à l'inscription, connexion.
- Création de cartes : 1 semaine, 1 mois, 3 mois, 6 mois ou 1 an ; fréquences journalière, hebdomadaire ou mensuelle selon la durée.
- Calcul des échéances et grille de suivi.
- Paiement MTN MoMo par demande de paiement sur le téléphone du client.
- Webhook, réconciliation et imputation automatique des paiements.
- Grand livre et historique.
- Notifications web.
- Clôture, rupture, renouvellement et décaissement MTN automatique.
- Back-office administrateur avec journal d'audit.
- PWA mobile-first en français.

### Version ultérieure

- Airtel Money.
- Paiement manuel avec référence en complément de la demande de paiement.
- Rappels SMS et réinitialisation de mot de passe par OTP SMS.
- Exports comptables et supervision avancée.

## Règles essentielles

- Les montants sont en **XAF entiers**.
- Un paiement confirmé s'impute d'abord sur l'échéance impayée la plus ancienne, puis sur les échéances futures.
- Le trop-perçu au-delà de la dernière échéance devient un solde crédit de la carte, sans frais, reporté en cas de renouvellement.
- Frais de clôture :
  - carte initiale, date de fin atteinte et toutes échéances payées : **3 %** ;
  - carte initiale, sinon : **3,5 %** ;
  - carte renouvelée, date de fin atteinte et toutes échéances payées : **0 %** ;
  - carte renouvelée, sinon : **3,5 %**.
- Les frais sont arrondis au franc supérieur ; l'assiette inclut le solde reporté d'un renouvellement (hors solde crédit).
- Le renouvellement conserve durée et fréquence ; nouvel objectif = solde reporté + objectif initial.
- Dates calculées en calendrier réel sur `Africa/Brazzaville` : mois calendaires, fin de mois ramenée au dernier jour, semaines incomplètes gérées, première échéance en fin de période, dernière échéance à la date de fin (D-036).
- Objectif minimum 1 000 XAF (1 semaine) ou 5 000 XAF (durée supérieure), minimums configurables ; toutes les échéances ont le même montant fixe `ceil(objectif demandé / N)`, l'objectif final ajusté est affiché et accepté explicitement ; 10 cartes ouvertes non complètes maximum, configurable (D-037).
- Minimum d'un paiement = reste dû de l'échéance impayée la plus ancienne ; une échéance future peut être partiellement alimentée ; statuts `pending`, `partial`, `paid` ; une carte `complete` refuse tout nouveau paiement (D-038).
- Statuts de carte `active`, `complete`, `dormant`, `closed`, `renewed` ; la dormance se mesure depuis le dernier paiement confirmé ou la date de création ; une carte complète ne devient jamais dormante ; clôture immédiate à la demande (D-039).
- Renouvellement : carte complète et date de fin atteinte ; la nouvelle carte démarre à la date effective, avec les mêmes durée/fréquence et le même montant d'échéance ; nouvel objectif = solde reporté + objectif de référence ; solde crédit reporté séparément (D-040).
- CGU versionnées immuables ; création et renouvellement exigent l'acceptation de la version courante (D-041).
- Après 1 an sans versement confirmé, une carte non complète passe en dormant ; elle reste ouverte et un rappel mensuel est envoyé.
- Le numéro de téléphone est verrouillé après inscription ; seul l'admin peut le modifier, avec audit.
- Au MVP, la réinitialisation de mot de passe est une action administrateur auditée.

## Stack

- **Backend** : Symfony 7.4 LTS, PHP 8.4.
- **Base de données** : PostgreSQL 17.
- **Asynchrone** : Symfony Messenger + Redis 7.
- **Frontend client** : React + Vite + TypeScript, PWA.
- **Administration** : EasyAdmin.
- **Serveur web** : Nginx.
- **Environnement** : Docker Compose.
- **Tests** : PHPUnit (backend), Vitest (frontend).

## Structure du dépôt

```text
carte2pointage/
  AGENTS.md
  README.md
  compose.yaml            # orchestration Docker locale
  .env.example
  .github/
    workflows/
      ci.yml                # CI GitHub Actions (backend + frontend)
  docs/
    CAHIER_DES_CHARGES.md
    ARCHITECTURE.md
    DECISIONS.md
    PROGRESSION.md
  backend/                # Symfony : API, admin EasyAdmin, OTP SMS, migrations, tests
  frontend/               # React + Vite + TypeScript (squelette phase 1)
  infra/
    docker/
      php/
      nginx/
      postgres/
```

Le workflow CI est dans `.github/workflows/ci.yml` du dépôt Git dédié `kb1congo/carte2pointage` (déclenché sur `backend/**`, `frontend/**` et `.github/workflows/**`).

## Documentation

- [Cahier des charges](docs/CAHIER_DES_CHARGES.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Décisions](docs/DECISIONS.md)
- [Progression](docs/PROGRESSION.md)
- [Guide agents](AGENTS.md)

## Installation locale

### Prérequis

- Docker Engine avec Docker Compose v2 ;
- Git ;
- Node.js 24 uniquement si le frontend est lancé hors conteneur.

### Démarrage

Depuis la racine `carte2pointage/` :

```bash
cp .env.example .env
# Modifier les secrets dans .env (APP_SECRET, JWT_SECRET d'au moins 32 octets) ;
# si POSTGRES_PASSWORD est modifié, reporter le même mot de passe dans DATABASE_URL.
docker compose up -d --build postgres redis php frontend nginx
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console app:seed-dev
docker compose up -d
```

La première commande démarre les services applicatifs sans `worker`/`scheduler` (car `vendor/` n'existe pas encore sur un dépôt neuf) ; le second `docker compose up -d` les démarre une fois les dépendances installées. Sur une copie déjà installée, `docker compose up -d --build` suffit. `composer install` installe aussi les assets EasyAdmin via les auto-scripts. `app:seed-dev` crée les paramètres par défaut s'ils manquent et publie la fixture de développement de la version `v1` des CGU ; la commande est refusée en production (le texte définitif de `v1` doit être validé avant mise en production, D-041).

Le conteneur `scheduler` consomme les messages planifiés (réconciliation des paiements en attente toutes les 5 minutes, D-046) ; les commandes `app:payments:reconcile` et `app:payments:check-invariants` permettent un diagnostic manuel (D-045, D-046).

En développement et en test, `PAYMENT_DRIVER=fake` simule MTN MoMo sans aucun paiement réel. En production, `PAYMENT_DRIVER=mtn`, `MTN_MOMO_ENV=production`, `MTN_MOMO_TARGET_ENVIRONMENT=mtncongo` (valeur pays imposée par la doc MTN, `sandbox` interdit) et `MTN_MOMO_CURRENCY=XAF` sont obligatoires — ces quatre garde-fous sont vérifiés au démarrage du service (D-042, D-047). Les credentials (`MTN_MOMO_BASE_URL`, `MTN_MOMO_SUBSCRIPTION_KEY`, `MTN_MOMO_API_USER`, `MTN_MOMO_API_KEY`, `MTN_MOMO_CALLBACK_URL`) se renseignent en variables d'environnement uniquement (`.env` à la racine, ignoré par Git), jamais dans Git ni dans la CI (D-042). URLs officielles : `https://sandbox.momodeveloper.mtn.com` en sandbox, `https://proxy.momoapi.mtn.com` en production. La sandbox n'accepte que la devise **EUR** (`MTN_MOMO_CURRENCY=EUR` en test local uniquement ; XAF y serait refusé en `INVALID_CURRENCY`), la production exige la devise du pays (D-047). Avant la mise en production, les endpoints, en-têtes, statuts et codes d'erreur MTN ont été confrontés à la documentation officielle le 2027-01-01 (D-047) ; l'acceptation de XAF par MTN Congo reste à confirmer ; le callback MTN doit pointer sur `https://votre-domaine/api/webhooks/mtn` (HTTPS, port 443, hôte déclaré auprès de MTN), éventuellement via un tunnel en local.

Création du premier administrateur (commande interactive) :

```bash
docker compose exec php php bin/console app:create-admin
```

Accès locaux :

- Frontend client : `http://localhost:8080`
- API : `http://localhost:8080/api`
- Santé API : `http://localhost:8080/api/health` et `/api/health/database`
- CGU courantes (public) : `GET http://localhost:8080/api/terms/current`
- Cartes (JWT `Bearer`) : `POST /api/cards/quote`, `POST/GET /api/cards`, `GET /api/cards/{id}`, `GET /api/cards/{id}/installments`, `GET /api/cards/{id}/renewal-quote`
- Paiements (JWT `Bearer`) : `POST /api/cards/{id}/payments` (avec en-tête `Idempotency-Key` optionnel), `GET /api/payments/{id}`
- Webhook MTN (public) : `POST /api/webhooks/mtn`
- Administration : `http://localhost:8080/admin` (connexion avec le téléphone et le mot de passe de l'administrateur créé ; écrans « Paramètres des cartes » et « CGU » en phase 2 ; écrans en lecture seule « Paiements », « Événements webhook » et « Anomalies de paiement » en phase 3)

Comptes de test en développement : aucun compte par défaut. Créer un client via `POST /api/auth/register` puis vérifier l'OTP (le code est journalisé dans les logs du conteneur `php` avec `SMS_DRIVER=log`) ou créer un admin via `app:create-admin`.

### Variables utiles

- `APP_ENV`, `APP_DEBUG`, `APP_SECRET` (valeurs transmises aux conteneurs par `.env`)
- `HTTP_PORT` (port HTTP local exposé par Nginx, `8080` par défaut)
- `JWT_SECRET` (au moins 32 octets pour HS256), `JWT_TTL` (durée du jeton en secondes)
- `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD`, `DATABASE_URL` (garder le mot de passe cohérent avec `DATABASE_URL`)
- `MESSENGER_TRANSPORT_DSN`, `REDIS_URL`
- `SMS_DRIVER=log|mtn`, `MTN_SMS_API_URL`, `MTN_SMS_API_KEY`, `MTN_SMS_SENDER_ID`
- `PAYMENT_DRIVER=fake|mtn` (simulation en dev/test, MTN en production), `MTN_MOMO_ENV=sandbox|production`, `MTN_MOMO_BASE_URL` (sandbox : `https://sandbox.momodeveloper.mtn.com`, production : `https://proxy.momoapi.mtn.com`), `MTN_MOMO_SUBSCRIPTION_KEY`, `MTN_MOMO_API_USER`, `MTN_MOMO_API_KEY`, `MTN_MOMO_CALLBACK_URL` (HTTPS, hôte déclaré auprès de MTN ; vide en local), `MTN_MOMO_TARGET_ENVIRONMENT=sandbox|mtncongo`, `MTN_MOMO_CURRENCY=XAF` (EUR sandbox uniquement), `PAYMENT_INTENT_TTL_SECONDS` (900), `PAYMENT_RECONCILE_AFTER_SECONDS` (60)
- `DEFAULT_URI` (défini dans `backend/.env` et `backend/.env.test` pour la génération d'URL Symfony)

En développement, `SMS_DRIVER=log` journalise les SMS (dont le code OTP) sans appel externe. En production, `SMS_DRIVER=mtn` est obligatoire ; l'envoi réel via `MtnSmsSender` sera validé avec les credentials MTN SMS avant la mise en production.

`PAYMENT_DRIVER=fake` (développement et tests) simule MTN MoMo sans aucun paiement réel : les demandes sont acceptées et les statuts pilotés. En production, `PAYMENT_DRIVER=mtn`, `MTN_MOMO_ENV=production`, `MTN_MOMO_TARGET_ENVIRONMENT=mtncongo` et `MTN_MOMO_CURRENCY=XAF` sont obligatoires (contrôlés par `ConfiguredPaymentProvider`, D-047) ; les credentials MTN ne sont renseignés qu'en variables d'environnement, jamais dans Git ni dans la CI (D-042). Pour tester la sandbox MTN en local (validation réelle effectuée le 2027-01-01, D-048), utiliser `PAYMENT_DRIVER=mtn`, `MTN_MOMO_ENV=sandbox`, `MTN_MOMO_BASE_URL=https://sandbox.momodeveloper.mtn.com`, `MTN_MOMO_TARGET_ENVIRONMENT=sandbox` et `MTN_MOMO_CURRENCY=EUR` dans le `.env` local ignoré par Git ; la production n'est jamais activée automatiquement.

### Tests backend

La base de test `carte_pointage_test` est créée automatiquement au premier démarrage d'un volume PostgreSQL neuf (script `infra/docker/postgres/init-test-db.sh`). Si le volume existait déjà :

```bash
docker compose exec postgres createdb -U carte carte_pointage_test
```

Lancer PHPUnit dans le conteneur :

```bash
docker compose exec php ./vendor/bin/phpunit
```

`backend/tests/bootstrap.php` force `APP_ENV=test` et dérive automatiquement la base `carte_pointage_test` depuis la `DATABASE_URL` du conteneur (ajout du suffixe `_test`). Les tests réinitialisent le schéma PostgreSQL complet puis recréent les tables à partir du mapping Doctrine ; la suite complète compte 117 tests et 673 assertions (domaine pur, API cartes/CGU, administration, paiements MTN : provider, initiation, webhook, réconciliation, grand livre, garde-fous de production), validée par la CI GitHub Actions.

### Frontend

Dans le conteneur (démarrage avec `docker compose up -d`) :

```bash
docker compose exec frontend npm test
docker compose exec frontend npm run build
```

Hors conteneur, avec Node.js 24 :

```bash
cd frontend
npm install
npm run dev
npm test
npm run build
```

Le serveur Vite proxifie `/api` et `/admin` vers `http://localhost:8080` (`VITE_PROXY_TARGET` pour changer de cible).

### Webhooks MTN en local

La sandbox MTN doit pouvoir joindre l'application locale. `MTN_MOMO_CALLBACK_URL` reste **vide en local** : `X-Callback-Url` est facultatif selon la doc MTN, et la réconciliation des paiements (toutes les 5 minutes) garantit la confirmation même sans callback. En staging/production, un tunnel ou le domaine réel expose `POST /api/webhooks/mtn` en **HTTPS (port 443)**, avec un hôte identique à celui déclaré auprès de MTN lors de la création de l'API user (sinon `INVALID_CALLBACK_URL_HOST`, D-047). La sandbox a été validée sans callback le 2027-01-01 (D-048) : la confirmation passe par la réconciliation. Le callback HTTPS public, la liste blanche IP et les plages IP des callbacks restent à configurer avec MTN avant la mise en production.
