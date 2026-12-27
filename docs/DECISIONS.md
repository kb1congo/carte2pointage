# Journal des décisions — Carte de Pointage

> Ce document conserve **pourquoi** une décision a été prise.
> Les décisions ne sont jamais supprimées : si une décision évolue, son statut devient `Remplacée par D-XXX` et une nouvelle décision est ajoutée.
> Les décisions marquées `À confirmer` ne sont pas encore verrouillées.

## Format

```text
## D-XXX — Titre
- Date :
- Statut : Acceptée | Remplacée par D-XXX | À confirmer
- Contexte :
- Décision :
- Conséquences :
```

---

## D-001 — Positionnement du projet

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le projet vise l'inclusion financière de groupes économiquement modestes.
- **Décision** : Construire une application web mobile-first de contrats d'épargne numériques appelés « cartes de pointage ». Le projet est porté par une société déclarée en République du Congo ; le cadre juridique est considéré comme réglé par le porteur du projet.
- **Conséquences** : Le domaine fonctionnel tourne autour des cartes, échéances, versements, frais, retraits et renouvellements.

## D-002 — Compte marchand central et opérateurs

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Les versements des clients doivent être reçus par la plateforme.
- **Décision** : Utiliser un compte marchand central MTN MoMo. Démarrer le MVP avec MTN MoMo, puis ajouter Airtel Money en V2.
- **Conséquences** : Chaque paiement doit être rattaché à un client et à une carte via une référence unique. La réconciliation est centrale.

## D-003 — Mode de paiement

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le client initie lui-même ses versements.
- **Décision** : MVP en MTN option A : l'application envoie une demande de paiement sur le téléphone du client. L'option B (paiement manuel avec référence) sera complémentaire en version ultérieure. Airtel Money suivra.
- **Conséquences** : L'architecture prévoit une interface `PaymentProvider` et une réconciliation par webhook + polling.

## D-004 — Numéro de téléphone unique et verrouillé

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le numéro sert aux versements et aux retraits.
- **Décision** : Le numéro saisi à l'inscription est utilisé pour les versements et les retraits. Il est verrouillé après inscription ; seul l'administrateur peut le modifier, avec journal d'audit.
- **Conséquences** : Toute modification de numéro est une opération admin tracée.

## D-005 — Authentification et vérification

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le client s'authentifie avec son téléphone.
- **Décision** : Inscription avec nom, téléphone, mot de passe. Vérification du numéro par OTP SMS MTN à l'inscription uniquement. Connexion par téléphone + mot de passe.
- **Conséquences** : Pas d'OTP à chaque connexion. Le SMS de vérification n'est envoyé qu'à l'inscription.

## D-006 — Cartes multiples et indépendance

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Un client peut épargner sur plusieurs objectifs.
- **Décision** : Un client peut avoir plusieurs cartes indépendantes, avec des conditions identiques ou différentes (durée, fréquence, objectif). Le solde crédit est propre à chaque carte et n'est pas mutualisé entre cartes.
- **Conséquences** : Chaque paiement est rattaché à une carte précise ; les soldes et frais sont calculés par carte.

## D-007 — Durées et fréquences des échéances

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le client choisit la durée et la fréquence de ses versements.
- **Décision** :
  - 1 semaine : journalière uniquement ;
  - 1 mois : journalière ou hebdomadaire ;
  - 3 mois : journalière, hebdomadaire ou mensuelle ;
  - 6 mois : journalière, hebdomadaire ou mensuelle ;
  - 1 an : journalière, hebdomadaire ou mensuelle.
- **Conséquences** : La grille et les rappels suivent la fréquence choisie.

## D-008 — Montants et arrondis des échéances

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Les montants doivent rester exacts en XAF, sans décimales.
- **Décision** : Tous les montants sont des entiers XAF. Le minimum par échéance est arrondi au franc supérieur. La dernière échéance est ajustée pour que le total corresponde exactement au montant à financer.
- **Conséquences** : La dernière échéance peut être différente des autres. Les calculs utilisent des entiers.

