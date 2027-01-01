# Progression — Carte de Pointage

> Ce document permet de reprendre le travail sans perte de contexte.
> Il doit être mis à jour après chaque phase et avant la fin de chaque session.

## État actuel

- **Dernière mise à jour** : 2027-01-01
- **Phase courante** : Phase 3 terminée ; sous-phase 3.7 (branchement réel MTN) — tests sandbox réels 3.A→3.E validés le 2027-01-01 (D-048)
- **Statut** : phases 1 et 2 terminées et validées par la CI GitHub Actions le 2026-12-27 ; phase 3 terminée et validée par la CI GitHub Actions le 2026-12-30 (exécution `52699966521` sur `aa9ad1c`) ; sous-phase 3.7 : audit de conformité MTN du 2027-01-01 (D-047) et corrections C1→C5 + C7 validées par la CI (`53098659124` sur `2887c9e`), puis **tests sandbox réels 3.A→3.E validés le 2027-01-01** (D-048 : rejet WAF du `#` corrigé, flux paiement → réconciliation → imputation → grand livre → invariants confirmé en sandbox) — **117 tests PHPUnit / 673 assertions**, `lint:container` et `doctrine:schema:validate` OK, frontend inchangé (1 test Vitest, build OK), **CI GitHub Actions validée le 2027-01-01** (exécution `53135585928` sur `9aa488b`).
- **Prochaine action** : préparer la checklist production MTN (XAF MTN Congo, callback HTTPS public, plages IP callbacks) puis phase 4 (client PWA) et validation du contenu des CGU `v1`.

## Phases

| Phase | Statut | Dates | Notes |
|---|---|---|---|
| 0. Cadrage | Terminée (documentation) | 2026-12-26 | Cahier des charges, architecture et décisions rédigés |
| 1. Socle | Terminée (CI validée le 2026-12-27) | 2026-12-26 | Docker, Symfony, PostgreSQL, Redis, auth JWT, OTP SMS journal, EasyAdmin, React/Vite, tests, CI |
| 2. Cartes | Terminée (CI validée le 2026-12-27) | 2026-12-27 | Domaine pur, entités/migrations, API, EasyAdmin paramètres + CGU, fixtures, 62 tests PHPUnit |
| 3. Paiements | Terminée (CI validée le 2026-12-30) ; audit 3.7 et sandbox réels validés le 2027-01-01 | 2026-12-30 | MTN Collections (provider), webhook vérifié, réconciliation, imputation, grand livre, anomalies ; tests sandbox réels 3.A→3.E (D-048), 117 tests PHPUnit |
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

### Phase 2 — Cartes

- Domaine pur dans `backend/src/Domain/Card/` (testable sans HTTP ni base) :
  - `ScheduleCalculator`, `CardScheduleRules`, `CardDate`, `Schedule` : calendrier réel en date locale `Africa/Brazzaville`, mois calendaires ancrés sur `start_date` avec repli en fin de mois, première échéance en fin de période, dernière échéance = `end_date`, semaines incomplètes `N = ceil(jours / 7)` (D-036) ;
  - `CardQuoteCalculator`, `QuoteCalculation` : montant fixe `ceil(objectif demandé / N)`, objectif final `installment_amount × N` et écart (D-037) ;
  - `FeeCalculator`, `FeeCalculation`, `ClosureCalculation` : taux 3 % / 3,5 % / 0 %, arrondi au franc supérieur, assiette `somme(amount_paid) + carried_amount` hors solde crédit, clôture `(assiette - frais) + credit_balance` (D-012, D-028, D-029, D-038, D-040) ;
  - `AllocationCalculator`, `AllocationLine`, `AllocationResult`, `InstallmentSnapshot`, `InstallmentStatus` : imputation sur l'échéance impayée la plus ancienne, imputation partielle, part en solde crédit, refus d'une carte `complete`/`closed`, minimum de paiement (D-038) ;
  - `RenewalCalculator`, `RenewalQuote`, `RenewalEligibility` : éligibilité (statut `complete`, `end_date` atteinte), assiette, frais, `carried_new`, `target_new`, transfert séparé du solde crédit (D-040).
