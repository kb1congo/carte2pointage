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

1. Le client initie un paiement (`POST /api/cards/{id}/payments`) avec un montant entier XAF et, le cas échéant, un en-tête `Idempotency-Key`. Le montant doit être supérieur ou égal au reste dû de l'échéance impayée la plus ancienne (D-038) ; une carte `complete`, `closed` ou `renewed` refuse toute nouvelle demande. Une limitation de débit (`payment_create`) s'applique par utilisateur.
2. Dans une transaction avec verrou `SELECT ... FOR UPDATE` sur la carte, le serveur recalcule le minimum sous verrou, crée un `payment_intent` (référence externe unique UUID, `expires_at`) et le `payment` associé au statut `pending`, sans écriture comptable. Un `Idempotency-Key` déjà utilisé avec les mêmes paramètres renvoie le paiement existant (`409 IDEMPOTENCY_KEY_CONFLICT` sinon).
3. Hors transaction, le service MTN appelle Collections (`requestToPay`). Un refus définitif (4xx) clôture le paiement en `failed` (`502 PAYMENT_PROVIDER_REJECTED`) ; une erreur technique ambigüe laisse le paiement `pending` (`last_error` renseigné) et sera réconciliée.
4. Le client valide sur son téléphone.
5. MTN appelle le webhook `POST /api/webhooks/mtn` (route publique, rate-limitée par IP). Le corps brut est journalisé dans `webhook_events` avec une clé `sha256` unique (rejeu → `duplicate: true`, aucun effet) ; le serveur **re-consulte ensuite** `getCollectionStatus` auprès de MTN : le callback seul ne crédite jamais (D-043).
6. La confirmation passe par `PaymentConfirmationService` (webhook et réconciliation partagent ce service) : verrou de la carte dans un ordre fixe, relecture des entités, puis dans une seule transaction :
   - transition unique `pending → confirmed` (sinon `already_confirmed` ou anomalie) et date du dernier paiement confirmé ;
   - imputation chronologique du montant sur les échéances (`pending`/`partial`/`paid`) via le domaine `AllocationCalculator` ;
   - versement du surplus éventuel au solde crédit de la carte ;
   - passage de la carte `complete` si toutes les échéances sont intégralement soldées, sinon réactivation d'une carte `dormant` en `active` ;
   - écritures de grand livre équilibrées et audit.
7. Si aucun webhook n'arrive, la réconciliation (scheduler toutes les 5 minutes + commande `app:payments:reconcile`) interroge MTN et appelle le même service de confirmation (D-046).
8. Toute opération est idempotente : unicités sur la référence externe, la transaction fournisseur, l'événement webhook et `(source_type, source_id, entry_key)` au grand livre. Une confirmation incohérente (montant, devise, carte, transaction en conflit, référence inconnue ou absente, statut invalide) est mise en quarantaine dans `payment_anomalies` **sans aucun crédit** ; l'administrateur la traite en phase 6.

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
Carte, montant, référence externe unique (UUID envoyé à MTN), clé d'idempotence par utilisateur, statut (`pending`/`submitted`/`confirmed`/`failed`/`expired`), expiration, soumission, dernière erreur.

### `payments`
Utilisateur, carte, opérateur, identifiant de transaction fournisseur unique, montant, devise, statut (`pending`/`confirmed`/`failed`/`expired`/`anomaly`), part en solde crédit, date de confirmation, payload brut ; unicité avec l'intention.

### `payment_allocations`
Lien `payments` → `installments` avec le montant imputé ; unicité `(payment_id, installment_id)`.

### `payment_anomalies`

Confirmations mises en quarantaine sans crédit automatique (D-038, D-044) : `provider`, `reason_code` (`unknown_reference`, `amount_mismatch`, `currency_mismatch`, `card_not_payable`, `conflicting_transaction`, `provider_not_found`, `invalid_status`, `status_inconsistent`), `details` (JSON), montant/devise/référence/transaction, liens vers intention, paiement, carte et événement webhook, `status` (`open`/`resolved`), `resolved_at`, `resolution_note`. Traitement des anomalies en phase 6.

### `ledger_accounts` / `ledger_entries`
Comptes (`mtn:collections`, `card:{id}:savings`, `card:{id}:credit`) et écritures équilibrées (débits = crédits) référençant l'objet source `(source_type, source_id, entry_key)` ; immuables en base (trigger PostgreSQL, D-045).