## D-009 — Imputation des paiements

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Un versement peut arriver avec du retard ou couvrir plusieurs échéances.
- **Décision** : Un paiement confirmé s'impute d'abord sur l'échéance impayée la plus ancienne, puis sur les suivantes, y compris les échéances futures. Le surplus prépaie donc les échéances futures.
- **Conséquences** : La grille peut valider plusieurs cases avec un seul paiement. L'imputation est faite dans une transaction SQL.
- **Remplace** : l'ancienne règle initiale selon laquelle un versement ne comptait que pour une seule échéance et qu'il n'y avait pas de versement anticipé.

## D-010 — Trop-perçu au-delà de la dernière échéance

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Un client peut verser plus que le reste à payer.
- **Décision** : Le trop-perçu au-delà de la dernière échéance devient un solde crédit de la carte.
- **Conséquences** : Le solde crédit doit être suivi séparément de l'épargne de la carte.

## D-011 — Solde crédit

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le solde crédit correspond à de l'argent du client qui dépasse l'objectif.
- **Décision** : Le solde crédit n'est pas soumis aux frais, n'entre pas dans l'objectif, est restitué à la clôture et est reporté en cas de renouvellement.
- **Conséquences** : Le solde crédit est exclu de l'assiette des frais.

## D-012 — Frais de clôture

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : La plateforme prélève des frais sur l'épargne restituée.
- **Décision** :

| Type de carte | Situation | Frais |
|---|---|---|
| Initiale | Date de fin atteinte et toutes les échéances payées | 3 % |
| Initiale | Clôture avant la date de fin, même si toutes les échéances sont payées | 3,5 % |
| Initiale | Date de fin atteinte mais échéances incomplètes | 3,5 % |
| Renouvelée | Date de fin atteinte et toutes les échéances payées | 0 % |
| Renouvelée | Sinon | 3,5 % |

- **Conséquences** : Les 3 % ne s'appliquent qu'une fois, sur la carte initiale, et seulement si le terme est atteint et les échéances complètes. Toute clôture prématurée est à 3,5 %.
- **Remplace** : les anciennes règles « 3 % sur toute clôture » et « 3 % dès que toutes les échéances sont payées, même avant la date de fin ».

## D-013 — Renouvellement

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : À l'échéance, le client peut renouveler au lieu de retirer.
- **Décision** : Le renouvellement est possible lorsque la date de fin est atteinte et que toutes les échéances sont payées. La nouvelle carte conserve durée et fréquence. Nouvel objectif = solde reporté + objectif initial. Les nouvelles échéances portent sur l'objectif initial. Le solde crédit est reporté.
- **Conséquences** : Exemple : 700 XAF → 3 % → 679 XAF reportés → nouvel objectif 1 379 XAF, nouvelles échéances pour 700 XAF. Au renouvellement suivant : 1 379 + 700 = 2 079 XAF.

## D-014 — Dormance

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Un client peut arrêter de verser sans clôturer.
- **Décision** : Après 1 an sans versement, la carte passe en dormant. Un rappel mensuel est envoyé. La carte reste ouverte indéfiniment ; aucune clôture automatique. L'admin peut relancer ou réactiver.
- **Conséquences** : Le statut dormant est distinct de la clôture.
- **Remplace** : la valeur initialement envisagée de 2 ans.

## D-015 — Notifications et langue

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le client doit être informé des échéances et des opérations.
- **Décision** : Notifications web et centre de notifications intégré au MVP. Interface uniquement en français au MVP. SMS de rappel en V2.
- **Conséquences** : La PWA doit gérer le service worker et les permissions de notification.

## D-016 — Administration

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le porteur du projet a besoin d'un back-office simple.
- **Décision** : Utiliser EasyAdmin au démarrage pour l'administration. Le back-office reste simplifié : clients, cartes, paiements, retraits, réconciliation, relance, changement de numéro, réinitialisation, audit.
- **Conséquences** : L'admin est en Twig/EasyAdmin ; le client est en React PWA. Une interface admin React complète pourra venir plus tard.

## D-017 — KYC MVP

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Il faut un niveau de vérification minimal au lancement.
- **Décision** : KYC MVP : nom + numéro de téléphone + OTP.
- **Conséquences** : Pas de pièce d'identité obligatoire au MVP.