- Entités et migrations :
  - `Version20261227000000` : tables `card_settings` (ligne unique `id = 1` : minimum 1 semaine 1 000 XAF, minimum durée supérieure 5 000 XAF, plafond 10 cartes), `terms_versions`, `cards`, `installments`, `card_renewals` ; `Version20261227000001` : trigger PostgreSQL d'immuabilité de `terms_versions` ;
  - entités `CardSettings`, `TermsVersion` (hash SHA-256, publication, immuabilité applicative), `Card`, `Installment`, `CardRenewal` et repositories associés ; `DATE` pour les dates métier, `BIGINT` pour les montants XAF.
- Services : `CardSettingsProvider` (ligne unique), `TermsService` (version courante `effective_at DESC, id DESC`, publication immédiate et hash SHA-256, contrôle d'acceptation), `CardService` (devis, création transactionnelle avec verrou utilisateur, revalidation serveur du devis et de la version CGU, contrôle du plafond, audit `card.created`, présentation des cartes/échéances, devis de renouvellement), `DevDataSeeder`.
- API :
  - `GET /api/terms/current` public ;
  - `POST /api/cards/quote` (devis complet ; `422 BELOW_MINIMUM` avec minimum et offre calculée sur le minimum) ;
  - `POST /api/cards` (`201`, exige `terms_version` courante, `accept_terms: true`, `accept_adjusted_target: true`, `accepted_target_amount` ; `409 CARD_LIMIT_REACHED` au-delà du plafond ; codes `TARGET_NOT_ACCEPTED`, `TARGET_CHANGED`, `TERMS_NOT_ACCEPTED`, `TERMS_VERSION_CHANGED`) ;
  - `GET /api/cards`, `GET /api/cards/{id}`, `GET /api/cards/{id}/installments`, `GET /api/cards/{id}/renewal-quote` (propriétaire uniquement, `404` sinon ; `422 RENEWAL_NOT_ELIGIBLE` si conditions non remplies) ;
  - codes d'erreur métier exposés dans le champ `code` de la réponse JSON.
- Administration EasyAdmin : écran « Paramètres des cartes » en modification seule (validation entiers strictement positifs, audit avant/après `card_settings.updated`, `updated_at`/`updated_by`) et écran « CGU » en création seule (hash, date d'effet et auteur fixés à la publication, audit `terms.published`, édition/suppression/désactivation) ; liens ajoutés au menu.
- Fixtures et commande : `app:seed-dev` crée les paramètres par défaut si besoin et publie la fixture `v1` des CGU si aucune version courante n'existe ; commande refusée en production ; vérifiée idempotente.
- Tests : 41 tests unitaires de domaine (échéances, fins de mois, années bissextiles, semaines incomplètes, fuseau, devis, frais/arrondis, imputation partielle/crédit, renouvellement/clôture), 7 tests fonctionnels cartes/CGU, 3 tests fonctionnels administration, plus les 11 tests de phase 1 ; total **62 tests PHPUnit / 346 assertions**, tous verts sur PostgreSQL `carte_pointage_test` ; `doctrine:schema:validate` OK ; `npm test` (1 test Vitest) et `npm run build` OK.

### Phase 3 — Paiements MTN MoMo

- Domaine pur `backend/src/Domain/Payment/` : `PaymentStatus`, `PaymentIntentStatus`, `WebhookEventStatus`, `PaymentAnomalyReason`, `PaymentRules` (minimum de paiement, montants, transitions) et `LedgerPosting`/`LedgerEntryLine`/`LedgerAccountCode` (écritures équilibrées), testés unitairement.
- Provider (D-042) : `PaymentProviderInterface` (`requestCollection`, `getCollectionStatus`), DTO `CollectionRequest`/`CollectionRequestResult`/`CollectionStatusResult`/`ProviderStatus`, `MtnMomoProvider` (OAuth2 mis en cache, nouvelle tentative après 401, statuts normalisés, refus 4xx définitifs vs erreurs 5xx/timeout ambigües), `FakePaymentProvider` (dev/test, pilotable, aucun paiement réel), `ConfiguredPaymentProvider` (`PAYMENT_DRIVER=fake|mtn`, `mtn` + `MTN_MOMO_ENV=production` obligatoires en prod), `PaymentProviderException`.
- Entités et migrations : `Version20261230000000` (tables `payment_intents`, `payments`, `payment_allocations`, `webhook_events`, `payment_anomalies`, `ledger_accounts`, `ledger_entries` + index et unicités : référence externe UUID unique, `provider_transaction_id` unique, `(user_id, idempotency_key)`, `(provider, dedup_key)`, `(payment_id, installment_id)`, `(source_type, source_id, entry_key)`) et `Version20261230000001` (trigger PostgreSQL `trg_ledger_entries_immutable`) ; entités + repositories associés ; `BIGINT` pour les montants XAF.
- Services :
  - `PaymentService` : initiation idempotente (en-tête `Idempotency-Key`, `409 IDEMPOTENCY_KEY_CONFLICT`), verrou carte, `SELECT ... FOR UPDATE`, création intention + paiement `pending` **sans écriture comptable**, soumission provider hors transaction (refus définitif → `502 PAYMENT_PROVIDER_REJECTED`, erreur technique → reste `pending` avec `last_error`) ;
  - `PaymentConfirmationService` : chemin unique de crédit partagé par le webhook et la réconciliation ; verrou carte dans un ordre fixe, relecture des entités, transition `pending → confirmed` unique, imputation chronologique (`AllocationCalculator`), solde crédit, passage `complete`/réactivation `dormant`, écritures de grand livre et audit dans une seule transaction avec flush avant clôture ; anomalies sans crédit (`amount_mismatch`, `currency_mismatch`, `card_not_payable`, `conflicting_transaction`, `unknown_reference`, `provider_not_found`, `invalid_status`, `status_inconsistent`) ;
  - `LedgerService` : comptes `mtn:collections`, `card:{id}:savings`, `card:{id}:credit`, écritures équilibrées par `transaction_ref`, contrôle `checkInvariants()` (équilibre, soldes, invariants D-038) ;
  - `PaymentReconciliationService`, `PaymentReferenceGenerator`, `PaymentRateLimiter`, `ConfirmationResult`.
- Webhook (D-043) : `POST /api/webhooks/mtn` en `PUBLIC_ACCESS`, rate-limitée par IP (`payment_webhook`, 120/min) ; journalisation d'abord dans `webhook_events` avec dédup `sha256(corps brut)` (rejeu → `duplicate: true`, aucun effet) ; revérification systématique via `getCollectionStatus` avant toute confirmation ; réponse `200` même si la revérification échoue (`verified: false`).
- API : `POST /api/cards/{id}/payments` (montant entier ≥ reste dû, `422 PAYMENT_BELOW_MINIMUM`/`PAYMENT_AMOUNT_INVALID`/`CARD_NOT_PAYABLE`, rate limiter `payment_create` 10/5min), `GET /api/payments/{id}` (propriétaire uniquement, `404` sinon).
- Réconciliation (D-046) : transport `scheduler_default: 'schedule://default'` ajouté à `messenger.yaml`, `RecurringMessage::every('5 minutes')` dans `App\Schedule`, message `ReconcilePaymentsMessage` + handler, commande `app:payments:reconcile --limit=N` ; sélection des intentions soumises depuis `PAYMENT_RECONCILE_AFTER_SECONDS` (60 s) ou expirées ; erreurs techniques sans conclusion hâtive.
- Contrôles : commande `app:payments:check-invariants` (code retour 1 en cas de violation, D-045) ; trigger d'immuabilité des écritures de grand livre vérifié en test.
- Administration EasyAdmin en **lecture seule** : écrans « Paiements », « Événements webhook » et « Anomalies de paiement » (aucun solde ni paiement modifiable manuellement) + liens menu.
- Configuration : alias provider en `services.yaml`/`services_test.yaml` (`FakePaymentProvider` en test), rate limiters `payment_create`/`payment_webhook` (+ `when@test`), route webhook publique dans `security.yaml`, variables `PAYMENT_DRIVER`/`MTN_MOMO_*`/`PAYMENT_INTENT_TTL_SECONDS`/`PAYMENT_RECONCILE_AFTER_SECONDS` dans `.env*`.
- Tests : 14 tests unitaires (`PaymentRules`, `LedgerPosting`, `MtnMomoProvider` avec `MockHttpClient` : soumission, cache jeton, retry 401, refus 4xx, 5xx, statut sans flottant, 404, config incomplète) + 22 tests fonctionnels (`PaymentTest` 9, `PaymentWebhookTest` 6, `PaymentReconciliationTest` 7 dont immuabilité en base et invariants) ; total **104 tests PHPUnit / 648 assertions** verts, `doctrine:schema:validate` OK.
- Documentation : D-042 à D-046 ajoutées à `DECISIONS.md` ; `ARCHITECTURE.md` (flux 5.2, tables, routes, provider, dossiers, tests), `README.md`, `AGENTS.md`, `PROGRESSION.md` alignés.

## En cours

- Sous-phase 3.7 — **tests sandbox MTN réels 3.A→3.E validés le 2027-01-01** (D-048) : jeton, `requesttopay` 202, statut `SUCCESSFUL`, flux applicatif complet (initiation idempotente, réconciliation, confirmation, imputation, grand livre équilibré, invariants OK) ; découverte et correction du rejet WAF du caractère `#` dans `payerMessage`/`payeeNote` (message désormais `Versement carte {id}`), anomalie `provider_not_found` sans crédit vérifiée sur la demande rejetée. **117 tests PHPUnit / 673 assertions**, CI GitHub Actions validée le 2027-01-01 (exécution `53135585928` sur `9aa488b`).

## Prochaines actions

1. Préparer la production MTN sans l'activer : confirmation de l'acceptation de XAF par MTN Congo, callback HTTPS public (hôte déclaré auprès de MTN), liste blanche IP et plages IP des callbacks, tunnel de test webhook si nécessaire.
2. Phase 4 — Client PWA : React PWA, tableau de bord, grille, notifications (y compris l'exigence E.164 du téléphone, reportée depuis l'audit).
3. Rédiger et valider le contenu de la version `v1` des CGU avant toute mise en production (D-041).

## Blocages et points ouverts

- **MTN MoMo** : sandbox validée en conditions réelles le 2027-01-01 (D-048 : token, `requesttopay`, statut, réconciliation, imputation, grand livre, invariants). Restent pour la production : confirmation de l'acceptation de XAF sur le compte marchand MTN Congo, callback HTTPS public avec hôte déclaré auprès de MTN (non testé en local, `MTN_MOMO_CALLBACK_URL` vide — la réconciliation couvre), liste blanche IP et plages IP des callbacks à obtenir de MTN, puis credentials de production (la production n'est pas activée).
- **MTN SMS** : credentials réelles à configurer avant la mise en production (`SMS_DRIVER=mtn` obligatoire en production) ; l'envoi réel `MtnSmsSender` devra être testé à ce moment.
- **CGU** : contenu de la version `v1` à rédiger et valider avant la mise en production ; la fixture `app:seed-dev` suffit en développement et en test (D-041).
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

### 2026-12-27 — Règles métier de la phase 2 tranchées

- Décisions ajoutées : D-036 (calendrier réel, dates locales Africa/Brazzaville, mois calendaires, échéances de fin de période), D-037 (objectif minimum 1 000 XAF, dernière échéance ≥ 1 XAF, limite de 10 cartes ouvertes non complètes), D-038 (paiement minimum, échéances partielles, assiette des frais), D-039 (machine d'états et dormance), D-040 (périmètre du renouvellement en phase 2, date de début et report), D-041 (CGU versionnées et validation de la version courante).
- Documentation alignée : `CAHIER_DES_CHARGES.md`, `ARCHITECTURE.md`, `AGENTS.md`, `README.md` et `PROGRESSION.md`.
- Aucun code de phase 2 écrit ; aucun blocage pour démarrer la phase 2. Seul le contenu de la version `v1` des CGU reste à valider avant la mise en production (fixture en dev/test).

### 2026-12-27 — Consolidation des décisions D-036 à D-041

- Révision de D-037 (remplace D-008, conservée avec statut `Remplacée par D-037`) : montant fixe identique par échéance `ceil(objectif demandé / N)`, objectif final ajusté `montant × N` affiché et accepté explicitement (`accept_adjusted_target`, devis `POST /api/cards/quote`), traçabilité `requested_target_amount`/`installment_count`/`installment_amount`/`base_target_amount`/`carried_amount`/`target_amount`, minimums 1 000 XAF (1 semaine) et 5 000 XAF (durée supérieure) configurables dans `card_settings`, plafond de cartes configurable.
- Précisions D-036 : nombres d'échéances par durée/fréquence, périodes hebdomadaires incomplètes, calcul mensuel anti-dérive ancré sur `start_date`, exemples de repli fin de mois et année bissextile.
- Renforcement D-038 : refus des paiements sur carte `complete`, idempotence (unicité transaction/intention/événement webhook, service de confirmation partagé, transaction atomique), invariants comptables, quarantaine des confirmations incohérentes, assiette avec `carried_amount` compté une seule fois (D-029 maintenue).
- Précisions D-039 : table des transitions, clôture immédiate dès l'acceptation (retrait suivi séparément), réactivation administrative avec remise à zéro tracée de la référence de dormance, calcul de « 1 an » en mois calendaires.
- Précisions D-040 : conditions (statut `complete`, date de fin atteinte, CGU courantes), formules `base_new`/`carried_new`/`target_new`, exemple financier complet avec solde crédit et deuxième renouvellement, plafond applicable et minimums non bloquants.
- Précisions D-041 : publication immédiate en MVP, version courante = `effective_at` le plus récent ≤ maintenant, immuabilité applicative et PostgreSQL, contrôle transactionnel à la création et au renouvellement.
- Documentation alignée : `DECISIONS.md`, `CAHIER_DES_CHARGES.md`, `ARCHITECTURE.md`, `AGENTS.md`, `README.md`, `PROGRESSION.md`.
- Décisions validées par l'utilisateur (recommandations des points d'arbitrage acceptées) ; aucun code modifié.

### 2026-12-27 — Phase 2 : cartes implémentées et validées par la CI

- Domaine pur `backend/src/Domain/Card/` : calendrier `Africa/Brazzaville` (mois calendaires, repli fin de mois, semaines incomplètes), devis à montant fixe et objectif final ajusté, frais et clôture avec solde crédit, imputation partielle et solde crédit, renouvellement.
- Entités et migrations : `Version20261227000000` (`card_settings`, `terms_versions`, `cards`, `installments`, `card_renewals`) et `Version20261227000001` (trigger PostgreSQL d'immuabilité de `terms_versions`).
- Services : `CardSettingsProvider`, `TermsService` (version courante `effective_at DESC, id DESC`, hash SHA-256), `CardService` (devis, création transactionnelle avec verrou utilisateur, revalidation serveur, plafond, audit), `DevDataSeeder`.
- API : `GET /api/terms/current` public ; `POST /api/cards/quote` (`422 BELOW_MINIMUM`) ; `POST /api/cards` (`201`, acceptations explicites, `409 CARD_LIMIT_REACHED`) ; `GET /api/cards`, `GET /api/cards/{id}`, `GET /api/cards/{id}/installments`, `GET /api/cards/{id}/renewal-quote` (`422 RENEWAL_NOT_ELIGIBLE`) ; codes d'erreur stables dans `code`.
- EasyAdmin : « Paramètres des cartes » en modification seule avec validation et audit avant/après ; « CGU » en création seule avec hash/date/auteur fixés à la publication, audit, édition et suppression désactivées ; liens menu ajoutés.
- Fixtures : commande `app:seed-dev` (paramètres par défaut + fixture CGU `v1` si absente, refusée en production), idempotence vérifiée ; README, AGENTS, ARCHITECTURE et PROGRESSION mis à jour.
- Tests : 62 tests PHPUnit / 346 assertions (41 domaine, 7 cartes/CGU, 3 administration, 11 phase 1), 1 test Vitest, build TypeScript/Vite OK, `doctrine:schema:validate` OK, migrations appliquées et trigger d'immuabilité vérifié ; `ApiTestCase` réinitialise le schéma PostgreSQL complet (`DROP SCHEMA public CASCADE` / `CREATE SCHEMA public`) pour éviter les dépendances de clés étrangères entre tests.
- CI GitHub Actions validée le 2026-12-27 (exécution `52161165229` sur `7f7d274`) : jobs backend (PHPUnit) et frontend (build + Vitest) verts.
- Décisions ajoutées ou modifiées : aucune (application de D-036 à D-041).
- Blocages : inchangés (credentials MTN MoMo/SMS et tunnel webhook pour la phase 3 ; contenu juridique `v1` des CGU et points d'infrastructure avant production).

### 2026-12-30 — Phase 3 : paiements MTN MoMo implémentés

- Décisions ajoutées : D-042 (contrat provider MTN, sandbox/production, 202 ≠ encaissement), D-043 (webhook : journalisation, dédup `sha256`, revérification systématique), D-044 (schéma paiements/anomalies, `Idempotency-Key`, verrous, quarantaine, rate limiters), D-045 (grand livre partie double immuable + `app:payments:check-invariants`), D-046 (réconciliation `scheduler_default` toutes les 5 minutes partageant le service de confirmation).
- Domaine pur `Domain/Payment` (règles de paiement, écritures de grand livre) et provider `PaymentProviderInterface`/`MtnMomoProvider`/`ConfiguredPaymentProvider`/`FakePaymentProvider` (OAuth caché, retry 401, statuts normalisés, refus 4xx vs erreurs 5xx ambigües).
- Entités/migrations : `Version20261230000000` (7 tables + unicités d'idempotence) et `Version20261230000001` (trigger d'immuabilité de `ledger_entries`) ; `doctrine:schema:validate` OK après correction du mapping `PaymentAllocation` (`inversedBy`).
- Services : `PaymentService` (initiation idempotente, soumission hors transaction), `PaymentConfirmationService` (chemin unique de crédit, verrou carte, flush avant commit, anomalies sans crédit), `LedgerService` (écritures équilibrées + invariants), `PaymentReconciliationService`.
- API et webhook : `POST /api/cards/{id}/payments`, `GET /api/payments/{id}`, `POST /api/webhooks/mtn` (publique, rate-limitée, dédup, revérification).
- Scheduler : transport `scheduler_default` ajouté à `messenger.yaml`, `RecurringMessage::every('5 minutes')`, commande `app:payments:reconcile` + `app:payments:check-invariants`.
- EasyAdmin : écrans en lecture seule « Paiements », « Événements webhook », « Anomalies de paiement ».
- Tests : **104 tests PHPUnit / 648 assertions** verts (phase 2 non régressée : 62 tests toujours présents), dont 14 unitaires paiement/provider et 22 fonctionnels paiements ; `lint:container`, migrations et `doctrine:schema:validate` OK. Correctifs au passage : namespace `MockResponse` (`Symfony\Component\HttpClient\Response\MockResponse`), `Application` Symfony pour les testeurs de commande, DQL `JOIN i.card c`, invariants limités aux paiements confirmés, répartition d'allocations attendue (143/143/14 sur 4 échéances), namespace `Symfony\Component\Scheduler\RecurringMessage` (le conteneur `scheduler` redémarrait en boucle) — vérifié en redémarrant le conteneur : le message de réconciliation est consommé avec succès.
- Documentation : `DECISIONS.md` (D-042 à D-046), `ARCHITECTURE.md` (flux 5.2, tables, routes, §9 provider, §10 sécurité, arborescence, §12 environnement, §13 tests), `README.md` (scheduler, variables MTN), `AGENTS.md` (état, décisions de phase 3, tests), `PROGRESSION.md`.
- CI GitHub Actions validée le 2026-12-30 (exécution `52699966521` sur `aa9ad1c`) : jobs backend (migrations + PHPUnit 104 tests) et frontend (build + Vitest) verts.
- Blocages : identiques — credentials MTN sandbox + tunnel webhook + doc officielle MTN/XAF (sous-phase 3.7), CGU `v1`, MTN SMS, VPS/supervision.

### 2027-01-01 — Sous-phase 3.7 : audit de conformité MTN (lecture seule)

- Sources officielles consultées (portail MTN MoMo Developer, sans credentials et sans appel créatif) : pages `getting-started`, `api-description`, `testing` (Sandbox Use Cases), `common-error` (codes d'erreur), `callback`, `best-practices`, plus les opérations et schémas OpenAPI de l'API `Collection` du portail API Management (`RequesttoPay`, `RequesttoPayTransactionStatus`, `CreateAccessToken`, schémas `RequestToPay`, `RequestToPayResult`, `Party`, `ErrorReason`) ; requêtes de contrôle sans effet vers `sandbox.momodeveloper.mtn.com` et `proxy.momoapi.mtn.com`.
- Conformités confirmées : endpoints (`POST /collection/v1_0/requesttopay`, `GET /collection/v1_0/requesttopay/{ref}`, `POST /collection/token/`), en-têtes (`Authorization`, `X-Reference-Id` UUID v4, `X-Target-Environment`, `Ocp-Apim-Subscription-Key`, `X-Callback-Url` facultatif), corps `amount`/`currency` ISO 4217/`externalId`/`payer{MSISDN}`/messages ≤ 160 caractères, 202 jamais traité comme un encaissement, statuts `PENDING`/`SUCCESSFUL`/`FAILED`, polling systématique (réconciliation), UUID v4 persisté avant soumission, cache de jeton sous la durée de validité, retry unique après 401, credentials en variables d'environnement uniquement, MSISDN au format E.164 sans `+`.
- Écarts identifiés : `X-Target-Environment` en production = valeur pays `mtncongo` (nos documents disaient `sandbox`/`production`) ; devise du Sandbox = **EUR uniquement** (XAF y est refusé par conception, ce qui explique l'`INVALID_CURRENCY` observé) — la production exige la devise du pays (XAF) ; `reason` MTN est un objet `{code,message}` alors qu'il est casté en chaîne ; appel `/token/` avec un corps alors que l'API n'en accepte pas ; erreurs 5xx métier (`INVALID_CURRENCY`, `NOT_ALLOWED_TARGET_ENVIRONMENT`, `INVALID_CALLBACK_URL_HOST`) traitées comme ambiguës ; montants flottants éventuels rejetés à tort ; messages d'erreur « XAF » codés en dur.
- Aucune modification de code, aucune règle métier changée, `FakePaymentProvider` conservé ; rapport d'audit remis en attente de validation explicite.
- Décisions ajoutées ou modifiées : aucune (une décision `D-047` sera rédigée après validation des corrections).
- Blocages : credentials MTN sandbox et tunnel webhook toujours requis pour les étapes 3.A→3.E.

### 2027-01-01 — Sous-phase 3.7 : corrections d'audit appliquées (C1→C5, C7)

- Rapport d'audit présenté puis **validé par l'utilisateur** (corrections C1 à C5 et C7 retenues ; C6 — classification des 5xx métier en refus définitif — reportée ; format E.164 du téléphone reporté à la phase 4).
- Code corrigé : `CollectionStatusResult` (parsing de `reason` objet `{code,message}` → `reason`/`reasonCode`/`failureReason()`, montants décimaux JSON strictement entiers acceptés) ; `MtnMomoProvider` (appel `/collection/token/` sans corps ni `Content-Type`, messages de refus `CODE: message` pour les corps `ErrorReason`) ; `PaymentConfirmationService` (raison d'échec avec code officiel) ; `ConfiguredPaymentProvider` + `services.yaml` (en production : cible pays non vide et ≠ `sandbox`, devise `XAF` obligatoires) ; `PaymentService` (messages de montant avec la devise configurée).
- Documentation : `.env.example` (valeur pays `mtncongo`, URLs sandbox/production, devise sandbox EUR, callback HTTPS facultatif), `README.md`, `docs/ARCHITECTURE.md`, `docs/DECISIONS.md` (**D-047** ajoutée, D-047 complète D-042), `AGENTS.md` (décision de phase 3, points ouverts, compteurs).
- Tests : **117 tests PHPUnit / 671 assertions** verts (+13 : 4 dans `MtnMomoProviderTest`, 9 dans `ConfiguredPaymentProviderTest`), `lint:container` et `doctrine:schema:validate` OK.
- Décisions ajoutées ou modifiées : D-047 ajoutée ; D-042 complétée (« Suites : confrontation réalisée le 2027-01-01 »), aucune décision supprimée.
- CI GitHub Actions validée le 2027-01-01 (exécution `53098659124` sur `2887c9e`) : jobs backend (migrations + PHPUnit 117 tests) et frontend (build + Vitest) verts.
- Blocages : credentials MTN sandbox et tunnel webhook (étapes 3.A→3.E).

### 2027-01-01 — Sous-phase 3.7 : tests sandbox MTN réels (3.A→3.E)

- Configuration locale uniquement (`.env` racine ignoré par Git, jamais commité) : `PAYMENT_DRIVER=mtn`, `MTN_MOMO_ENV=sandbox`, `MTN_MOMO_BASE_URL=https://sandbox.momodeveloper.mtn.com`, `MTN_MOMO_TARGET_ENVIRONMENT=sandbox`, `MTN_MOMO_CURRENCY=EUR`, credentials sandbox et `MTN_MOMO_CALLBACK_URL` vide.
- **3.A** : `POST /collection/token/` via Symfony HttpClient → HTTP 200 (jeton 3600 s ; `Content-Length: 0` envoyé par le client, sans corps) ; `requesttopay` direct (100 EUR, MSISDN `242066206174`) → HTTP 202 puis statut `SUCCESSFUL` (transaction `1617023094`).
- **Découverte WAF** : le message applicatif `Versement carte #1` (caractère `#`) déclenche le WAF sandbox → HTTP 200 + page HTML « Request Rejected », demande absente (GET 404). Le code traite ce 200 inattendu en soumission ambiguë sans crédit ; la réconciliation (scheduler) crée une anomalie `provider_not_found` sans crédit (vérifié : paiement #1 `anomaly`). Correction (D-048) : `Versement carte {id}` sans `#` ; test fonctionnel ajouté.
- **3.B** : `POST /api/cards/1/payments` (143 EUR, `Idempotency-Key`) → 201 `pending`/`submitted` ; rejeu même clé → même paiement ; autre montant même clé → 409 `IDEMPOTENCY_KEY_CONFLICT`.
- **3.C→3.D** : statut MTN `SUCCESSFUL` (transaction `1271113545`) ; réconciliation manuelle après 60 s → 1 confirmé ; `GET /api/payments/2` → `confirmed`, allocation 143 sur l'échéance 1 (`paid`), carte `total_paid_amount` 143 / `remaining_to_save_amount` 858, `last_confirmed_payment_at` renseigné.
- **3.E** : grand livre équilibré (débit 143 `mtn:collections` / crédit 143 `card:1:savings`, EUR), `app:payments:check-invariants` OK, seconde réconciliation → 0 traité (idempotence). Webhook réel non testé (pas de callback HTTPS local ; couvert par les tests et la réconciliation).
- Tests : ajout de 2 assertions dans `PaymentTest` → **117 tests PHPUnit / 673 assertions** verts (suite complète locale puis CI), `lint:container` et `doctrine:schema:validate` OK.
- Décisions ajoutées : **D-048** (tests sandbox réels + message sans `#`) ; aucune décision supprimée.
- CI GitHub Actions validée le 2027-01-01 (exécution `53135585928` sur `9aa488b`) : jobs backend (migrations + PHPUnit 117 tests / 673 assertions) et frontend (build + Vitest) verts.
- Blocages restants : production MTN (XAF MTN Congo, callback HTTPS public, plages IP callbacks, credentials prod) ; tunnel webhook réel optionnel ; CGU `v1`.

## Modèle de mise à jour

À chaque fin de session ou phase, ajouter :

```text
### AAAA-MM-JJ — Phase X : titre
- Ce qui a été fait :
- Ce qui reste :
- Décisions ajoutées ou modifiées :
- Blocages :
```
