# Architecture — Carte de Pointage

> Ce document décrit **comment le système est construit**. Les règles fonctionnelles sont dans [`CAHIER_DES_CHARGES.md`](CAHIER_DES_CHARGES.md), l'historique des choix dans [`DECISIONS.md`](DECISIONS.md).

## 1. Objectifs d'architecture

- Traiter correctement l'argent : montants entiers, écritures traçables, idempotence, transactions.
- Rester simple à comprendre et à maintenir par un développeur seul.
- Fonctionner en local dans Docker pendant le développement.
- Permettre une mise en production simple plus tard (VPS ou plateforme managée).
- Séparer clairement le domaine financier de la couche HTTP et de l'interface.
- Préparer l'ajout d'Airtel Money et du paiement manuel avec référence.

## 2. Vue d'ensemble

Architecture retenue : **monolithe modulaire**, pas de microservices.

```text
┌─────────────────────┐       ┌─────────────────────┐
│  Client React PWA   │       │  Admin EasyAdmin    │
└──────────┬──────────┘       └──────────┬──────────┘
           │                             │
           └──────────┬──────────────────┘
                      │ HTTPS
                 ┌────▼────┐
                 │  Nginx  │
                 └────┬────┘
                      │
        ┌─────────────▼─────────────┐
        │   Symfony API + Admin     │
        │                           │
        │  Auth / Users / Cards     │
        │  Schedule / Payments      │
        │  Ledger / Withdrawals     │
        │  Notifications / Audit    │
        └─────┬──────────┬──────────┘
              │          │
      ┌───────▼───┐  ┌───▼──────────┐
      │ PostgreSQL│  │ Redis        │
      └───────────┘  │ + Messenger  │
                     └───┬──────────┘
                         │
                 ┌───────▼────────┐
                 │ Worker / Cron  │
                 │ réconciliation │
                 │ notifications  │
                 │ décaissements  │
                 └───────┬────────┘
                         │
          ┌──────────────┼──────────────┐
          │              │              │
    ┌─────▼─────┐  ┌─────▼─────┐  ┌─────▼─────┐
    │ MTN MoMo  │  │ MTN SMS   │  │ Web Push  │
    │ Collections│ │           │  │ PWA       │
    │ Disburse. │  └───────────┘  └───────────┘
    └───────────┘
```

En production, Node.js ne tourne pas : React est compilé en fichiers statiques servis par Nginx. Node.js n'est utilisé qu'en développement/compilation du frontend.

## 3. Stack technique

| Couche | Choix | Rôle |
|---|---|---|
| Backend | Symfony 7.4 LTS, PHP 8.4 | API REST, domaine métier, admin |
| Base de données | PostgreSQL | Données métier, grand livre, audit |
| Asynchrone | Symfony Messenger + Redis | Webhooks, réconciliation, notifications, décaissements |
| Frontend client | React + Vite + TypeScript | PWA mobile-first en français |
| Back-office | EasyAdmin | Administration simplifiée |
| Serveur web | Nginx | Reverse proxy, static, TLS |
| Conteneurs | Docker Compose | Développement local, cible de production |
| Tests | PHPUnit, Vitest, Playwright | Règles financières, API, parcours |

## 4. Modules métier

Le code Symfony est organisé par domaine fonctionnel :

- **Auth** : inscription, OTP SMS, connexion, sessions, rôles.
- **Users** : profil, numéro verrouillé, statut.
- **Cards** : cartes, création, clôture, renouvellement.
- **Schedule** : génération des échéances, dates, montants, arrondis.
- **Payments** : intentions de paiement, MTN Collections, webhooks, réconciliation.
- **Ledger** : comptes et écritures en partie double.
- **Withdrawals** : calcul des frais, retraits, MTN Disbursements, relances.
- **Notifications** : notifications internes, Web Push, rappels d'échéance.
- **Admin** : back-office, actions manuelles, audit.

