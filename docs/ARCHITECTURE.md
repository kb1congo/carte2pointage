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
- **Cards** : cartes, création, clôture, renouvellement, statuts (`active`, `complete`, `dormant`, `closed`, `renewed`).
- **Terms** : versions des CGU, version courante, archivage des acceptations (D-041).
- **Schedule** : génération des échéances, dates en calendrier réel, montants, arrondis.
- **Payments** : intentions de paiement, MTN Collections, webhooks, réconciliation.
- **Ledger** : comptes et écritures en partie double.
- **Withdrawals** : calcul des frais, retraits, MTN Disbursements, relances.
- **Notifications** : notifications internes, Web Push, rappels d'échéance.
- **Admin** : back-office, actions manuelles, audit.

Les règles pures (calcul d'échéances, frais, imputation, renouvellement) sont isolées dans `src/Domain/Card/` et testables sans HTTP ni base de données (`ScheduleCalculator`, `CardQuoteCalculator`, `FeeCalculator`, `AllocationCalculator`, `RenewalCalculator`).

## 5. Flux principaux

### 5.1 Création d'une carte

1. Le client authentifié demande un devis (`POST /api/cards/quote`) avec durée, fréquence et objectif demandé ; le serveur lit les paramètres `card_settings`, vérifie la combinaison durée/fréquence et calcule `N`, la liste des dates, `installment_amount = ceil(objectif / N)`, `base_target_amount = installment_amount × N`, l'objectif final ajusté (`target_amount`) et le minimum applicable. Un objectif inférieur au minimum est refusé (`422 BELOW_MINIMUM`) avec le minimum et, à titre indicatif, l'offre calculée sur le minimum.
2. La création (`POST /api/cards`) exige la version courante des CGU (`terms_version` + `accept_terms: true`), l'acceptation explicite de l'objectif final (`accept_adjusted_target: true`) et le montant accepté (`accepted_target_amount`).
3. Le serveur valide l'objectif demandé par rapport au minimum applicable (1 000 XAF pour 1 semaine, 5 000 XAF au-delà) et le plafond `max_open_incomplete_cards` de cartes ouvertes non complètes (`active` ou `dormant`), dans la transaction. Il recalcule le devis avec les paramètres courants ; en cas d'écart entre `accepted_target_amount` et le recalcul, ou de changement de paramètres, il refuse et renvoie la nouvelle offre.
4. Le service Schedule calcule les dates en date locale `Africa/Brazzaville` (calendrier réel, D-036) et applique le montant fixe à toutes les échéances.
5. Une carte est créée avec `requested_target_amount`, `installment_count`, `installment_amount`, `base_target_amount`, `carried_amount` (0 pour une carte initiale), `target_amount = base_target_amount + carried_amount`, `terms_version_id`, `accepted_at` (UTC) et le statut initial `active`.
6. Les échéances (`pending`, `partial`, `paid`) sont créées dans la même transaction SQL, chacune avec `amount_due = installment_amount`.

### 5.2 Paiement MTN (option A)

1. Le client initie un paiement depuis la carte ; une carte `complete` refuse toute nouvelle demande. Le montant doit être supérieur ou égal au reste dû de l'échéance impayée la plus ancienne (D-038).
2. L'API crée un `payment_intent` avec une référence externe unique.
3. Le service MTN appelle Collections pour demander le paiement.
4. Le client valide sur son téléphone.
5. MTN appelle le webhook.
6. Le handler vérifie et journalise l'événement, puis, dans une transaction avec verrouillage/mise à jour conditionnelle :
   - marque l'intention/paiement confirmé (`pending → confirmed`, transition unique) et enregistre la date locale du dernier paiement confirmé ;
   - impute le montant sur les échéances dans l'ordre et met à jour leurs statuts `pending`/`partial`/`paid` ;
   - verse le surplus éventuel au solde crédit de la carte ;
   - passe la carte `complete` si toutes les échéances sont intégralement soldées, sinon réactive une carte `dormant` en `active` ;
   - écrit les mouvements de grand livre.
7. Si aucun webhook n'arrive, un job de réconciliation interroge MTN et passe par le même service de confirmation idempotent.
8. Toute opération est idempotente : contraintes d'unicité sur l'identifiant de transaction fournisseur, la référence externe de l'intention et l'identifiant d'événement webhook ; un événement ou paiement déjà traité renvoie le résultat existant sans nouvel effet. Une confirmation incohérente (montant ou carte) est mise en anomalie/quarantaine sans crédit automatique.

### 5.3 Clôture et retrait

1. Le client demande la clôture ; la carte passe au statut `closed`, terminal (D-039).
2. Le service Fees calcule l'épargne (`somme(amount_paid) + carried_amount`), le solde crédit, les frais (D-012, D-028, D-029) et le net.
3. Une demande de retrait est créée.
4. Le worker appelle MTN Disbursements.
5. Le statut est suivi par webhook et/ou polling.
6. En cas d'échec : nouvelle tentative automatique puis traitement manuel admin.
7. Le grand livre enregistre les écritures de frais, de sortie et de paiement.

### 5.4 Renouvellement

- **Phase 2** : calcul de devis via le domaine pur `RenewalCalculator`, table `card_renewals` et `GET /api/cards/{id}/renewal-quote`.
- **Phase 5** : exécution via `POST /api/cards/{id}/renew`.

Conditions : statut `complete`, `end_date` atteinte (`date_locale_aujourd_hui >= end_date`), carte ni `closed` ni `renewed`, acceptation de la version courante des CGU (D-038, D-040, D-041). Le plafond des cartes ouvertes non complètes s'applique à la nouvelle carte `active` ; les minimums ne bloquent pas le renouvellement.

1. Le client accepte la version courante des CGU pour la nouvelle carte.
2. Dans une seule transaction :
   - la carte précédente passe au statut `renewed` (terminal) ;
   - les frais sont calculés sur l'assiette `somme(amount_paid) + carried_amount`, solde crédit exclu (D-012, D-028, D-029) : 3 % pour une carte initiale, 0 % pour une carte renouvelée ;
   - `carried_new = assiette - frais` devient le solde reporté ; `credit_new = credit_old` est transféré dans le champ distinct `credit_balance` de la nouvelle carte et `credit_old` devient 0, sans imputation ni frais ;
   - une nouvelle carte est créée avec `start_date` = date effective du renouvellement, le même couple durée/fréquence, `base_target_amount = base_old` (inchangé, multiple de `N`), `installment_amount` inchangé, `requested_target_amount = NULL`, `carried_amount = carried_new` et `target_amount = carried_new + base_old` ;
   - les nouvelles échéances portent sur `base_old`, et non sur le solde reporté ;
   - à la clôture ultérieure : `assiette = somme(amount_paid) + carried_amount` ; `montant restitué = (assiette - frais) + credit_balance` ;
   - `card_renewals` relie l'ancienne et la nouvelle carte et conserve objectif de référence, solde reporté, solde crédit reporté, frais et date effective.
3. Aucun décaissement MTN n'est déclenché. Un renouvellement tardif ne crée pas rétroactivement des retards.

## 6. Grand livre

- Comptes principaux : client, épargne de carte, solde crédit, frais plateforme, encaissement MTN, décaissement MTN.
- Chaque paiement, frais, report ou remboursement génère des écritures équilibrées.
- Les écritures sont immuables ; une correction se fait par écriture inverse tracée.
- Les soldes affichés peuvent être dérivés ou mis en cache à partir des écritures.
- Montants en `BIGINT` XAF.
- Verrous et transactions SQL pour éviter les doubles imputations.

## 7. Modèle de données principal

Les dates métier sont stockées en `DATE` (date locale `Africa/Brazzaville`) ; les horodatages techniques en UTC (D-036).

### `users`
Identité, téléphone, mot de passe haché, téléphone vérifié, statut, dates.

### `phone_verifications`
Code OTP haché, expiration, tentatives, date de validation.

### `terms_versions`
- `version` unique (par exemple `v1`)
- `content`
- `content_hash` (SHA-256 du contenu, calculé par le serveur)
- `effective_at` (UTC)
- `created_at` (UTC), `created_by` éventuel

Table immuable : une version publiée n'est jamais modifiée ni supprimée ; toute modification crée une nouvelle version publiée immédiatement (pas de brouillon en MVP). L'immuabilité est assurée côté applicatif (Doctrine/EasyAdmin) et par un trigger PostgreSQL (`trg_terms_versions_immutable`, migration `Version20261227000001`). Version courante = `effective_at` le plus récent tel que `effective_at <= maintenant` (UTC), départagée par `id` décroissant en cas d'égalité (D-041).

### `card_settings`
Ligne unique (`id = 1`) initialisée par migration : `minimum_weekly_amount` (1 000), `minimum_long_amount` (5 000), `max_open_incomplete_cards` (10), `updated_at`, `updated_by_id`. Éditable dans EasyAdmin en modification seule (pas de création ni suppression), avec validation d'entiers strictement positifs et journal d'audit ; les changements ne s'appliquent qu'aux nouvelles demandes et créations (D-037).

### `cards`
- `user_id`
- `origin` : initiale ou renouvellement
- `parent_card_id`
- `duration_type`
- `frequency`
- `requested_target_amount` (objectif demandé ; `NULL` pour une carte renouvelée)
- `installment_count` (`N`)
- `installment_amount` (montant fixe par échéance)
- `base_target_amount` (`installment_amount × N`)
- `carried_amount` (solde reporté)
- `target_amount` (objectif final = `base_target_amount + carried_amount`)
- `credit_balance` (solde crédit, hors objectif et hors frais)
- `start_date`, `end_date` (`DATE` en date locale Africa/Brazzaville)
- `status` : `active`, `complete`, `dormant`, `closed`, `renewed`
- `terms_version_id`, `accepted_at` (UTC)
- `last_confirmed_payment_at` (référence de dormance ; à défaut `created_at` ; pour une carte renouvelée, sa propre date de création), `dormant_at`

Invariants : `target_amount = base_target_amount + carried_amount`, `base_target_amount = installment_amount × installment_count`, somme des `amount_due` des échéances = `base_target_amount`. Le montant à financer par les échéances est `base_target_amount = target_amount - carried_amount`. `credit_balance` reste distinct de `carried_amount` et hors assiette des frais.

### `installments`
Carte, numéro d'ordre, date d'échéance (`DATE` locale), montant dû, montant payé, statut (`pending`, `partial`, `paid`).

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
Carte d'origine, nouvelle carte, objectif initial de référence, solde reporté, solde crédit reporté, frais, date effective du renouvellement.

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
- `GET /api/terms/current` (version courante des CGU, D-041)
- `POST /api/auth/register`
- `POST /api/auth/verify-otp`
- `POST /api/auth/resend-otp`
- `POST /api/auth/login`
- `POST /api/auth/logout` (réponse 204 ; le client supprime son jeton local)

Routes client authentifiées :

- `GET /api/me` (phase 1)
- `GET /api/cards` (phase 2, cartes de l'utilisateur connecté)
- `POST /api/cards/quote` (phase 2, devis : `N`, dates d'échéance, `installment_amount`, objectif final ajusté, écart, minimum applicable ; `422 BELOW_MINIMUM` sous le minimum)
- `POST /api/cards` (phase 2, exige `terms_version` courante, `accept_terms: true`, `accept_adjusted_target: true` et `accepted_target_amount`, D-037, D-041)
- `GET /api/cards/{id}` (phase 2, carte de l'utilisateur connecté)
- `GET /api/cards/{id}/installments` (phase 2, échéances de la carte)
- `GET /api/cards/{id}/renewal-quote` (phase 2, devis de renouvellement, D-040 ; `422 RENEWAL_NOT_ELIGIBLE` si les conditions ne sont pas remplies)

Les erreurs métier des cartes renvoient un code stable dans le champ `code` (`BELOW_MINIMUM`, `TARGET_NOT_ACCEPTED`, `TARGET_CHANGED`, `TERMS_NOT_ACCEPTED`, `TERMS_VERSION_CHANGED`, `TERMS_VERSION_UNAVAILABLE`, `CARD_LIMIT_REACHED`, `RENEWAL_NOT_ELIGIBLE`).

Routes client prévues pour les phases suivantes :

- `POST /api/cards/{id}/payments` (phase 3)
- `GET /api/payments/{id}` (phase 3)
- `POST /api/cards/{id}/close` (phase 5)
- `POST /api/cards/{id}/renew` (phase 5, exige la version courante des CGU)
- `GET /api/notifications`

Webhook prévu :

- `POST /api/webhooks/mtn`

Back-office : EasyAdmin sur `/admin` (tableau de bord et gestion des utilisateurs en phase 1 ; en phase 2, « Paramètres des cartes » en modification seule avec audit et « CGU » en création de nouvelles versions uniquement, sans édition ni suppression ; les autres écrans arrivent avec les phases métier).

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
          CardController.php
          HealthController.php
          TermsController.php
        Admin/
          AdminSecurityController.php
          CardSettingsCrudController.php
          DashboardController.php
          TermsVersionCrudController.php
          UserCrudController.php
      Domain/
        Card/
          AllocationCalculator.php
          AllocationLine.php
          AllocationResult.php
          CardDate.php
          CardOrigin.php
          CardQuoteCalculator.php
          CardScheduleRules.php
          CardStatus.php
          ClosureCalculation.php
          FeeCalculation.php
          FeeCalculator.php
          InstallmentSnapshot.php
          InstallmentStatus.php
          InvalidCardRuleException.php
          QuoteCalculation.php
          RenewalCalculator.php
          RenewalEligibility.php
          RenewalQuote.php
          Schedule.php
          ScheduleCalculator.php
      Entity/
        User.php
        PhoneVerification.php
        AuditLog.php
        CardSettings.php
        TermsVersion.php
        Card.php
        Installment.php
        CardRenewal.php
      Repository/
        UserRepository.php
        PhoneVerificationRepository.php
        AuditLogRepository.php
        CardSettingsRepository.php
        TermsVersionRepository.php
        CardRepository.php
        InstallmentRepository.php
        CardRenewalRepository.php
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
        Card/
          CardService.php
          CardSettingsProvider.php
        Dev/
          DevDataSeeder.php
        Terms/
          TermsService.php
      Provider/
        Sms/
          SmsSenderInterface.php
          LogSmsSender.php
          MtnSmsSender.php
          ConfiguredSmsSender.php
      Command/
        CreateAdminCommand.php
        SeedDevDataCommand.php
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
      Version20261227000000.php
      Version20261227000001.php
    templates/
      base.html.twig
      admin/dashboard.html.twig
    tests/
      bootstrap.php
      Support/
        ApiTestCase.php
        RecordingSmsSender.php
      Unit/
        Domain/
          Card/
            AllocationCalculatorTest.php
            CardQuoteCalculatorTest.php
            FeeCalculatorTest.php
            RenewalCalculatorTest.php
            ScheduleCalculatorTest.php
      Functional/
        AdminCardTest.php
        AdminTest.php
        AuthTest.php
        CardTest.php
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

Le domaine pur des cartes (`Domain/Card/`) et les services associés (`Service/Card`, `Service/Terms`, `Service/Dev`) sont en place depuis la phase 2. Les dossiers prévus `Service/Payment`, `Service/Ledger`, `Service/Withdrawal`, `Service/Notification`, `Provider/Mtn`, `Message/`, `MessageHandler/` et `tests/Integration` seront créés avec les phases 3 à 6 ; côté frontend, les dossiers `features/`, `components/` et `lib/` seront ajoutés en phase 4.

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
- Validé par la CI GitHub Actions le 2026-12-27 : PHPUnit sur PostgreSQL (`carte_pointage_test`) compte 62 tests / 346 assertions — 41 tests unitaires du domaine des cartes (échéances, devis, frais, imputation, renouvellement), 7 tests fonctionnels cartes/CGU, 3 tests fonctionnels d'administration et 11 tests de la phase 1 (inscription/OTP/connexion JWT, rôles, `/api/me`, limitation de débit, sécurité admin, CSRF, santé). `tests/bootstrap.php` force `APP_ENV=test` et dérive la base `_test` depuis `DATABASE_URL` ; `ApiTestCase` réinitialise le schéma PostgreSQL complet avant de recréer les tables depuis le mapping Doctrine. Vitest couvre un test de fumée et `npm run build` vérifie TypeScript/Vite. La CI GitHub Actions exécute migrations, PHPUnit, build et tests (D-035) ; l'audit des dépendances sera renforcé en phase 7.

## 14. Cible de production

Cible retenue (D-033) : VPS avec Docker Compose, Nginx/TLS, PostgreSQL, Redis, workers, scheduler, sauvegardes PostgreSQL chiffrées avec restauration testée et supervision. Les outils et le fournisseur précis seront choisis en phase 7.