## D-018 — Stack backend et frontend

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le développeur maîtrise PHP/Symfony et souhaite une stack sûre et maintenable. Node.js/NestJS avait été envisagé.
- **Décision** : Retenir Symfony 7.4 LTS + PHP 8.4 pour le backend, React + Vite + TypeScript pour le frontend client, EasyAdmin pour l'admin. Node.js n'est pas utilisé comme runtime en production.
- **Conséquences** : La maîtrise de Symfony réduit le risque d'erreurs. La surface d'attaque en production est réduite (Nginx + PHP-FPM + PostgreSQL + Redis).

## D-019 — Base de données

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le domaine financier a besoin de transactions et de contraintes fortes.
- **Décision** : PostgreSQL.
- **Conséquences** : Utilisation de `BIGINT` pour les XAF, `JSONB` pour certains payloads, migrations Doctrine.

## D-020 — Environnement et volume initial

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le développeur est seul et le développement se fait localement.
- **Décision** : Développement local avec Docker Compose. Objectif de lancement : 500 clients. L'hébergement de production sera choisi plus tard.
- **Conséquences** : Architecture simple, sans microservices. Prévoir une cible VPS/Docker pour la production.

## D-021 — Documentation maintenue

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le projet doit pouvoir être repris sans perte de contexte.
- **Décision** : Maintenir `README.md`, `docs/CAHIER_DES_CHARGES.md`, `docs/ARCHITECTURE.md`, `docs/DECISIONS.md` et `docs/PROGRESSION.md` tout au long du développement. `docs/PROGRESSION.md` est mis à jour après chaque phase et avant la fin de chaque session. Les décisions validées ne sont jamais supprimées sans accord.
- **Conséquences** : Chaque session doit vérifier et actualiser la documentation si nécessaire, sans modifier les fonctionnalités uniquement pour la documentation.

## D-022 — Points à confirmer

- **Date** : 2026-12-26
- **Statut** : Acceptée le 2026-12-26 (les sept points ont été tranchés ; voir D-028 à D-034)
- **Contexte** : Certains détails n'ont pas été validés explicitement ou dépendent de la mise en œuvre.
- **Points** :
  - Arrondi des frais : proposition d'arrondir au franc supérieur → **retenu** (D-028).
  - Assiette des frais en cas de clôture prématurée d'une carte renouvelée : proposition d'inclure le solde reporté dans l'assiette → **retenu** (D-029).
  - Réinitialisation de mot de passe au MVP : proposition d'une action admin uniquement → **retenu** (D-030).
  - Commande et procédure de création du premier administrateur : **commande Symfony interactive** (D-031).
  - Politique de versionnement et d'archivage des CGU acceptées : **CGU versionnées et archivées** (D-032).
  - Choix de l'hébergement de production, sauvegardes et supervision : **VPS Docker Compose, sauvegardes chiffrées et supervision** (D-033).
  - Modalités de traitement des décaissements MTN en échec définitif : **tentatives automatiques limitées puis traitement manuel admin** (D-034).
- **Conséquences** : Ces points sont désormais tranchés et repris comme décisions acceptées distinctes.

## D-023 — Compose Docker à la racine

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Le README et les commandes de démarrage utilisent `docker compose` depuis la racine du projet. Le document d'architecture prévoyait initialement `infra/compose.yaml`.
- **Décision** : Placer le fichier `compose.yaml` à la racine de `carte2pointage/`. Les Dockerfiles et configurations des conteneurs restent dans `infra/docker/`.
- **Conséquences** : `docker compose up -d --build` s'exécute depuis la racine du projet sans option supplémentaire. L'architecture et la structure du dépôt sont mises à jour en conséquence.

## D-024 — Authentification API par JWT stocké côté navigateur

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : L'architecture initiale prévoyait une session API en cookie `HttpOnly` avec protection CSRF. Pour le client React, le développeur a choisi une authentification par jeton JWT stocké côté navigateur.
- **Décision** : L'API authentifiée accepte un jeton JWT `Bearer` signé HS256 (`firebase/php-jwt`), avec `JWT_SECRET` et durée de vie `JWT_TTL` configurable. Le frontend stocke le jeton dans `localStorage` afin de conserver la session entre les visites (choix précisé ici parmi `localStorage`/`sessionStorage`). L'API reste sans état et sans session ; le logout client supprime simplement le jeton local. EasyAdmin conserve son propre mécanisme de session par cookie et protection CSRF.
- **Conséquences** :
  - Le jeton est exposé en cas de XSS ; l'acceptation de ce risque est explicite. Les mitigations attendues sont une politique CSP stricte, l'échappement systématique des contenus, aucune injection HTML non sûre et une durée de vie limitée du jeton.
  - Les endpoints API ne nécessitent pas de jeton CSRF ; les formulaires et l'admin EasyAdmin gardent leur protection CSRF.
  - Le changelog/documentation et le code utilisent `Authorization: Bearer <token>`.

