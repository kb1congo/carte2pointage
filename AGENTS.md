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
- Stack retenue : Symfony 7.4 LTS + PHP 8.4, PostgreSQL, Redis, Symfony Messenger, React + Vite + TypeScript PWA, EasyAdmin, Nginx, Docker Compose.
- Node.js ne tourne pas en production : il sert uniquement au build/dev du frontend.

## Décisions de phase 1 à respecter

- API sans état par JWT `Bearer` signé HS256, stocké dans `localStorage` côté navigateur (D-024) ; risque XSS accepté explicitement, mitigations CSP/échappement exigées. EasyAdmin garde cookie de session + CSRF.
- SMS : `SmsSenderInterface` avec `LogSmsSender` en dev (`SMS_DRIVER=log`) et `MtnSmsSender` (`SMS_DRIVER=mtn`, obligatoire en prod) (D-025).
- CI dans `.github/workflows/ci.yml` du dépôt dédié `carte2pointage`, filtre `backend/**`, `frontend/**` et `.github/workflows/**` (D-035, remplace D-026).
- Frontend phase 1 : squelette uniquement, sans écrans d'auth définitifs (D-027).
- D-022 tranchée : frais arrondis au franc supérieur (D-028), solde reporté inclus dans l'assiette (D-029), réinitialisation mot de passe admin uniquement (D-030), premier admin par commande interactive (D-031), CGU versionnées et archivées (D-032), production VPS Docker Compose avec sauvegardes chiffrées et supervision (D-033), décaissements MTN en échec définitif : tentatives automatiques limitées puis traitement manuel admin (D-034).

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
- Durées : 1 semaine, 1 mois, 3 mois, 6 mois, 1 an.
- Fréquences : 1 semaine → journalière ; 1 mois → journalière ou hebdomadaire ; 3/6/12 mois → journalière, hebdomadaire ou mensuelle.
- Minimum par échéance arrondi au franc supérieur ; dernière échéance ajustée.
- Imputation d'un paiement confirmé : échéance impayée la plus ancienne d'abord, puis échéances futures.
- Trop-perçu au-delà de la dernière échéance → solde crédit **par carte**, sans frais, restitué ou reporté au renouvellement.
- Frais :
  - carte initiale, date de fin atteinte et toutes échéances payées → 3 % ;
  - carte initiale, sinon → 3,5 % ;
  - carte renouvelée, date de fin atteinte et toutes échéances payées → 0 % ;
  - carte renouvelée, sinon → 3,5 %.
- Renouvellement : même durée et fréquence ; nouvel objectif = solde reporté + objectif initial ; nouvelles échéances sur l'objectif initial ; solde crédit reporté.
- Dormance après 1 an sans versement ; rappel mensuel ; carte jamais fermée automatiquement.
- Téléphone = numéro de versement et de retrait, verrouillé après inscription ; modification admin uniquement, auditée.
- Authentification : téléphone + mot de passe ; OTP SMS à l'inscription uniquement.
- Notifications web, interface en français au MVP.
- MVP paiement : MTN MoMo option A (demande de paiement sur le téléphone). Option B et Airtel en versions futures.
- Admin : EasyAdmin, actions sensibles auditées, pas de modification arbitraire des soldes.

## Points encore à préciser avant les phases concernées

Voir `docs/DECISIONS.md` (D-022 est tranchée par D-028 à D-034) :

- fournisseur VPS, outil de supervision et rétention des sauvegardes (phase 7) ;
- credentials réels MTN MoMo / MTN SMS et procédure de tunnel webhook (phase 3) ;
- contenu et versions initiales des CGU (phase 2/4).

## Commandes

Depuis `carte2pointage/` (Docker Desktop doit être démarré) :

```bash
cp .env.example .env
docker compose up -d --build postgres redis php frontend nginx
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose up -d
docker compose exec php php bin/console app:create-admin
```

Tests et build (voir `README.md` pour les détails et la base `carte_pointage_test`) :

```bash
docker compose exec php ./vendor/bin/phpunit
docker compose exec frontend npm test
docker compose exec frontend npm run build
```

`backend/tests/bootstrap.php` force `APP_ENV=test` et dérive la base `_test` depuis `DATABASE_URL` ; `services_test.yaml` remplace le sender SMS par `RecordingSmsSender` et `rate_limiter_test` isole les limiteurs entre tests. Dernière validation : 11 tests PHPUnit / 59 assertions, 1 test Vitest, build TypeScript/Vite OK.

Docker CLI sous WSL : utiliser `/mnt/c/Program Files/Docker/Docker/resources/bin/docker.exe` depuis un workdir WSL, ou `docker` si intégration WSL active. Les conteneurs s'exécutent via Docker Desktop Windows.

## Organisation prévue

- `backend/` : Symfony (API, domaine, EasyAdmin, tests).
- `frontend/` : React + Vite + TypeScript (PWA).
- `infra/` : Dockerfiles et configurations PHP, Nginx ; le fichier `compose.yaml` est à la racine du projet.
- `docs/` : documentation de référence.
- Les règles pures (échéances, frais, imputation, renouvellement) doivent être isolées dans des services testables sans HTTP ni base de données.