### `withdrawals`
Carte, montant brut, frais, montant net, opérateur, transaction fournisseur, statut, statut de relance.

### `card_renewals`
Carte d'origine, nouvelle carte, objectif initial de référence, solde reporté, solde crédit reporté, frais, date effective du renouvellement.

### `notifications`
Utilisateur, type, payload, lu/non lu, envoyé le.

### `webhook_events`
Fournisseur, identifiant d'événement, clé de déduplication `sha256` du corps brut (unique par fournisseur), payload, statut de traitement, liens intention/paiement, erreur ; sert d'accusé de réception et de journal d'idempotence (D-043).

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
- `POST /api/webhooks/mtn` (phase 3, callback MTN MoMo : rate-limitée par IP, déduplication par `sha256` du corps, revérification du statut avant toute confirmation, D-043)

Routes client authentifiées :

- `GET /api/me` (phase 1)
- `GET /api/cards` (phase 2, cartes de l'utilisateur connecté)
- `POST /api/cards/quote` (phase 2, devis : `N`, dates d'échéance, `installment_amount`, objectif final ajusté, écart, minimum applicable ; `422 BELOW_MINIMUM` sous le minimum)
- `POST /api/cards` (phase 2, exige `terms_version` courante, `accept_terms: true`, `accept_adjusted_target: true` et `accepted_target_amount`, D-037, D-041)
- `GET /api/cards/{id}` (phase 2, carte de l'utilisateur connecté)
- `GET /api/cards/{id}/installments` (phase 2, échéances de la carte)
- `GET /api/cards/{id}/renewal-quote` (phase 2, devis de renouvellement, D-040 ; `422 RENEWAL_NOT_ELIGIBLE` si les conditions ne sont pas remplies)
- `POST /api/cards/{id}/payments` (phase 3, initiation d'un paiement MTN : montant entier XAF ≥ reste dû, en-tête `Idempotency-Key` optionnel, `422 PAYMENT_BELOW_MINIMUM` / `PAYMENT_AMOUNT_INVALID` / `CARD_NOT_PAYABLE`, `409 IDEMPOTENCY_KEY_CONFLICT`, `502 PAYMENT_PROVIDER_REJECTED`, D-038, D-044)
- `GET /api/payments/{id}` (phase 3, paiement de l'utilisateur connecté : statut, imputations, montant confirmé/crédité, `404` sinon)

Les erreurs métier des cartes renvoient un code stable dans le champ `code` (`BELOW_MINIMUM`, `TARGET_NOT_ACCEPTED`, `TARGET_CHANGED`, `TERMS_NOT_ACCEPTED`, `TERMS_VERSION_CHANGED`, `TERMS_VERSION_UNAVAILABLE`, `CARD_LIMIT_REACHED`, `RENEWAL_NOT_ELIGIBLE`).

Routes client prévues pour les phases suivantes :

- `POST /api/cards/{id}/close` (phase 5)
- `POST /api/cards/{id}/renew` (phase 5, exige la version courante des CGU)
- `GET /api/notifications`

Back-office : EasyAdmin sur `/admin` (tableau de bord et gestion des utilisateurs en phase 1 ; « Paramètres des cartes » en modification seule avec audit et « CGU » en création de nouvelles versions uniquement en phase 2 ; en phase 3, écrans **en lecture seule** « Paiements », « Événements webhook » et « Anomalies de paiement » — aucun solde ni paiement modifiable manuellement, le traitement des anomalies arrive en phase 6).

## 9. Fournisseurs de paiement

Une interface commune isole le domaine des opérateurs (`App\Provider\Payment\PaymentProviderInterface`, D-042) :

- `requestCollection(CollectionRequest)` : demander un paiement — une réponse positive n'est jamais un encaissement ;
- `getCollectionStatus(reference)` : lire le statut réel d'un paiement (seule source d'un crédit) ;
- `disburse(...)` et `getDisbursementStatus(...)` : retraits (phase 5) ;
- la vérification des webhooks n'est pas déléguée au fournisseur : elle consiste à re-consulter `getCollectionStatus` (D-043).

Implémentations :

- `MtnMomoProvider` : MTN MoMo Collections, OAuth2 mis en cache avec nouvelle tentative après 401, statuts normalisés (`pending`/`successful`/`failed`/`timeout`/`not_found`/`unknown`), erreurs techniques séparées des refus définitifs ;
- `ConfiguredPaymentProvider` : sélection par `PAYMENT_DRIVER` (`fake`/`mtn`) avec garde-fous de production (`PAYMENT_DRIVER=mtn`, `MTN_MOMO_ENV=production`, `MTN_MOMO_TARGET_ENVIRONMENT` non vide et différent de `sandbox`, `MTN_MOMO_CURRENCY=XAF` obligatoires, symétrie de `SMS_DRIVER`, D-025/D-042/D-047) ;
- `FakePaymentProvider` : simulation pilotable pour le développement et les tests, sans paiement réel ;
- `AirtelMoneyProvider` en V2 ; paiement manuel avec référence en complément en V2.

Variables d'environnement : `PAYMENT_DRIVER`, `MTN_MOMO_ENV`, `MTN_MOMO_BASE_URL`, `MTN_MOMO_SUBSCRIPTION_KEY`, `MTN_MOMO_API_USER`, `MTN_MOMO_API_KEY`, `MTN_MOMO_CALLBACK_URL`, `MTN_MOMO_TARGET_ENVIRONMENT`, `MTN_MOMO_CURRENCY`, `PAYMENT_INTENT_TTL_SECONDS`, `PAYMENT_RECONCILE_AFTER_SECONDS` — credentials uniquement en variables d'environnement, jamais dans Git ni dans la CI. Confrontation à la documentation officielle réalisée le 2027-01-01 (D-047) : endpoints, en-têtes, statuts et codes d'erreur conformes ; URLs officielles `https://sandbox.momodeveloper.mtn.com` (sandbox) et `https://proxy.momoapi.mtn.com` (production) ; `X-Target-Environment` = `sandbox` en test et `mtncongo` en production Congo ; devise **EUR uniquement en sandbox** et XAF en production. La sandbox réelle a été validée le 2027-01-01 (D-048) : jeton, `requesttopay` 202, statut `SUCCESSFUL`, initiation idempotente, réconciliation, imputation, grand livre et invariants OK ; `payerMessage`/`payeeNote` générés sous la forme `Versement carte {id}` (sans `#`, rejeté par le WAF sandbox avec HTTP 200 + HTML « Request Rejected »). L'acceptation de XAF par MTN Congo reste à confirmer avant la production.

Pour les SMS, une interface `SmsSenderInterface` est en place : `LogSmsSender` journalise les messages, y compris le code OTP, en développement (`SMS_DRIVER=log`) ; `MtnSmsSender` appelle l'API HTTP MTN SMS (`SMS_DRIVER=mtn`) sans modifier le code appelant (D-025). L'envoi réel MTN reste à valider avec les credentials et le format définitif de l'API en phase 3/production ; en production, `SMS_DRIVER=mtn` est obligatoire.

## 10. Sécurité

- Hachage Argon2id, OTP hachés (HMAC) et à expiration courte (10 minutes, 5 tentatives par code).
- API sans état par JWT `Bearer` (D-024) ; jeton stocké dans `localStorage` côté navigateur. Risque XSS accepté explicitement ; mitigations attendues : CSP stricte, échappement systématique, durée de vie limitée. Le back-office EasyAdmin conserve une session par cookie `HttpOnly`, `Secure`, `SameSite` et protection CSRF.
- Rôles et voters Symfony ; séparation client/admin.
- Limitation de débit sur inscription, connexion, envoi et vérification OTP, sur l'initiation d'un paiement (`payment_create`, 10 / 5 minutes par utilisateur) et sur le webhook (`payment_webhook`, 120 / minute par IP) (rate limiter Symfony).
- Webhooks : route publique sans JWT, journalisation, déduplication par hash du corps, revérification du statut fournisseur, idempotence, réconciliation par polling (D-043, D-046).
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
          PaymentController.php
          PaymentWebhookController.php
          TermsController.php
        Admin/
          AdminSecurityController.php
          CardSettingsCrudController.php
          DashboardController.php
          PaymentAnomalyCrudController.php
          PaymentCrudController.php
          TermsVersionCrudController.php
          UserCrudController.php
          WebhookEventCrudController.php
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
        Payment/
          InvalidPaymentRuleException.php
          LedgerAccountCode.php
          LedgerEntryLine.php
          LedgerPosting.php
          PaymentAnomalyReason.php
          PaymentIntentStatus.php
          PaymentRules.php
          PaymentStatus.php
          WebhookEventStatus.php
      Entity/
        User.php
        PhoneVerification.php
        AuditLog.php
        CardSettings.php
        TermsVersion.php
        Card.php
        Installment.php
        CardRenewal.php
        PaymentIntent.php
        Payment.php
        PaymentAllocation.php
        WebhookEvent.php
        PaymentAnomaly.php
        LedgerAccount.php
        LedgerEntry.php
      Repository/
        UserRepository.php
        PhoneVerificationRepository.php
        AuditLogRepository.php
        CardSettingsRepository.php
        TermsVersionRepository.php
        CardRepository.php
        InstallmentRepository.php
        CardRenewalRepository.php
        PaymentIntentRepository.php
        PaymentRepository.php
        PaymentAllocationRepository.php
        WebhookEventRepository.php
        PaymentAnomalyRepository.php
        LedgerAccountRepository.php
        LedgerEntryRepository.php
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
        Ledger/
          LedgerService.php
        Payment/
          ConfirmationResult.php
          PaymentConfirmationService.php
          PaymentRateLimiter.php
          PaymentReconciliationService.php
          PaymentReferenceGenerator.php
          PaymentService.php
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
        Payment/
          PaymentProviderInterface.php
          ProviderStatus.php
          MtnMomoProvider.php
          ConfiguredPaymentProvider.php
          FakePaymentProvider.php
          PaymentProviderException.php
          Dto/
            CollectionRequest.php
            CollectionRequestResult.php
            CollectionStatusResult.php
      Message/
        ReconcilePaymentsMessage.php
        Handler/
          ReconcilePaymentsMessageHandler.php
      Command/
        CreateAdminCommand.php
        SeedDevDataCommand.php
        ReconcilePaymentsCommand.php
        CheckPaymentInvariantsCommand.php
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
      Version20261230000000.php
      Version20261230000001.php
    templates/
      base.html.twig
      admin/dashboard.html.twig
    tests/
      bootstrap.php
      Support/
        ApiTestCase.php
        PaymentScenario.php
        RecordingSmsSender.php
      Unit/
        Domain/
          Card/
            AllocationCalculatorTest.php
            CardQuoteCalculatorTest.php
            FeeCalculatorTest.php
            RenewalCalculatorTest.php
            ScheduleCalculatorTest.php
          Payment/
            LedgerPostingTest.php
            PaymentRulesTest.php
        Provider/
          Payment/
            ConfiguredPaymentProviderTest.php
            MtnMomoProviderTest.php
      Functional/
        AdminCardTest.php
        AdminTest.php
        AuthTest.php
        CardTest.php
        HealthTest.php
        PaymentTest.php
        PaymentWebhookTest.php
        PaymentReconciliationTest.php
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

Le domaine pur est en place : `Domain/Card/` (phase 2) et `Domain/Payment/` (phase 3). Les services existants couvrent `Service/Auth`, `Service/Audit`, `Service/Card`, `Service/Terms`, `Service/Dev`, `Service/Payment` et `Service/Ledger` ; les providers `Provider/Sms` et `Provider/Payment` (`MtnMomoProvider`, `ConfiguredPaymentProvider`, `FakePaymentProvider`) sont opérationnels, ainsi que `Message/` et `Message/Handler/`. Les dossiers prévus `Service/Withdrawal`, `Service/Notification` et `tests/Integration` (parcours réels) seront créés avec les phases 5 à 7 ; côté frontend, les dossiers `features/`, `components/` et `lib/` seront ajoutés en phase 4.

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

En développement, `PAYMENT_DRIVER=fake` (aucun paiement réel) et `MTN_MOMO_ENV=sandbox` par défaut : le fournisseur simulé accepte les demandes et permet de piloter les statuts. Les variables `MTN_MOMO_*` réelles sont renseignées uniquement en variables d'environnement (`.env` à la racine, transmis aux conteneurs et ignoré par Git, ou environnement de production), jamais commitées. Pour tester la sandbox MTN en local, `PAYMENT_DRIVER=mtn` avec `MTN_MOMO_BASE_URL=https://sandbox.momodeveloper.mtn.com`, `MTN_MOMO_TARGET_ENVIRONMENT=sandbox` et `MTN_MOMO_CURRENCY=EUR` ; ce montage a été validé le 2027-01-01 (D-048). La réconciliation des paiements en attente tourne toutes les 5 minutes via le conteneur `scheduler` (D-046).

Pour recevoir les webhooks MTN en local, `MTN_MOMO_CALLBACK_URL` reste vide : `X-Callback-Url` est facultatif (doc MTN) et la réconciliation rattrape les paiements sans callback — configuration validée en sandbox le 2027-01-01 (D-048). En staging/production, un tunnel (`cloudflared` ou `ngrok`) ou le domaine réel exposera l'endpoint du backend en HTTPS (port 443), avec un hôte identique à celui déclaré auprès de MTN pour l'API user ; son URL publique est renseignée dans `MTN_MOMO_CALLBACK_URL` (D-047).

## 13. Tests et qualité

- Tests unitaires des règles financières : échéances, arrondis, frais, imputation, renouvellement ; règles de paiement (`PaymentRules`) et écritures de grand livre (`LedgerPosting`).
- Tests unitaires du fournisseur MTN avec `MockHttpClient` : soumission, cache du jeton, nouvelle tentative après 401, refus 4xx avec message `CODE: message`, erreur 5xx, lecture de statut sans flottant (décimaux strictement entiers acceptés), `reason` objet `{code,message}`, appel `/collection/token/` sans corps ni `Content-Type`, référence inconnue, configuration incomplète ; garde-fous de production `ConfiguredPaymentProvider` (`PAYMENT_DRIVER=mtn`, `MTN_MOMO_ENV=production`, cible non vide et ≠ `sandbox`, devise `XAF`, EUR sandbox toléré hors production).
- Tests fonctionnels paiements : initiation en attente sans effet comptable, minimum et montant invalide, carte non payable, contrôle d'accès, `Idempotency-Key`, refus fournisseur, erreur technique ambiguë.
- Tests fonctionnels webhook : confirmation après revérification, rejeu sans double imputation, montant incohérent en quarantaine sans crédit, référence inconnue, corps sans référence, statut `PENDING`.
- Tests fonctionnels réconciliation et grand livre : confirmation sans webhook, idempotence d'une exécution répétée, expiration d'une intention, erreur technique sans conclusion, invariants comptables (détecte une corruption), immuabilité des écritures au niveau base.
- Tests frontend : composants et parcours critiques.
- Validé le 2026-12-30 : **104 tests PHPUnit / 648 assertions** sur PostgreSQL `carte_pointage_test` (phase 1 : 11, phase 2 : 41 unitaires + 7 cartes/CGU + 3 administration, phase 3 : 14 unitaires + 22 fonctionnels paiements), confirmé par la CI GitHub Actions (migrations + PHPUnit, backend et frontend verts).
- Validé le 2027-01-01 après l'audit de conformité MTN (D-047) : **117 tests PHPUnit / 671 assertions** (phase 3 : 27 unitaires provider/garde-fous + 22 fonctionnels paiements, dont 13 tests ajoutés par l'audit), `lint:container` et `doctrine:schema:validate` OK.
- Validé le 2027-01-01 après les tests sandbox MTN réels (D-048) : **117 tests PHPUnit / 673 assertions** (+2 assertions : `payerMessage` `Versement carte {id}` sans `#`), flux réel `token → requesttopay 202 → statut SUCCESSFUL → réconciliation → confirmation → imputation → grand livre → invariants` validé contre `sandbox.momodeveloper.mtn.com` en configuration locale ; CI GitHub Actions validée le 2027-01-01 (exécution `53135585928` sur `9aa488b` : backend migrations + PHPUnit, frontend build + Vitest). `tests/bootstrap.php` force `APP_ENV=test` et dérive la base `_test` depuis `DATABASE_URL` ; `ApiTestCase` réinitialise le schéma PostgreSQL complet avant de recréer les tables depuis le mapping Doctrine. Vitest couvre un test de fumée et `npm run build` vérifie TypeScript/Vite. La CI GitHub Actions exécute migrations, PHPUnit, build et tests (D-035) ; l'audit des dépendances sera renforcé en phase 7.

## 14. Cible de production

Cible retenue (D-033) : VPS avec Docker Compose, Nginx/TLS, PostgreSQL, Redis, workers, scheduler, sauvegardes PostgreSQL chiffrées avec restauration testée et supervision. Les outils et le fournisseur précis seront choisis en phase 7.