Les règles pures (calcul d'échéances, frais, imputation, renouvellement) doivent être des services testables sans HTTP ni base de données.

## 5. Flux principaux

### 5.1 Création d'une carte

1. Le client choisit durée, fréquence et objectif.
2. Le service Schedule calcule le nombre d'échéances et les montants.
3. Une carte est créée avec `objectif`, `solde_reporté` (0 pour une carte initiale) et `montant_à_financer = objectif - solde_reporté`.
4. Les échéances sont créées dans la même transaction SQL.
5. La version des conditions acceptées est enregistrée avec la date d'acceptation.

### 5.2 Paiement MTN (option A)

1. Le client initie un paiement depuis la carte.
2. L'API crée un `payment_intent` avec une référence externe unique.
3. Le service MTN appelle Collections pour demander le paiement.
4. Le client valide sur son téléphone.
5. MTN appelle le webhook.
6. Le handler vérifie et journalise l'événement, puis, dans une transaction :
   - marque l'intention/paiement confirmé ;
   - impute le montant sur les échéances impayées les plus anciennes ;
   - verse le surplus éventuel au solde crédit de la carte ;
   - écrit les mouvements de grand livre ;
   - met à jour les statuts.
7. Si aucun webhook n'arrive, un job de réconciliation interroge MTN et applique la même logique.
8. Toute opération est idempotente : identifiant MTN unique et événement déjà traité détecté.

### 5.3 Clôture et retrait

1. Le client demande la clôture.
2. Le service Fees calcule l'épargne, le solde crédit, les frais et le net.
3. Une demande de retrait est créée.
4. Le worker appelle MTN Disbursements.
5. Le statut est suivi par webhook et/ou polling.
6. En cas d'échec : nouvelle tentative automatique puis traitement manuel admin.
7. Le grand livre enregistre les écritures de frais, de sortie et de paiement.

### 5.4 Renouvellement

1. Le client renouvelle une carte complète arrivée à terme.
2. Dans une seule transaction :
   - la carte précédente est clôturée ;
   - les frais sont calculés ;
   - le solde net et le solde crédit sont reportés ;
   - une nouvelle carte est créée avec le même couple durée/fréquence et `objectif = solde_reporté + objectif initial` ;
   - les nouvelles échéances portent sur l'objectif initial.
3. Aucun décaissement MTN n'est déclenché.

## 6. Grand livre

- Comptes principaux : client, épargne de carte, solde crédit, frais plateforme, encaissement MTN, décaissement MTN.
- Chaque paiement, frais, report ou remboursement génère des écritures équilibrées.
- Les écritures sont immuables ; une correction se fait par écriture inverse tracée.
- Les soldes affichés peuvent être dérivés ou mis en cache à partir des écritures.
- Montants en `BIGINT` XAF.
- Verrous et transactions SQL pour éviter les doubles imputations.

## 7. Modèle de données principal

### `users`
Identité, téléphone, mot de passe haché, téléphone vérifié, statut, dates.

### `phone_verifications`
Code OTP haché, expiration, tentatives, date de validation.

### `cards`
- `user_id`
- `origin` : initiale ou renouvellement
- `parent_card_id`
- `duration_type`
- `frequency`
- `target_amount` (objectif total)
- `carried_amount` (solde reporté)
- `start_date`, `end_date`
- `status` : active, complète, clôturée, renouvelée, dormante
- `terms_version`, `accepted_at`
- `is_dormant`, `dormant_at`

Le montant à financer par les échéances est `target_amount - carried_amount`.

### `installments`
Carte, numéro d'ordre, date d'échéance, montant dû, montant payé, statut.

### `payment_intents`
Carte, montant, référence externe unique, statut, expiration.

### `payments`
Utilisateur, carte, opérateur, identifiant de transaction fournisseur, montant, statut, date de paiement, payload brut.

### `payment_allocations`
Lien paiement → échéance avec montant imputé.

### `ledger_accounts` / `ledger_entries`
Comptes et écritures équilibrées, références vers l'objet source.

### `withdrawals`
Carte, montant brut, frais, montant net, opérateur, transaction fournisseur, statut, statut de relance.

### `card_renewals`
Carte d'origine, nouvelle carte, solde reporté, solde crédit reporté.

### `notifications`
Utilisateur, type, payload, lu/non lu, envoyé le.

### `webhook_events`
Fournisseur, identifiant d'événement, payload, statut de traitement, idempotence.

### `audit_logs`
Acteur, action, entité, valeurs avant/après, IP, user-agent, date.

## 8. API principale

L'API est sans état : les routes protégées attendent l'en-tête `Authorization: Bearer <JWT>`. Le jeton est signé HS256 (secret `JWT_SECRET`, durée `JWT_TTL`) et stocké côté navigateur dans `localStorage` (D-024).

Routes publiques :

- `GET /api/health`, `GET /api/health/database`
- `POST /api/auth/register`
- `POST /api/auth/verify-otp`
- `POST /api/auth/resend-otp`
- `POST /api/auth/login`
- `POST /api/auth/logout` (réponse 204 ; le client supprime son jeton local)

Routes client authentifiées :

- `GET /api/me` (disponible en phase 1)

Routes client prévues pour les phases suivantes :

- `GET /api/cards`
- `POST /api/cards`
- `GET /api/cards/{id}`
- `GET /api/cards/{id}/installments`
- `POST /api/cards/{id}/payments`
- `GET /api/payments/{id}`
- `POST /api/cards/{id}/close`
- `POST /api/cards/{id}/renew`
- `GET /api/notifications`

Webhook prévu :

- `POST /api/webhooks/mtn`

Back-office : EasyAdmin sur `/admin` (tableau de bord et gestion des utilisateurs en phase 1 ; les autres écrans arrivent avec les phases métier).

## 9. Fournisseurs de paiement

Une interface commune `PaymentProvider` isole le domaine des opérateurs :

- `requestCollection(...)` : demander un paiement ;
- `getCollectionStatus(...)` : vérifier un paiement ;
- `disburse(...)` : envoyer un retrait ;
- `getDisbursementStatus(...)` : vérifier un retrait ;
- `verifyWebhook(...)` : vérifier un événement entrant.

Implémentations prévues :

- `MtnMomoProvider` au MVP ;
- `AirtelMoneyProvider` en V2 ;
- paiement manuel avec référence en complément en V2.

Pour les SMS, une interface `SmsSenderInterface` est en place : `LogSmsSender` journalise les messages, y compris le code OTP, en développement (`SMS_DRIVER=log`) ; `MtnSmsSender` appelle l'API HTTP MTN SMS (`SMS_DRIVER=mtn`) sans modifier le code appelant (D-025). L'envoi réel MTN reste à valider avec les credentials et le format définitif de l'API en phase 3/production ; en production, `SMS_DRIVER=mtn` est obligatoire.

## 10. Sécurité

- Hachage Argon2id, OTP hachés (HMAC) et à expiration courte (10 minutes, 5 tentatives par code).
- API sans état par JWT `Bearer` (D-024) ; jeton stocké dans `localStorage` côté navigateur. Risque XSS accepté explicitement ; mitigations attendues : CSP stricte, échappement systématique, durée de vie limitée. Le back-office EasyAdmin conserve une session par cookie `HttpOnly`, `Secure`, `SameSite` et protection CSRF.
- Rôles et voters Symfony ; séparation client/admin.
- Limitation de débit sur inscription, connexion, envoi et vérification OTP (rate limiter Symfony).
- Webhooks : vérification, idempotence, journalisation, réconciliation par polling.
- Secrets en variables d'environnement, jamais dans Git.
- Sauvegardes PostgreSQL chiffrées, restauration testée.
- Audit des actions sensibles (`audit_logs`).
- Dépendances surveillées avec `composer audit` et `npm audit`.
- En production, `SMS_DRIVER=mtn` est imposé par la configuration applicative.

## 11. Organisation des dossiers

```text
carte2pointage/
  AGENTS.md
  README.md
  compose.yaml
  .env.example
  .gitignore
  .dockerignore
  docs/
    CAHIER_DES_CHARGES.md
    ARCHITECTURE.md
    DECISIONS.md
    PROGRESSION.md
  backend/
    src/
      Controller/
        Api/
          AbstractApiController.php
          AuthController.php
          HealthController.php
        Admin/
          AdminSecurityController.php
          DashboardController.php
          UserCrudController.php
      Entity/
        User.php
        PhoneVerification.php
        AuditLog.php
      Repository/
        UserRepository.php
        PhoneVerificationRepository.php
        AuditLogRepository.php
      Dto/
        LoginRequest.php
        RegisterRequest.php
        ResendOtpRequest.php
        VerifyOtpRequest.php
      Exception/
        ApiException.php
      EventListener/
        ApiExceptionSubscriber.php
      Security/
        JwtTokenService.php
        JwtAuthenticator.php
      Service/
        Auth/
          AuthService.php
          OtpService.php
          PhoneNormalizer.php
          AuthRateLimiter.php
        Audit/
          AuditLogger.php
      Provider/
        Sms/
          SmsSenderInterface.php
          LogSmsSender.php
          MtnSmsSender.php
          ConfiguredSmsSender.php
      Command/
        CreateAdminCommand.php
      Schedule.php
      Kernel.php
    config/
      packages/
        cache.yaml
        csrf.yaml
        doctrine.yaml
        doctrine_migrations.yaml
        framework.yaml
        messenger.yaml
        rate_limiter.yaml
        routing.yaml
        security.yaml
        translation.yaml
        twig.yaml
        validator.yaml
      routes/
      routes.yaml
      services.yaml
      services_test.yaml
    migrations/
      Version20261226000000.php
    templates/
      base.html.twig
      admin/dashboard.html.twig
    tests/
      bootstrap.php
      Support/
        ApiTestCase.php
        RecordingSmsSender.php
      Functional/
        AdminTest.php
        AuthTest.php
        HealthTest.php
    public/
      index.php
    composer.json
    composer.lock
    phpunit.dist.xml
  frontend/
    src/
      app/
        App.tsx
        App.test.tsx
      styles/
        main.css
      test/
        setup.ts
      main.tsx
    index.html
    vite.config.ts
    tsconfig.json
    package.json
    package-lock.json
  infra/
    docker/
      php/
        Dockerfile
        php.ini
      nginx/
        Dockerfile
        default.conf
      postgres/
        init-test-db.sh
```

Les dossiers de domaine prévus (`Domain/`, `Service/Payment`, `Service/Ledger`, `Service/Withdrawal`, `Service/Notification`, `Provider/Mtn`, `Message/`, `MessageHandler/`, `tests/Unit`, `tests/Integration`) seront créés avec les phases 2 à 6 ; côté frontend, les dossiers `features/`, `components/` et `lib/` seront ajoutés en phase 4.

Le workflow CI est placé à la racine du dépôt Git dédié `carte2pointage`, dans `.github/workflows/ci.yml`, avec un filtre de chemins `backend/**`, `frontend/**` et `.github/workflows/**` (D-035, qui remplace D-026).

## 12. Environnement local

Le fichier `compose.yaml` est placé à la racine du projet ; les Dockerfiles et configurations des conteneurs restent dans `infra/docker/`. `docker compose up` s'exécute donc depuis la racine de `carte2pointage/`.

Services Docker Compose définis dans `compose.yaml` :

- `nginx` : point d'entrée HTTP local (port `HTTP_PORT`, `8080` par défaut) ; sert `/api` et `/admin` via PHP-FPM et proxifie le reste vers Vite en développement ;
- `php` : PHP-FPM Symfony (image PHP 8.4 avec `intl`, `opcache`, `pcntl`, `pdo_pgsql`, `pgsql`, `redis` et Composer), code monté depuis `backend/`, volume nommé `backend_var` pour `var/` ;
- `postgres` : PostgreSQL 17, volume `postgres_data`, script d'init `infra/docker/postgres/init-test-db.sh` créant `${POSTGRES_DB}_test` sur volume neuf ;
- `redis` : Redis 7 (cache, files Messenger, verrous), volume `redis_data` ;
- `worker` : consommation Messenger (`async`) ;
- `scheduler` : consommation des tâches planifiées (`scheduler_default`) ;
- `frontend` : serveur Vite en développement, dépendances dans le volume `frontend_node_modules` et proxy `/api`/`/admin` vers `http://nginx` (`VITE_PROXY_TARGET`). Non utilisé en production : le build React sera servi en statique par Nginx.

Sur un dépôt neuf, `vendor/` absent impose `docker compose exec php composer install` avant de démarrer `worker` et `scheduler` (voir `README.md`). Les assets EasyAdmin (`public/bundles/easyadmin`) sont installés par les auto-scripts Composer.

Pour recevoir les webhooks MTN en local, un tunnel (`cloudflared` ou `ngrok`) exposera l'endpoint du backend à la sandbox.

## 13. Tests et qualité

- Tests unitaires des règles financières : échéances, arrondis, frais, imputation, renouvellement.
- Tests d'intégration : transactions PostgreSQL, idempotence des webhooks, concurrence.
- Tests fonctionnels API : auth, cartes, paiements, clôture.
- Tests frontend : composants et parcours critiques.
- En phase 1 (réalisé localement) : PHPUnit sur PostgreSQL (`carte_pointage_test`) couvre l'inscription/OTP/connexion JWT, les rôles et l'accès à `/api/me`, la limitation de débit, la sécurité admin et le CSRF, ainsi que les endpoints de santé — 11 tests, 59 assertions. `tests/bootstrap.php` force `APP_ENV=test` et dérive la base `_test` depuis `DATABASE_URL` ; Vitest couvre un test de fumée et `npm run build` vérifie TypeScript/Vite. La CI GitHub Actions exécute migrations, PHPUnit, build et tests (D-035) ; l'audit des dépendances sera renforcé en phase 7.

## 14. Cible de production

Cible retenue (D-033) : VPS avec Docker Compose, Nginx/TLS, PostgreSQL, Redis, workers, scheduler, sauvegardes PostgreSQL chiffrées avec restauration testée et supervision. Les outils et le fournisseur précis seront choisis en phase 7.