## D-025 — SMS : adaptateur journal en développement, MTN SMS ensuite

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Les credentials MTN SMS ne sont pas encore disponibles en développement.
- **Décision** : Introduire `SmsSenderInterface`. En développement, `SMS_DRIVER=log` utilise `LogSmsSender` qui journalise le SMS (dont le code OTP) sans appel externe. Un adaptateur `MtnSmsSender` est prévu pour la configuration MTN ; `SMS_DRIVER=mtn` l'active. En production, `SMS_DRIVER=mtn` est obligatoire.
- **Conséquences** : Les tests utilisent un adaptateur d'enregistrement en mémoire. Les credentials MTN SMS restent des variables d'environnement à fournir en phase 3/production.

## D-026 — CI GitHub Actions à la racine du dépôt parent

- **Date** : 2026-12-26
- **Statut** : Remplacée par D-035 (2026-12-27)
- **Contexte** : Le dépôt Git parent contient plusieurs projets indépendants ; la CI ne doit pas être déclenchée par les autres projets.
- **Décision** : Placer le workflow dans `/mnt/d/Projets/.github/workflows/carte2pointage-ci.yml`, déclenché sur les chemins `carte2pointage/**` et le workflow lui-même. Le job backend utilise PHP 8.4, PostgreSQL 17, Redis 7, les migrations Doctrine et PHPUnit ; le job frontend utilise Node.js 24, le build TypeScript/Vite et Vitest.
- **Conséquences** : Les autres projets du dépôt parent ne sont pas modifiés. Le workflow est le seul fichier ajouté hors de `carte2pointage/`.

## D-027 — Périmètre du frontend en phase 1

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Les parcours d'authentification définitifs seront construits en phase 4.
- **Décision** : En phase 1, créer uniquement un squelette React + Vite + TypeScript avec page d'accueil temporaire, route 404, proxy de développement vers l'API/admin, configuration Vitest et test de fumée. Aucun écran d'authentification définitif n'est construit en phase 1.
- **Conséquences** : Le socle frontend est prêt pour la phase 4 sans figer l'UX des parcours.

## D-028 — Arrondi des frais au franc supérieur

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Point 1 de D-022.
- **Décision** : Les frais de clôture sont arrondis au franc XAF supérieur.
- **Conséquences** : Aucun montant fractionnaire n'est conservé ; les calculs de frais manipulent des entiers.

