# AGENTS.md — Carte de Pointage

## Périmètre

- Le projet **Carte de Pointage** est un dépôt Git autonome dans `/mnt/d/Projets/carte2pointage/` (remote `origin` : `https://github.com/kb1congo/carte2pointage.git`).
- Le dossier parent `/mnt/d/Projets` contient aussi d'autres projets (`whatsapp-gateway`, `whatsapp-personal-gateway`, `Tiktok`) dans un autre dépôt Git. **Ne pas les modifier** sans demande explicite ; `carte2pointage/` est ignoré localement dans le dépôt parent via `.git/info/exclude`.
- Les documents et échanges du projet sont en **français**.

## À lire avant de travailler

Lire systématiquement, dans cet ordre :

1. `docs/PROGRESSION.md` — état courant, prochaine action, blocages.
2. `docs/CAHIER_DES_CHARGES.md` — règles fonctionnelles validées.
3. `docs/ARCHITECTURE.md` — stack, modules, dossiers, flux.
4. `docs/DECISIONS.md` — décisions acceptées, remplacées et points ouverts.

## État du projet

- Phase 0 terminée : cadrage et documentation.
- Phase 1 terminée et CI GitHub Actions validée le 2026-12-27 : `compose.yaml`, Dockerfiles et `infra/docker/postgres/init-test-db.sh` créés ; `backend/` opérationnel (Symfony 7.4, entités `users`/`phone_verifications`/`audit_logs`, migration, auth JWT, OTP SMS journal, rate limiting, EasyAdmin, commande `app:create-admin`, tests PHPUnit au vert) ; `frontend/` initialisé (squelette React/Vite/TS, Vitest, build OK) ; workflow CI `.github/workflows/ci.yml` dans le dépôt dédié.
- Phase 2 terminée et CI GitHub Actions validée le 2026-12-27 : domaine pur `Domain/Card` (échéances, devis, frais, imputation, renouvellement) testé unitairement ; entités/migrations `card_settings`, `terms_versions` (immuabilité applicative + trigger PostgreSQL), `cards`, `installments`, `card_renewals` ; services `CardSettingsProvider`, `TermsService`, `CardService`, `DevDataSeeder` ; API `GET /api/terms/current` (public), `POST /api/cards/quote`, `POST/GET /api/cards`, `GET /api/cards/{id}`, `GET /api/cards/{id}/installments`, `GET /api/cards/{id}/renewal-quote` ; EasyAdmin « Paramètres des cartes » (modification seule, audit) et « CGU » (création seule) ; commande `app:seed-dev` (fixture CGU `v1` et paramètres par défaut, interdite en production) ; 62 tests PHPUnit / 346 assertions, frontend inchangé (1 test Vitest, build OK).
- Phase 3 terminée et CI GitHub Actions validée le 2026-12-30 : paiements MTN MoMo Collections — domaine pur `Domain/Payment` (`PaymentRules`, `LedgerPosting`), entités/migrations `payment_intents`, `payments`, `payment_allocations`, `webhook_events`, `payment_anomalies`, `ledger_accounts`, `ledger_entries` (+ trigger d'immuabilité), contraintes d'idempotence ; provider `PaymentProviderInterface` / `MtnMomoProvider` / `ConfiguredPaymentProvider` / `FakePaymentProvider` (D-042) ; services `PaymentService` (initiation + `Idempotency-Key`), `PaymentConfirmationService` (verrou carte, transaction unique, imputation D-038, anomalies sans crédit), `LedgerService` (partie double + `app:payments:check-invariants`), `PaymentReconciliationService` ; webhook `POST /api/webhooks/mtn` (public, dédup `sha256`, revérification) ; API `POST /api/cards/{id}/payments`, `GET /api/payments/{id}` ; scheduler toutes les 5 minutes (`app:payments:reconcile`) ; EasyAdmin en lecture seule « Paiements », « Événements webhook », « Anomalies » ; 104 tests PHPUnit / 648 assertions à la livraison, frontend inchangé ; audit de conformité D-047 (2027-01-01) : **117 tests PHPUnit / 671 assertions**, CI GitHub Actions validée le 2027-01-01 (exécution `53098659124` sur `2887c9e`) ; tests sandbox réels 3.A→3.E validés le 2027-01-01 (D-048) : **117 tests PHPUnit / 673 assertions**, CI GitHub Actions validée le 2027-01-01 (exécution `53135585928` sur `9aa488b`, rejet WAF du `#` corrigé dans `payerMessage`/`payeeNote`, flux réel complet confirmé, production non activée).
- Stack retenue : Symfony 7.4 LTS + PHP 8.4, PostgreSQL, Redis, Symfony Messenger, React + Vite + TypeScript PWA, EasyAdmin, Nginx, Docker Compose.
- Node.js ne tourne pas en production : il sert uniquement au build/dev du frontend.

## Décisions de phase 1 à respecter

- API sans état par JWT `Bearer` signé HS256, stocké dans `localStorage` côté navigateur (D-024) ; risque XSS accepté explicitement, mitigations CSP/échappement exigées. EasyAdmin garde cookie de session + CSRF.
- SMS : `SmsSenderInterface` avec `LogSmsSender` en dev (`SMS_DRIVER=log`) et `MtnSmsSender` (`SMS_DRIVER=mtn`, obligatoire en prod) (D-025).
- CI dans `.github/workflows/ci.yml` du dépôt dédié `carte2pointage`, filtre `backend/**`, `frontend/**` et `.github/workflows/**` (D-035, remplace D-026).
- Frontend phase 1 : squelette uniquement, sans écrans d'auth définitifs (D-027).
- D-022 tranchée : frais arrondis au franc supérieur (D-028), solde reporté inclus dans l'assiette (D-029), réinitialisation mot de passe admin uniquement (D-030), premier admin par commande interactive (D-031), CGU versionnées et archivées (D-032), production VPS Docker Compose avec sauvegardes chiffrées et supervision (D-033), décaissements MTN en échec définitif : tentatives automatiques limitées puis traitement manuel admin (D-034).

## Décisions de phase 2 à respecter

- **Calendrier réel** (D-036) : dates métier `start_date`, `end_date`, `due_date` calculées en date locale `Africa/Brazzaville` et stockées en `DATE` ; horodatages techniques en UTC. Durées : 1 semaine = +7 jours ; 1 mois = +1 mois calendaire ; 3 mois = +3 mois calendaires ; 6 mois = +6 mois calendaires ; 1 an = +12 mois calendaires ; jour inexistant ramené au dernier jour du mois. Fréquence mensuelle ancrée sur le jour de début avec repli en fin de mois, chaque date calculée depuis `start_date` (anti-dérive). Première échéance à la fin de la première période ; fréquence hebdomadaire `N = ceil(D / 7)` avec échéances à `start_date + 7 × k` et dernière exactement à `end_date` (dernière période incomplète possible) ; dernière échéance exactement à `end_date`. Date de fin atteinte si `date_locale >= end_date` ; échéance en retard si `date_locale > due_date`.
- **Objectif, échéances fixes et limite** (D-037) : objectif demandé entier XAF ≥ 1 000 XAF pour 1 semaine et ≥ 5 000 XAF pour une durée supérieure (minimums configurables dans `card_settings`) ; montant fixe identique par échéance `installment_amount = ceil(objectif_demandé / N)` ; objectif final ajusté `target_amount = installment_amount × N` (+ `carried_amount` pour un renouvellement) ; traçabilité `requested_target_amount`, `installment_count`, `installment_amount`, `base_target_amount`, `carried_amount`, `target_amount` ; affichage et acceptation explicite de l'objectif final (`accept_adjusted_target: true`, devis `POST /api/cards/quote`), aucun ajustement silencieux. Maximum `max_open_incomplete_cards` (10 par défaut) cartes ouvertes non complètes (`active` ou `dormant`), limite configurable. D-008 remplacée par D-037 (plus de dernière échéance ajustée).
- **Paiement et échéances** (D-038) : minimum d'un paiement = reste dû (`amount_due - amount_paid`) de l'échéance impayée la plus ancienne ; un paiement supérieur au minimum peut laisser une échéance partiellement payée ; une carte `complete` refuse toute nouvelle demande de paiement. Statuts d'échéance `pending`, `partial`, `paid`. « Toutes échéances payées » = chaque échéance intégralement soldée (`amount_paid == amount_due`). Confirmation MTN idempotente et atomique (unicité transaction fournisseur, intention, événement webhook ; webhook et réconciliation partagent le même service ; anomalie sans crédit automatique si incohérence). Invariants comptables : `0 ≤ amount_paid ≤ amount_due` ; `paiement.amount = somme(imputations) + part en solde crédit` ; `solde_crédit + somme(amount_paid) = solde_crédit_initial + somme(paiements confirmés)`. Assiette des frais = `somme(amount_paid) + carried_amount`, solde crédit exclu, `carried_amount` compté une seule fois (D-029 maintenue).
- **Statuts et dormance** (D-039) : `active`, `complete` (toutes échéances soldées, jamais dormante), `dormant` (non complète, aucun paiement confirmé depuis 1 an ; référence = date locale du dernier paiement confirmé ou de création), `closed` (dès l'acceptation de la demande de clôture, retrait suivi dans `withdrawals`) et `renewed` (terminaux, aucun paiement accepté). `dormant → active` automatiquement sur paiement confirmé ou par l'admin, ou `→ complete` si le paiement solde tout ; la réactivation administrative remet la référence de dormance à la date locale de réactivation avec audit. Seuls les paiements confirmés réinitialisent la dormance. « 1 an » = 12 mois calendaires avec repli D-036.
- **Renouvellement** (D-040) : conditions = statut `complete`, `end_date` atteinte (`date_locale >= end_date`), carte ni `closed` ni `renewed`, acceptation des CGU courantes ; plafond des cartes ouvertes non complètes applicable à la nouvelle carte, minimums non bloquants. La nouvelle carte commence à la date effective du renouvellement ; même durée/fréquence (donc même `N` et même `installment_amount`) ; `base_target_amount` = `target_amount - carried_amount` de l'ancienne carte ; `assiette = somme(amount_paid) + carried_amount` ; `carried_new = assiette - frais` ; `target_new = carried_new + base_new` ; échéances sur `base_new` ; solde crédit reporté séparément, hors objectif, hors échéances et hors frais. En phase 2 : domaine pur `RenewalCalculator`, table `card_renewals`, `GET /api/cards/{id}/renewal-quote` ; exécution `POST /api/cards/{id}/renew` en phase 5.
- **CGU versionnées** (D-041) : table immuable `terms_versions` (`version` unique, `content`, `content_hash`, `effective_at`, `created_at`) ; publication immédiate en MVP, version courante = `effective_at` le plus récent ≤ maintenant (UTC) ; `cards.terms_version_id` + `accepted_at` (UTC) ; `GET /api/terms/current` ; `POST /api/cards` exige la version courante (`terms_version`), `accept_terms: true` et l'acceptation de l'objectif final ; renouvellement idem. Contenu `v1` à valider avant mise en production, fixture en dev/test.

## Décisions de phase 3 à respecter

- **Provider MTN** (D-042) : interface `PaymentProviderInterface` (`requestCollection`, `getCollectionStatus`, plus `disburse`/`getDisbursementStatus` en phase 5) ; une réponse 202 n'est **jamais** un encaissement, seul un statut `SUCCESSFUL` re-consulté autorise un crédit ; statuts normalisés (`pending`/`successful`/`failed`/`timeout`/`not_found`/`unknown`) ; `PAYMENT_DRIVER` (`fake`/`mtn`) via `ConfiguredPaymentProvider` — en prod, `PAYMENT_DRIVER=mtn` et `MTN_MOMO_ENV=production` obligatoires ; `FakePaymentProvider` en dev/test (aucun paiement réel) ; credentials en variables d'environnement uniquement ; URLs/en-têtes/statuts confrontés à la doc officielle (D-047) et validés contre la sandbox réelle le 2027-01-01 (D-048) ; production non activée.
- **Webhook** (D-043) : `POST /api/webhooks/mtn` en `PUBLIC_ACCESS`, rate-limitée par IP ; journalisation d'abord avec dédup `sha256(corps brut)` (rejeu → `duplicate: true`, aucun effet) ; le callback ne crédite **jamais** : le serveur re-consulte `getCollectionStatus` ; réponse `200` même si la revérification échoue techniquement (`verified: false`), la réconciliation rattrape.
- **Schéma et idempotence** (D-044) : `payment_intents` (référence externe UUID unique, `idempotency_key`, `pending|submitted|confirmed|failed|expired`), `payments` (`pending|confirmed|failed|expired|anomaly`, `provider_transaction_id` unique), `payment_allocations`, `webhook_events`, `payment_anomalies` ; en-tête `Idempotency-Key` unique par utilisateur (conflit → `409 IDEMPOTENCY_KEY_CONFLICT`) ; confirmation sous verrou `SELECT ... FOR UPDATE` sur la carte, flush ORM avant clôture ; anomalies (`amount_mismatch`, `currency_mismatch`, `card_not_payable`, `conflicting_transaction`, `unknown_reference`, `provider_not_found`, `invalid_status`, `status_inconsistent`) sans aucun crédit (traitement phase 6) ; rate limiters `payment_create` (10/5min) et `payment_webhook` (120/min).
- **Grand livre** (D-045) : comptes `mtn:collections`, `card:{id}:savings`, `card:{id}:credit` ; écriture équilibrée par `transaction_ref` ; unicité `(source_type, source_id, entry_key)` ; immuabilité par trigger PostgreSQL (`trg_ledger_entries_immutable`) ; soldes dérivés ; commande `app:payments:check-invariants` (code retour 1 en cas de violation).
- **Réconciliation** (D-046) : webhook et réconciliation partagent `PaymentConfirmationService` ; transport `scheduler_default` + `RecurringMessage::every('5 minutes')` dans `App\Schedule` (conteneur `scheduler`) ; sélection `pending`/`submitted` plus anciennes que `PAYMENT_RECONCILE_AFTER_SECONDS` (60 s) ; erreur technique = nouvel essai, jamais de conclusion hâtive ; commande `app:payments:reconcile --limit=N`.
- **Audit de conformité MTN** (D-047, 2027-01-01) : endpoints, en-têtes, statuts, 202 ≠ encaissement et polling conformes à la doc officielle ; en production `MTN_MOMO_TARGET_ENVIRONMENT=mtncongo` (valeur pays, `sandbox` interdit) et `MTN_MOMO_CURRENCY=XAF` obligatoires (garde-fous `ConfiguredPaymentProvider`) ; la sandbox n'accepte que **EUR** (jamais contourner un refus de XAF) ; `reason` MTN est un objet `{code,message}` ; appel `/token/` sans corps ; callback HTTPS avec hôte déclaré auprès de MTN ; tests sandbox réels 3.A→3.E validés le 2027-01-01 (D-048) : jeton, `requesttopay`, statut `SUCCESSFUL`, initiation idempotente, réconciliation, imputation, grand livre et invariants OK ; `payerMessage`/`payeeNote` sans `#` (`Versement carte {id}`) car le WAF sandbox rejette ce caractère (HTTP 200 + HTML « Request Rejected » → soumission ambiguë puis anomalie `provider_not_found` sans crédit) ; classification des 5xx métier en refus définitif à trancher et format E.164 du téléphone reporté à la phase 4.

## Règles de maintenance documentaire

- Mettre à jour `docs/PROGRESSION.md` **après chaque phase** et **avant la fin de chaque session** : fait, en cours, prochaines actions, blocages.
- Toute nouvelle décision technique ou fonctionnelle doit être ajoutée à `docs/DECISIONS.md` avec un identifiant `D-XXX`, une date et un statut.
- Ne **jamais supprimer** une décision validée sans accord explicite de l'utilisateur. La marquer `Remplacée par D-XXX` et conserver l'historique.
- Mettre à jour `docs/ARCHITECTURE.md`, `docs/CAHIER_DES_CHARGES.md` et `README.md` si l'architecture, les règles ou l'installation évoluent.
- Ne pas modifier les fonctionnalités du projet uniquement pour synchroniser la documentation.
- Les commandes d'installation du `README.md` sont vérifiées en local ; les maintenir exécutables et les corriger dès qu'elles évoluent.

## Règles métier critiques

Ne pas les contredire sans décision utilisateur explicite :

- Montants en **XAF entiers**, jamais en flottants.
- Calendrier réel en date locale `Africa/Brazzaville` (`DATE`) : durées en mois calendaires (1 semaine = +7 jours ; 1 mois, 3 mois, 6 mois, 1 an = mois calendaires), jour inexistant ramené en fin de mois ; mensuel ancré sur `start_date` ; première échéance en fin de période, dernière échéance = `end_date` ; fin atteinte si `date_locale >= end_date`, retard si `date_locale > due_date` (D-036).
- Durées : 1 semaine, 1 mois, 3 mois, 6 mois, 1 an.
- Fréquences : 1 semaine → journalière ; 1 mois → journalière ou hebdomadaire ; 3/6/12 mois → journalière, hebdomadaire ou mensuelle. `N` = jours pour journalière, `ceil(jours/7)` pour hebdomadaire (dernière période incomplète possible), 3/6/12 pour mensuelle (D-036).
- Objectif demandé ≥ 1 000 XAF (1 semaine) ou ≥ 5 000 XAF (durée supérieure), minimums configurables (`card_settings`) ; montant fixe identique par échéance `ceil(objectif_demandé / N)`, pas de dernière échéance ajustée ; objectif final = `montant × N` (+ solde reporté au renouvellement), affiché et accepté explicitement ; maximum 10 cartes ouvertes non complètes, configurable (D-037).
- Imputation d'un paiement confirmé : échéance impayée la plus ancienne d'abord, puis échéances futures. Minimum d'un paiement = reste dû de l'échéance impayée la plus ancienne ; une échéance future peut être partiellement alimentée ; statuts d'échéance `pending`, `partial`, `paid` ; « toutes échéances payées » = chaque échéance intégralement soldée. Une carte `complete` refuse tout nouveau paiement ; confirmation MTN idempotente et atomique (D-038).
- Trop-perçu au-delà de la dernière échéance → solde crédit **par carte**, sans frais, restitué ou reporté au renouvellement.
- Frais :
  - carte initiale, date de fin atteinte et toutes échéances payées → 3 % ;
  - carte initiale, sinon → 3,5 % ;
  - carte renouvelée, date de fin atteinte et toutes échéances payées → 0 % ;
  - carte renouvelée, sinon → 3,5 %.
  Assiette = `somme(amount_paid) + carried_amount`, solde crédit exclu ; frais arrondis au franc supérieur (D-012, D-028, D-029, D-038, D-040).
- Renouvellement : statut `complete`, `end_date` atteinte, carte ni `closed` ni `renewed`, CGU courantes acceptées ; même durée et fréquence ; nouvelle carte à la date effective du renouvellement ; `base_target_amount` = `target_amount - carried_amount` de l'ancienne carte ; nouvel objectif = solde reporté + objectif de référence ; nouvelles échéances sur l'objectif de référence ; solde crédit reporté séparément, hors objectif et hors frais ; ancienne carte `renewed` ; plafond des cartes applicable, minimums non bloquants (D-013, D-040).
- Statuts carte : `active`, `complete`, `dormant`, `closed`, `renewed`. Dormance après 1 an sans paiement confirmé (référence : date locale du dernier paiement confirmé ou de création) ; `complete` jamais dormante ; `dormant` réactivée par paiement confirmé ou admin (réactivation admin : référence remise à la date de réactivation, auditée), ou passe `complete` ; `closed` dès l'acceptation de la clôture, `closed`/`renewed` terminaux ; rappel mensuel, jamais de fermeture automatique (D-014, D-039).
- CGU versionnées immuables dans `terms_versions` ; publication immédiate en MVP ; création et renouvellement exigent la version courante acceptée (`terms_version` + `accept_terms: true`), `accepted_at` en UTC (D-032, D-041).
- Téléphone = numéro de versement et de retrait, verrouillé après inscription ; modification admin uniquement, auditée.
- Authentification : téléphone + mot de passe ; OTP SMS à l'inscription uniquement.
- Notifications web, interface en français au MVP.
- MVP paiement : MTN MoMo option A (demande de paiement sur le téléphone). Option B et Airtel en versions futures.
- Admin : EasyAdmin, actions sensibles auditées, pas de modification arbitraire des soldes.

## Points encore à préciser avant les phases concernées

Voir `docs/DECISIONS.md` (D-022 est tranchée par D-028 à D-034 ; les points de phase 2 sont tranchés par D-036 à D-041 ; la phase 3 est tranchée par D-042 à D-048) :

- fournisseur VPS, outil de supervision et rétention des sauvegardes (phase 7) ;
- credentials réels MTN MoMo de **production** et activation de la production (phase 3, D-042) : la sandbox a été validée en conditions réelles le 2027-01-01 (D-048) et la documentation officielle confrontée au code (D-047 : endpoints, en-têtes, statuts, `X-Target-Environment` `mtncongo`, XAF en production) ; restent la confirmation de l'acceptation de XAF par MTN Congo, le callback HTTPS public (hôte déclaré dans `providerCallbackHost`), la liste blanche IP et les plages IP des callbacks à obtenir de MTN, et un éventuel tunnel de test webhook ; credentials MTN SMS pour la production (phase 1, D-025) ;
- contenu de la version `v1` des CGU à rédiger et valider avant la mise en production ; fixture en développement/test (D-041).

## Commandes

Depuis `carte2pointage/` (Docker Desktop doit être démarré) :

```bash
cp .env.example .env
docker compose up -d --build postgres redis php frontend nginx
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console app:seed-dev
docker compose up -d
docker compose exec php php bin/console app:create-admin
```

Tests et build (voir `README.md` pour les détails et la base `carte_pointage_test`) :

```bash
docker compose exec php ./vendor/bin/phpunit
docker compose exec frontend npm test
docker compose exec frontend npm run build
```

`backend/tests/bootstrap.php` force `APP_ENV=test` et dérive la base `_test` depuis `DATABASE_URL` ; `services_test.yaml` remplace le sender SMS par `RecordingSmsSender`, le provider de paiement par `FakePaymentProvider` et `rate_limiter_test` isole les limiteurs entre tests. Dernière validation : 117 tests PHPUnit / 673 assertions, 1 test Vitest, build TypeScript/Vite OK.

Docker CLI sous WSL : utiliser `/mnt/c/Program Files/Docker/Docker/resources/bin/docker.exe` depuis un workdir WSL, ou `docker` si intégration WSL active. Les conteneurs s'exécutent via Docker Desktop Windows.

## Organisation prévue

- `backend/` : Symfony (API, domaine, EasyAdmin, tests).
- `frontend/` : React + Vite + TypeScript (PWA).
- `infra/` : Dockerfiles et configurations PHP, Nginx ; le fichier `compose.yaml` est à la racine du projet.
- `docs/` : documentation de référence.
- Les règles pures (échéances, frais, imputation, renouvellement) doivent être isolées dans des services testables sans HTTP ni base de données.