## D-029 — Assiette des frais incluant le solde reporté

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Point 2 de D-022.
- **Décision** : L'assiette des frais inclut le solde reporté dans le cas d'une clôture prématurée d'une carte renouvelée. Le solde crédit reste exclu de l'assiette.
- **Conséquences** : L'assiette correspond à l'épargne restituée (échéances payées, y compris le solde reporté d'un renouvellement).

## D-030 — Réinitialisation de mot de passe réservée à l'administrateur au MVP

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Point 3 de D-022.
- **Décision** : Au MVP, la réinitialisation de mot de passe est une action administrateur auditée. Une réinitialisation autonome par OTP SMS est prévue en version ultérieure.
- **Conséquences** : Aucun parcours public de mot de passe oublié n'est exposé au MVP.

## D-031 — Création du premier administrateur par commande interactive

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Point 4 de D-022.
- **Décision** : Le premier administrateur est créé par la commande Symfony interactive `php bin/console app:create-admin`, en environnement de développement ou de production. Les administrateurs créés ainsi sont marqués téléphone vérifié et `ROLE_ADMIN`.
- **Conséquences** : Aucun compte administrateur par défaut n'est livré dans le code ou les migrations.

## D-032 — CGU versionnées et archivées

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Point 5 de D-022.
- **Décision** : Les conditions générales d'utilisation sont versionnées ; chaque version acceptée est archivée et la carte enregistre la version et la date d'acceptation.
- **Conséquences** : Une modification des CGU crée une nouvelle version sans écraser les preuves d'acceptation antérieures.

## D-033 — Cible de production : VPS Docker Compose avec sauvegardes chiffrées et supervision

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Point 6 de D-022.
- **Décision** : La cible de production est un VPS avec Docker Compose, Nginx/TLS, PostgreSQL, Redis, workers et scheduler. Les sauvegardes PostgreSQL sont chiffrées et leur restauration est testée ; la supervision est mise en place avant le pilote.
- **Conséquences** : Les détails d'exploitation (fournisseur, outil de supervision, rétention) restent à préciser en phase 7 sans remettre en cause la cible.

## D-034 — Décaissements MTN en échec définitif

- **Date** : 2026-12-26
- **Statut** : Acceptée
- **Contexte** : Point 7 de D-022.
- **Décision** : Un décaissement MTN en échec définitif fait l'objet de tentatives automatiques limitées, puis d'un traitement manuel par l'administrateur.
- **Conséquences** : Le retrait ne reste pas bloqué indéfiniment en file automatique ; l'admin dispose d'une action de relance/traitement tracée dans l'audit.

## D-035 — Dépôt Git dédié et workflow CI à la racine du projet

- **Date** : 2026-12-27
- **Statut** : Acceptée
- **Contexte** : Le projet était développé dans un sous-dossier du dépôt Git parent partagé avec d'autres applications. Il dispose désormais de son propre dépôt distant GitHub `carte2pointage`, afin d'isoler son historique, ses branches et sa CI.
- **Décision** : Le dossier `carte2pointage/` est un dépôt Git autonome dont le remote `origin` est `https://github.com/kb1congo/carte2pointage.git`, sur la branche `main`. Le workflow CI est déplacé dans `.github/workflows/ci.yml` à la racine de ce dépôt, avec un filtre de chemins `backend/**`, `frontend/**` et `.github/workflows/**`, et des `working-directory` relatifs à la racine du projet. Le dossier est ignoré localement dans le dépôt parent via `/mnt/d/Projets/.git/info/exclude`.
- **Conséquences** : D-026 est remplacée. Le workflow ne dépend plus de l'arborescence `carte2pointage/` du dépôt parent ; les autres projets du dossier parent restent hors du dépôt `carte2pointage`. Le secret JWT de test de la CI doit compter au moins 32 octets pour HS256 (`firebase/php-jwt` v7).

---

## Décisions remplacées (archive)

## D-S01 — Pas de versement anticipé

- **Date** : 2026-12-26
- **Statut** : Remplacée par D-009 et D-010
- **Décision initiale** : Un versement supérieur au minimum ne comptait que pour une seule échéance, sauf en cas de retard. Le surplus restait conservé jusqu'à la clôture.
- **Raison du remplacement** : Le comportement validé ensuite est plus simple et plus utile : le surplus prépaie les échéances futures ; seul le dépassement de la dernière échéance devient un solde crédit.

## D-S02 — Frais de 3 % avant la date de fin

- **Date** : 2026-12-26
- **Statut** : Remplacée par D-012
- **Décision initiale** : 3 % si toutes les échéances étaient payées, même avant la date de fin ; 3,5 % en cas de rupture.
- **Raison du remplacement** : Toute clôture avant la date de fin est désormais considérée comme prématurée et soumise à 3,5 %.

## D-S03 — Dormance après 2 ans

- **Date** : 2026-12-26
- **Statut** : Remplacée par D-014
- **Décision initiale** : Passage en dormant après 2 ans d'inactivité.
- **Raison du remplacement** : Délai corrigé à 1 an d'inactivité.

## D-S04 — Stack NestJS évoquée

- **Date** : 2026-12-26
- **Statut** : Remplacée par D-018
- **Décision initiale** : Node.js/NestJS était envisagé pour des raisons de sécurité.
- **Raison du remplacement** : Symfony offre une sécurité au moins équivalente, est déjà maîtrisé par le développeur, et évite un runtime Node en production.
