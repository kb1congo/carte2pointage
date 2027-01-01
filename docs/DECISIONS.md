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
- **Statut** : Remplacée par D-037 (2026-12-27)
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
- **Note** : l'exemple chiffré est antérieur au minimum de D-037 (qui remplace D-008) ; voir D-040 pour l'exemple consolidé avec échéances fixes et solde crédit.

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

## D-036 — Calendrier réel, ancrage des dates et nombre d'échéances

- **Date** : 2026-12-27
- **Statut** : Acceptée
- **Contexte** : Les durées et fréquences doivent produire des dates déterministes et un nombre d'échéances explicite, sans dérive lors des fins de mois, des années bissextiles ou des semaines incomplètes. Précise D-007.
- **Décision** :
  - **Fuseau et stockage** : les dates métier (`start_date`, `end_date`, `due_date`) sont calculées et comparées en date locale `Africa/Brazzaville` et stockées en `DATE` ; les horodatages techniques restent en UTC. `start_date` est la date locale de création de la carte.
  - **Période de validité** : `end_date` est incluse. La date de fin est atteinte dès `date_locale_aujourd_hui >= end_date` ; une échéance est en retard uniquement lorsque `date_locale_aujourd_hui > due_date`.
  - **Calcul de `end_date`** : ajout de mois calendaires ancré sur le jour de `start_date`, avec repli sur le dernier jour du mois cible si le jour n'existe pas (`jour = min(jour(start_date), dernier_jour_du_mois_cible)`). Durées : 1 semaine = `start_date + 7 jours` ; 1 mois = `+1 mois` ; 3 mois = `+3 mois` ; 6 mois = `+6 mois` ; 1 an = `+12 mois`. Exemples : 31 janvier + 1 mois = 28/29 février ; 29 février + 1 an = 28 février.
  - **Première et dernière échéances** : la première échéance est toujours à la fin de la première période, jamais le jour de la création ; la dernière échéance correspond exactement à `end_date`.
  - **Fréquence journalière** : échéances à `start_date + 1 jour` jusqu'à `end_date` ; `N = D`, nombre de jours entre `start_date` et `end_date`.
  - **Fréquence hebdomadaire** : `N = ceil(D / 7)` ; pour `k = 1 … N-1`, `due_date = start_date + 7 × k` ; la dernière échéance est exactement `end_date`. La dernière période est incomplète lorsque `D` n'est pas un multiple de 7 ; sa durée est `r = D - 7 × (N - 1)`, avec `1 ≤ r ≤ 7`.
  - **Fréquence mensuelle** : uniquement pour 3, 6 ou 12 mois ; `N = 3`, `6` ou `12` ; pour `k = 1 … N`, `due_date = ajouterMois(start_date, k)`. Chaque date est calculée directement depuis `start_date`, jamais depuis l'échéance précédente, afin d'éviter toute dérive (31 janvier → 28 février → 31 mars → 30 avril).
  - **Disponibilité des fréquences** : le catalogue des durées est fermé (1 semaine, 1 mois, 3 mois, 6 mois, 1 an) ; aucune durée intermédiaire entre 1 semaine et 1 mois n'existe. Pour 1 semaine, la fréquence est obligatoirement journalière (7 échéances). Les fréquences trimestrielle, semestrielle et annuelle ne sont pas proposées au MVP. Toute combinaison hors de la matrice ci-dessous est refusée par l'API et l'interface. Le devis renvoie le nombre `N` et la liste des dates d'échéance.
  - **Nombre d'échéances par durée et fréquence** :

| Durée | Date de fin | Fréquence | Nombre `N` d'échéances |
|---|---|---|---|
| 1 semaine | `start + 7 jours` | journalière | 7 |
| 1 mois | `start + 1 mois` | journalière | 28 à 31 (`D`) |
| 1 mois | `start + 1 mois` | hebdomadaire | 4 ou 5 (`ceil(D / 7)`) |
| 3 mois | `start + 3 mois` | journalière | 89 à 92 (`D`) |
| 3 mois | `start + 3 mois` | hebdomadaire | 13 ou 14 (`ceil(D / 7)`) |
| 3 mois | `start + 3 mois` | mensuelle | 3 |
| 6 mois | `start + 6 mois` | journalière | 181 à 184 (`D`) |
| 6 mois | `start + 6 mois` | hebdomadaire | 26 ou 27 (`ceil(D / 7)`) |
| 6 mois | `start + 6 mois` | mensuelle | 6 |
| 1 an | `start + 12 mois` | journalière | 365 ou 366 (`D`) |
| 1 an | `start + 12 mois` | hebdomadaire | 53 |
| 1 an | `start + 12 mois` | mensuelle | 12 |

  - **Exemples** : `start_date = 2027-01-31`, 1 mois, journalière → `end_date = 2027-02-28`, `N = 28`. Même date, hebdomadaire → `D = 28`, `N = 4`, échéances les 7, 14, 21 et 28 février. `start_date = 2027-01-30`, 1 mois, hebdomadaire → `D = 29`, `N = 5`, échéances les 6, 13, 20, 27 février et le 28 février (dernière période de 1 jour). `start_date = 2027-01-31`, 3 mois, mensuelle → `end_date = 2027-04-30`, `N = 3`, échéances les 28 février, 31 mars et 30 avril. `start_date = 2028-02-29`, 1 an, mensuelle → `end_date = 2029-02-28`, `N = 12`. `start_date = 2027-01-01`, 1 an, hebdomadaire → `D = 365`, `N = 53`, 52 échéances jusqu'au 31 décembre 2027 puis le 1er janvier 2028.
- **Conséquences** : Un mois calendaire peut compter 28, 29, 30 ou 31 jours ; une durée d'un mois n'est pas une durée fixe de 30 jours. Le nombre d'échéances `N` conditionne le montant fixe de D-037. Les calculs sont testés sur les fins de mois, les années bissextiles, les semaines incomplètes et le fuseau Africa/Brazzaville.

## D-037 — Objectif demandé, objectif final ajusté, minimums et plafond configurables

- **Date** : 2026-12-27
- **Statut** : Acceptée — remplace D-008 ; précise D-006
- **Contexte** : Toutes les échéances d'une carte doivent avoir un montant identique pour simplifier la lecture du client. L'objectif final devient donc un multiple du nombre d'échéances. Les minimums d'épargne et le nombre maximal de cartes doivent être modifiables par l'administrateur sans intervention technique.
- **Décision** :
  - **Montants fixes** : pour une carte initiale, soit `requested_target_amount` l'objectif demandé (entier XAF) et `N` le nombre d'échéances (D-036) :
    - `installment_amount = ceil(requested_target_amount / N)` (calcul entier, arrondi au franc supérieur) ;
    - `base_target_amount = installment_amount × N` ;
    - `carried_amount = 0` pour une carte initiale ;
    - `target_amount = base_target_amount + carried_amount` = objectif final ajusté contractuel.
    Toutes les échéances portent exactement `installment_amount` ; la dernière échéance n'est plus ajustée séparément (D-008 remplacée). Pour une carte renouvelée, `requested_target_amount` est `NULL` et la carte reprend `base_target_amount` de l'ancienne carte (D-040).
  - **Traçabilité** : la carte conserve `requested_target_amount` (`NULL` pour un renouvellement), `installment_count` (`N`), `installment_amount`, `base_target_amount`, `carried_amount` et `target_amount`. Invariants : `target_amount = base_target_amount + carried_amount` ; `base_target_amount = installment_amount × installment_count` ; somme des `amount_due` des échéances = `base_target_amount`.
  - **Minimums par durée** : 1 semaine → **1 000 XAF** par défaut ; durée supérieure à 1 semaine (1 mois, 3 mois, 6 mois, 1 an) → **5 000 XAF** par défaut. Le minimum est contrôlé sur **l'objectif demandé** (`requested_target_amount`) ; l'objectif final étant toujours ≥ l'objectif demandé, il respecte automatiquement le minimum. Une demande inférieure est refusée avec indication du minimum applicable et de l'objectif final qui aurait été obtenu.
  - **Configuration administrateur** : les valeurs `minimum_weekly_amount` (1 000), `minimum_long_amount` (5 000) et `max_open_incomplete_cards` (10) sont stockées dans une table `card_settings` (ligne unique), éditables dans EasyAdmin via un écran « Paramètres des cartes » en modification seule (pas de création ni suppression), avec validation d'entiers strictement positifs et journal d'audit des valeurs avant/après. Les modifications s'appliquent aux nouvelles demandes et créations sans recalculer les cartes existantes. Un contrôle de dépassement `BIGINT`/entier est effectué à la création ; aucun plafond métier n'est fixé en phase 2.
  - **Validation visible et acceptation explicite** : avant la saisie de l'objectif, le client voit le minimum applicable à la durée choisie (un message explicite signale tout montant inférieur sans l'ajuster silencieusement). Avant confirmation, il voit le minimum applicable, `N` et l'aperçu des dates, `installment_amount`, l'objectif final ajusté et l'écart avec l'objectif demandé, avec l'explication de l'arrondi. Aucun ajustement n'est silencieux. Un endpoint de devis (`POST /api/cards/quote`) retourne cette offre ; `POST /api/cards` exige l'objectif final accepté (`accepted_target_amount`) et un indicateur explicite (`accept_adjusted_target: true`). Le serveur recalcule avec les paramètres courants ; en cas d'écart entre l'objectif accepté et le recalcul, ou si le minimum n'est plus respecté, il refuse et renvoie la nouvelle offre à valider. L'acceptation est tracée (montants demandé/accepté, nombre d'échéances, montant fixe, date, audit).
  - **Limite de cartes** : maximum **10 cartes ouvertes non complètes** (`active` ou `dormant`) par client, configurable ; `complete`, `closed` et `renewed` ne sont pas comptées. Contrôle transactionnel à la création pour éviter les créations concurrentes.
  - **Renouvellement** : les minimums ne bloquent pas un renouvellement (l'objectif de référence est conservé) ; le plafond des cartes ouvertes non complètes s'applique en revanche à la nouvelle carte, qui devient `active`.
- **Conséquences** : Exemples : 1 semaine, 7 échéances journalières, objectif demandé 1 000 XAF → `ceil(1 000 / 7) = 143 XAF` par échéance, objectif final `143 × 7 = 1 001 XAF`. 1 mois de 31 jours, 31 échéances journalières, objectif demandé 5 000 XAF → `ceil(5 000 / 31) = 162 XAF`, objectif final `5 022 XAF` (écart +22). 1 an journalier (365 échéances), objectif demandé 5 000 XAF → `ceil(5 000 / 365) = 14 XAF`, objectif final `5 110 XAF`. Une demande de 4 999 XAF pour une durée supérieure à 1 semaine est refusée (minimum 5 000), même si l'arrondi aurait produit un objectif final supérieur. La table `card_settings`, le service central de lecture/validation et l'écran EasyAdmin sont requis.

## D-038 — Paiements, imputation partielle, idempotence et assiette des frais

- **Date** : 2026-12-27
- **Statut** : Acceptée
- **Contexte** : L'imputation successive d'un paiement peut laisser une échéance partiellement alimentée. Les notifications MTN peuvent être répétées ou arriver concurremment à la réconciliation. Il faut garantir l'unicité comptable et éviter tout double comptage. Précise D-009, D-010 et D-011.
- **Décision** :
  - **Montant minimum** : le minimum d'un paiement est le reste dû de l'échéance impayée la plus ancienne (`amount_due - amount_paid`). Un montant inférieur est refusé avec indication du minimum attendu. Un paiement supérieur ou égal au minimum s'impute chronologiquement sur les échéances non soldées (la plus ancienne d'abord, puis les suivantes, y compris futures).
  - **Échéances partielles** : une échéance peut être partiellement alimentée lorsque le paiement dépasse le reste dû de l'échéance courante sans suffire pour la suivante. Statuts : `pending` (`amount_paid = 0`), `partial` (`0 < amount_paid < amount_due`), `paid` (`amount_paid = amount_due`). « Toutes échéances payées » signifie que chaque échéance est intégralement soldée (`amount_paid == amount_due`).
  - **Solde crédit** : le surplus au-delà de la dernière échéance devient un solde crédit de la carte, suivi séparément.
  - **Carte déjà `complete`** : toute nouvelle demande de paiement est refusée ; les paiements restent possibles tant qu'au moins une échéance n'est pas soldée. Un paiement dépassant la dernière échéance crée le solde crédit dans la transaction qui termine la carte.
  - **Confirmations tardives ou concurrentes** : une confirmation MTN (ou un événement) arrivant après le passage de la carte à `complete`, `closed` ou `renewed` est placée en anomalie/quarantaine, sans crédit automatique, sans nouvelle imputation et sans réouverture de la carte ; elle est traitée par l'administrateur (remboursement ou décision tracée). Le statut de la carte est vérifié dans la transaction de confirmation. Un montant nul ou négatif est refusé.
  - **Idempotence** : identifiant de transaction fournisseur unique et contraintes d'unicité sur la référence externe de l'intention, l'identifiant de transaction et l'identifiant d'événement webhook. La confirmation est une transition unique (`pending → confirmed`) exécutée dans une transaction SQL avec verrouillage ou mise à jour conditionnelle. Un paiement déjà confirmé ou un événement déjà traité renvoie le résultat existant sans nouvelle imputation, sans nouveau crédit et sans nouvelle écriture. Le webhook et le job de réconciliation utilisent le même service de confirmation idempotent. Confirmation, imputation, solde crédit, mise à jour des statuts et grand livre sont atomiques. Une confirmation MTN dont le montant ou la carte ne correspond pas à l'intention est mise en anomalie/quarantaine sans crédit automatique et traitée par l'administrateur.
  - **Cohérence comptable** : invariants vérifiés par le domaine et les tests : `0 ≤ amount_paid ≤ amount_due` ; `paiement.amount = somme(imputations du paiement) + part versée en solde crédit` ; par carte, `solde_crédit + somme(amount_paid) = solde_crédit_initial + somme(paiements confirmés de la carte)`, où `solde_crédit_initial` inclut le solde crédit transféré d'une éventuelle carte précédente lors d'un renouvellement (le solde crédit transféré n'est pas un paiement).
  - **Assiette des frais** : `somme(amount_paid des échéances) + carried_amount`, solde crédit exclu (D-029 maintenue). `carried_amount` est un champ distinct, jamais inclus dans `amount_paid` ; il est compté une seule fois. Aucun frais n'est appliqué deux fois dans un même événement ; les montants partiellement imputés font partie de l'assiette.
- **Conséquences** : Exemple : 3 échéances de 500 XAF ; paiement de 500 XAF → échéance 1 `paid` ; paiement de 700 XAF → échéance 2 `paid` (500) et échéance 3 `partial` (200) ; paiement de 800 XAF → 300 XAF soldent l'échéance 3 et 500 XAF deviennent solde crédit. Total reçu 2 000 = 1 500 imputés + 500 crédit. L'assiette des frais reste 1 500 XAF. En clôture prématurée d'une carte renouvelée, D-029 continue d'appliquer 3,5 % sur l'assiette incluant le solde reporté ; cette pénalité est un événement distinct, sans double comptage dans une même assiette.

## D-039 — Statuts, transitions et dormance

- **Date** : 2026-12-27
- **Statut** : Acceptée
- **Contexte** : La carte complète, la dormance et les cartes terminées doivent avoir des comportements disjoints. Précise D-014.
- **Décision** :
  - **Statuts** : `active` (ouverte avec au moins une échéance non entièrement payée, hors dormance), `complete` (toutes les échéances intégralement payées, même avant `end_date`), `dormant` (non complète sans paiement confirmé depuis 1 an), `closed` (clôturée, terminale), `renewed` (remplacée par une nouvelle carte, terminale).
  - **Référence de dormance** : date locale `Africa/Brazzaville` du dernier paiement confirmé, ou date locale de création en l'absence de paiement confirmé. Les paiements en attente, échoués ou annulés ne comptent pas. Pour une carte issue d'un renouvellement, la référence initiale est la date locale de création de la nouvelle carte (date effective du renouvellement), et non le dernier paiement de l'ancienne carte. « 1 an » = 12 mois calendaires avec repli D-036 (ex. 29 février 2028 → 28 février 2029). Le passage en dormant intervient lorsque `date_locale_aujourd_hui >= référence + 1 an` ; un job quotidien effectue le passage et déclenche la notification.
  - **Transitions** :

| État de départ | Événement | État d'arrivée |
|---|---|---|
| Création | Création validée | `active` |
| `active` | Paiement confirmé soldant toutes les échéances | `complete` |
| `active` | Date ≥ référence + 1 an, non complète | `dormant` |
| `dormant` | Paiement confirmé ne soldant pas toutes les échéances | `active` |
| `dormant` | Paiement confirmé soldant toutes les échéances | `complete` |
| `dormant` | Réactivation administrative | `active` |
| `active`, `complete`, `dormant` | Demande de clôture acceptée | `closed` |
| `complete` | Renouvellement exécuté à/après `end_date` | `renewed` (nouvelle carte `active`) |

  - **Effets des événements** : un paiement confirmé met à jour la référence de dormance à sa date locale. La réactivation administrative remet également la référence de dormance à la date locale de réactivation, avec journal d'audit, afin d'éviter un retour immédiat en dormant.
  - **Clôture** : la carte passe à `closed` dès l'acceptation de la demande de clôture, ce qui bloque immédiatement paiements et renouvellement ; le statut du décaissement MTN est suivi séparément dans `withdrawals`. En cas d'échec, l'administrateur relance ou traite le décaissement (D-034) sans rouvrir la carte.
  - Une carte `complete` ne devient jamais `dormant` ; elle reste ouverte, peut être clôturée à tout moment ou renouvelée lorsque `end_date` est atteinte. Une carte `dormant` peut être clôturée, payer, être réactivée par l'admin ou passer `complete`, mais ne peut pas être renouvelée tant qu'elle n'est pas complète.
  - `closed` et `renewed` sont terminaux : aucun paiement, aucune réactivation, aucun renouvellement.
- **Conséquences** : La dormance est un état de relance, pas une fermeture ; une carte dormante peut être réactivée par un paiement confirmé ou par l'admin, avec remise à zéro tracée de la référence. Les cartes complètes ne sont pas comptées dans la limite des cartes ouvertes non complètes.

## D-040 — Renouvellement : conditions, calcul et exemple financier

- **Date** : 2026-12-27
- **Statut** : Acceptée
- **Contexte** : Le renouvellement doit être calculable dès la phase 2 sans exécuter encore les opérations financières de phase 5. Le modèle à échéances fixes de D-037 impose de distinguer l'objectif de référence financé par les échéances et l'objectif final incluant le report. Précise D-013.
- **Décision** :
  - **Découpage** : en phase 2, domaine pur `RenewalCalculator`, table `card_renewals` et endpoint de devis `GET /api/cards/{id}/renewal-quote` ; en phase 5, exécution via `POST /api/cards/{id}/renew` avec transaction financière, grand livre, passage de l'ancienne carte à `renewed`, création de la nouvelle carte et transfert du solde crédit.
  - **Conditions** : carte au statut `complete` (toutes échéances intégralement payées), `end_date` atteinte (`date_locale_aujourd_hui >= end_date`, date de fin incluse), carte ni `closed` ni `renewed`, et acceptation de la version courante des CGU pour la nouvelle carte. Une carte complète avant `end_date` peut attendre l'échéance ou être clôturée avec les frais applicables.
  - **Calcul** : soit `paid_old = somme(amount_paid des échéances)`, `carried_old = carried_amount`, `assiette = paid_old + carried_old`, `credit_old = credit_balance`, `base_old = target_amount - carried_amount = somme des amount_due`, `frais = ceil(taux × assiette)`. Taux au renouvellement : 3 % pour une carte initiale, 0 % pour une carte renouvelée (conditions terme + échéances complètes remplies). Alors `carried_new = assiette - frais`, `base_new = base_old` (même durée, même fréquence, donc même `N` et même `installment_amount`, car `base_old` est un multiple de `N`), `target_new = carried_new + base_new`, `credit_new = credit_old` séparé. Le **montant restant à épargner** au démarrage est `base_new` (somme des nouvelles échéances), et non `target_new`.
  - **Nouvelle carte** : même durée et même fréquence ; commence à la **date effective du renouvellement** (date locale), jamais à l'ancienne `end_date`, pour éviter des retards rétroactifs ; `requested_target_amount = NULL` ; `base_target_amount = base_new` ; `installment_amount` inchangé ; `installment_count = N` ; `carried_amount = carried_new` ; `target_amount = target_new`. Le solde crédit est transféré séparément, hors objectif, hors échéances et hors assiette.
  - **Garanties** : `carried_old` est déjà net de frais du renouvellement précédent ; il est inclus une seule fois dans l'assiette via `carried_old` et jamais dans `paid_old`. Les nouvelles échéances ne portent que sur `base_new` : le client ne ré-épargne pas le solde reporté. Aucun frais sur le solde crédit. La nouvelle carte n'est pas refacturée immédiatement sur le report. `card_renewals` conserve carte d'origine, nouvelle carte, objectif de référence `base`, solde reporté, solde crédit reporté, frais et date effective.
  - **Solde crédit au renouvellement et à la clôture** : `credit_new = credit_old` est transféré vers la nouvelle carte dans le champ distinct `credit_balance` ; `credit_old` devient 0. Il n'est jamais ajouté à `carried_amount`, `base_target_amount`, `target_amount` ni aux échéances, et n'entre jamais dans l'assiette des frais. Le transfert n'est pas un paiement et ne crée aucune imputation. À la clôture de la nouvelle carte : `assiette = somme(amount_paid) + carried_amount` ; `frais = arrondi_supérieur(taux × assiette)` ; `montant restitué = (assiette - frais) + credit_balance`. Le solde crédit est ajouté une seule fois, hors frais. Le client voit distinctement l'épargne reportée, le reste à épargner (`base_target_amount`), l'objectif final (`target_amount`) et le solde crédit séparé.
  - **Exemple de clôture de la nouvelle carte** : après le renouvellement ci-dessus, le client paie les 7 nouvelles échéances (1 001 XAF) puis clôture à terme : assiette = `1 001 + 970 = 1 971 XAF`, frais 0 % (carte renouvelée à terme et complète), montant restitué = `1 971 + 50 = 2 021 XAF`. Variante de clôture prématurée après 3 échéances payées (429 XAF) : assiette = `429 + 970 = 1 399 XAF`, frais 3,5 % = `ceil(48,965)` = 49 XAF, épargne nette = 1 350 XAF, montant restitué = `1 350 + 50 = 1 400 XAF` ; D-029 reste appliquée au solde reporté, le solde crédit restant exclu.
  - **Plafond de cartes** : le plafond des cartes ouvertes non complètes (D-037) s'applique à la nouvelle carte `active` ; les minimums ne bloquent pas le renouvellement.
  - **Exemple complet** : carte initiale, 1 semaine, journalière (`N = 7`), objectif demandé 1 000 XAF → `installment_amount = ceil(1 000 / 7) = 143 XAF`, objectif final `143 × 7 = 1 001 XAF`. Les 7 échéances sont payées (1 001 XAF) et un versement supplémentaire de 50 XAF est porté en solde crédit. À la date de fin, la carte est complète : assiette = 1 001 XAF ; frais 3 % = `ceil(30,03)` = 31 XAF ; solde reporté = 970 XAF ; solde crédit conservé séparément = 50 XAF ; objectif de référence de la nouvelle carte = 1 001 XAF ; nouvel objectif final = `970 + 1 001 = 1 971 XAF` ; nouvelles échéances = `7 × 143 = 1 001 XAF` ; montant restant à épargner = 1 001 XAF ; solde crédit reporté séparé = 50 XAF. Vérification : valeur nette ancienne carte = `1 001 + 50 - 31 = 1 020` = 970 reportés + 50 crédit ; nouvelle carte à terme = `1 971 + 50 = 2 021 = 1 020 + 1 001` nouveaux versements.
  - **Deuxième renouvellement** : carte renouvelée complète à terme, 1 001 XAF versés et 970 XAF reportés → assiette = 1 971 XAF ; frais 0 % ; nouveau solde reporté = 1 971 XAF ; objectif de référence toujours 1 001 XAF ; nouvel objectif final = 2 972 XAF ; nouvelles échéances = 7 × 143 = 1 001 XAF ; restant à épargner = 1 001 XAF ; crédit 50 XAF toujours séparé.
- **Conséquences** : L'ancienne carte passe à `renewed` lors de l'exécution en phase 5. Un renouvellement tardif ne crée pas rétroactivement des retards. Le calcul pur est testable en phase 2 ; les transferts de soldes et écritures sont atomiques en phase 5.

## D-041 — CGU versionnées, immuables et version courante

- **Date** : 2026-12-27
- **Statut** : Acceptée
- **Contexte** : D-032 exige des CGU versionnées et archivées ; il faut préciser le stockage, l'immuabilité et le contrôle à la création comme au renouvellement. Précise D-032.
- **Décision** :
  - **Table `terms_versions`** : `id`, `version` unique (ex. `v1`), `content`, `content_hash` (SHA-256 du contenu stocké, calculé par le serveur), `effective_at` (UTC), `created_at` (UTC), éventuellement `created_by`. Une version publiée est **immuable** : ni modification ni suppression ; toute évolution crée une nouvelle version. L'immuabilité est garantie au niveau applicatif (Doctrine/EasyAdmin) et, si possible, par contrainte ou trigger PostgreSQL.
  - **Version courante** : version ayant l'`effective_at` le plus récent tel que `effective_at <= maintenant` (UTC), départagée par `id` décroissant en cas d'égalité (`effective_at DESC, id DESC`). En MVP, la publication est immédiate : pas de brouillon ni de publication différée ; toute nouvelle version créée par l'administrateur devient la version courante.
  - **Acceptation** : `cards` porte `terms_version_id` et `accepted_at` (UTC). Le contenu exact accepté reste archivé dans `terms_versions`. `GET /api/terms/current` expose version, contenu, hash et date d'effet.
  - **Contrôle** : `POST /api/cards` et `POST /api/cards/{id}/renew` exigent `terms_version` et une acceptation explicite (`accept_terms: true`). Le serveur vérifie à nouveau dans la transaction que la version est la version courante ; en cas de changement entre l'affichage et la validation, il refuse et renvoie la version courante à accepter.
  - **Contenu juridique** : le texte définitif de `v1` doit être rédigé et validé avant la mise en production ; aucun texte juridique provisoire n'est publié en production. En développement et test, une fixture est autorisée.
- **Conséquences** : Les preuves d'acceptation restent rattachées à un texte exact et ne sont jamais écrasées. Un client ayant accepté une version obsolète doit accepter la version courante avant de créer ou renouveler une carte. L'écran admin des CGU permet de créer une nouvelle version, sans édition ni suppression des versions publiées.

## D-042 — Contrat du fournisseur de paiement MTN MoMo Collections (sandbox / production)

- **Date** : 2026-12-30
- **Statut** : Acceptée
- **Contexte** : La phase 3 doit intégrer MTN MoMo Collections (option A, demande de paiement sur le téléphone) sans jamais confondre acceptation technique et encaissement, et sans bloquer le développement sur des credentials absents (D-025 pour le parallèle SMS).
- **Décision** :
  - **Contrat** : interface `PaymentProviderInterface` avec deux opérations de paiement — `requestCollection(CollectionRequest)` (demande de paiement) et `getCollectionStatus(reference)` (lecture du statut) — plus les opérations de décaissement de la phase 5 (`disburse`, `getDisbursementStatus`) au moment de leur implémentation. Le contrat est isolé du domaine : le domaine ne connaît ni HTTP ni MTN.
  - **Sémantique** : une réponse positive de `requestCollection` (HTTP 202) signifie uniquement que la demande a été acceptée par le fournisseur ; elle n'est **jamais** traitée comme un encaissement. Seule une lecture `getCollectionStatus` renvoyant `SUCCESSFUL` (revérifiée à chaque confirmation) autorise un crédit.
  - **Normalisation des statuts** : `pending`, `successful`, `failed`, `timeout`, `not_found`, `unknown` ; un statut non reconnu (`unknown`) n'est jamais créditée.
  - **Environnements distincts** : `MTN_MOMO_ENV` (`sandbox` ou `production`), `MTN_MOMO_BASE_URL`, `MTN_MOMO_TARGET_ENVIRONMENT`, `MTN_MOMO_SUBSCRIPTION_KEY`, `MTN_MOMO_API_USER`, `MTN_MOMO_API_KEY`, `MTN_MOMO_CALLBACK_URL`, `MTN_MOMO_CURRENCY` (XAF). Sélection par `PAYMENT_DRIVER` (`fake` ou `mtn`) via `ConfiguredPaymentProvider` : en production (`APP_ENV=prod`), `PAYMENT_DRIVER` doit valoir `mtn` et `MTN_MOMO_ENV` doit valoir `production`, sinon le service refuse de démarrer.
  - **Driver simulé** : `FakePaymentProvider` pour le développement et les tests, sans aucun paiement réel ; il permet de piloter `successful`, `failed`, `timeout`, `pending`, les refus et les pannes réseau. En production, le driver `fake` est interdit.
  - **Authentification et erreurs** : OAuth2 (`client_credentials`) avec jeton mis en cache et une nouvelle tentative après HTTP 401 ; refus 4xx = refus définitif de la demande ; 5xx/timeout = erreur technique **ambiguë** qui ne conclut jamais à un échec (le paiement reste `pending` et sera réconcilié).
  - **Credentials** : uniquement en variables d'environnement, jamais dans Git ni dans la CI ; le contenu réel des URLs, en-têtes, format MSISDN et codes d'erreur MTN reste à confronter à la documentation officielle avant la mise en production (sous-phase de validation sandbox).
  - **Suites** : confrontation à la documentation officielle réalisée le 2027-01-01 (D-047) ; branchement sandbox validé en conditions réelles le 2027-01-01 (D-048 : jeton, `requesttopay` 202, statut `SUCCESSFUL`, réconciliation, imputation, grand livre, invariants).
- **Conséquences** : Le cœur du flux (initiation, webhook, réconciliation, imputation, grand livre) est développé et testé ; la sandbox réelle est validée (D-048). Seule la **production** reste ouverte : XAF n'est pas encore confirmé accepté par MTN Congo, le callback HTTPS public et les plages IP restent à obtenir de MTN ; leur validation reste une condition de mise en production (aucune activation automatique).

## D-043 — Webhook : journalisation, déduplication et revérification systématique

- **Date** : 2026-12-30
- **Statut** : Acceptée
- **Contexte** : Un callback HTTP peut être dupliqué, retardé, falsifié ou reçu pour un paiement déjà traité ; D-038 interdit toute double imputation (précise D-038).
- **Décision** :
  - **Route publique** : `POST /api/webhooks/mtn` est en `PUBLIC_ACCESS` (hors JWT) et rate-limitée par IP (`payment_webhook`), car MTN appelle l'endpoint sans jeton applicatif.
  - **Journalisation d'abord** : chaque corps brut reçu est journalisé dans `webhook_events` avec une clé de déduplication `sha256(corps brut)` ; la contrainte d'unicité `(provider, dedup_key)` garantit qu'un callback rejoué est rejeté sans aucun effet (`duplicate: true`).
  - **Le callback ne crédite jamais** : après journalisation, le serveur **re-consulte** `getCollectionStatus` auprès de MTN avec la référence extraite du corps ; c'est cette lecture qui alimente le service de confirmation. Le contenu du callback ne sert qu'à la journalisation et à l'extraction de la référence.
  - **Réponse** : accusé de réception rapide (`200`) avec l'issue (`confirmed`, `already_confirmed`, `pending`, `failed`, `expired`, `anomaly`, `ignored`) ; si la revérification échoue techniquement, le serveur répond quand même `200 {verified: false}` pour éviter une tempête de rejeux, et la réconciliation rattrape le paiement.
  - **Échec de validation** : corps JSON invalide ou référence absente → `400` sans écriture.
  - **Événement traité** : statuts `received`, `processed`, `ignored`, `failed`, `anomaly` avec le lien vers l'intention/paiement et le motif éventuel.
- **Conséquences** : Un webhook falsifié ou dupliqué ne peut pas créditer un paiement ; l'idempotence est double (clé de dédup + transition unique `pending → confirmed` sous verrou).

## D-044 — Schéma des paiements, Idempotency-Key et quarantaine des anomalies

- **Date** : 2026-12-30
- **Statut** : Acceptée
- **Contexte** : Modèle de données de la phase 3 (précise D-038 et D-044 planifié).
- **Décision** :
  - **Tables** : `payment_intents` (demande envoyée au fournisseur : référence externe unique UUID, `idempotency_key`, montant, devise, statut `pending|submitted|confirmed|failed|expired`, `expires_at`, `submitted_at`, `closed_at`, `last_error`), `payments` (suivi interne 1:1 avec l'intention : statut `pending|confirmed|failed|expired|anomaly`, `provider_transaction_id` unique, `credit_amount`, `confirmed_at`, `provider_payload`), `payment_allocations` (lien paiement → échéance, unique par couple), `webhook_events` (journal + dédup), `payment_anomalies` (quarantaine), `ledger_accounts` / `ledger_entries` (D-045).
  - **Statuts de paiement** : `pending` (aucun effet comptable), `confirmed` (seule transition créditrice), `failed`, `expired`, `anomaly` (mise en quarantaine, traitement en phase 6).
  - **Idempotence côté client** : en-tête `Idempotency-Key` (ou champ `idempotency_key`) unique par utilisateur — contrainte `(user_id, idempotency_key)` ; une rejeu avec la même clé et les mêmes paramètres renvoie le paiement existant, un conflit de paramètres renvoie `409 IDEMPOTENCY_KEY_CONFLICT`.
  - **Verrous** : chaque confirmation verrouille la carte (`SELECT ... FOR UPDATE`) dans un ordre fixe (carte → intention → paiement), relit les entités après verrou, puis exécute transition, imputation, statuts de carte, grand livre et audit dans **une seule** transaction avec flush explicite avant clôture.
  - **Quarantaine sans crédit** : `amount_mismatch`, `currency_mismatch`, `card_not_payable`, `conflicting_transaction`, `unknown_reference`, `provider_not_found`, `invalid_status`, `status_inconsistent` → création d'une `payment_anomalie`, aucun crédit, aucune modification d'échéance ni de carte ; l'admin la traite en phase 6 (remboursement ou décision tracée).
  - **Limites de débit** : `payment_create` (10 / 5 minutes par utilisateur) et `payment_webhook` (120 / minute par IP).
- **Conséquences** : Aucune double imputation possible (verrou + unicités), aucune écriture fantôme, et chaque confirmation incohérente est traçable sans effet comptable.

## D-045 — Grand livre en partie double, équilibré et immuable

- **Date** : 2026-12-30
- **Statut** : Acceptée
- **Contexte** : `ARCHITECTURE.md` §6 impose des écritures équilibrées et immuables ; il faut préciser comptes, écritures et contrôles (précise D-038).
- **Décision** :
  - **Comptes** : `mtn:collections` (actif, encaissements MTN) et, par carte, `card:{id}:savings` (épargne, passif) et `card:{id}:credit` (solde crédit, passif) ; codes générés par `LedgerAccountCode`, comptes créés à la première écriture avec insertion insensible à la concurrence (`ON CONFLICT (code) DO NOTHING`).
  - **Écriture type d'un paiement confirmé** : débit `mtn:collections` = montant encaissé ; crédit `card:{id}:savings` = part imputée ; crédit `card:{id}:credit` = part versée au solde crédit (si > 0). L'écriture est toujours équilibrée (débits = crédits), portée par un `transaction_ref` UUID.
  - **Modèle** : chaque ligne porte `source_type` (`payment`), `source_id`, `entry_key` (`encaissement`, `epargne`, `solde_credit`), sens (`debit`/`credit`), montant entier XAF, devise et date d'occurrence ; unicité `(source_type, source_id, entry_key)` — une écriture ne peut être produite qu'une fois par paiement.
  - **Immuabilité** : ni UPDATE ni DELETE sur `ledger_entries`, garantis par un trigger PostgreSQL (`trg_ledger_entries_immutable`, migration `Version20261230000001`) ; une correction se fait par écriture inverse tracée.
  - **Soldes dérivés** : les soldes ne sont jamais stockés en double du grand livre ; ils sont calculés à partir des écritures et confrontés aux champs métier.
  - **Contrôles** : commande `app:payments:check-invariants` vérifie (a) l'équilibre de chaque `transaction_ref`, (b) épargne au grand livre = somme des `amount_paid`, solde crédit au grand livre = `credit_balance`, (c) `credit + somme(amount_paid) = somme(paiements confirmés)` par carte, (d) pour un paiement confirmé `imputé + crédit = montant` et pour un paiement non confirmé aucune écriture, (e) bornes et statuts des échéances. Code retour `1` en cas de violation.
- **Conséquences** : Le grand livre devient la référence de tout rapprochement financier ; toute corruption métier est détectable par une commande automatisable (supervision, phase 7).

## D-046 — Réconciliation programmée partageant le service de confirmation

- **Date** : 2026-12-30
- **Statut** : Acceptée
- **Contexte** : Le webhook peut manquer, arriver tard ou échouer ; D-038 impose une confirmation unique et idempotente quel que soit le chemin (précise D-038, D-043).
- **Décision** :
  - **Service unique** : webhook et réconciliation appellent tous deux `PaymentConfirmationService::confirm()` ; il n'existe qu'un seul chemin de crédit, donc aucun double effet possible entre les deux.
  - **Déclencheurs** : transport `scheduler_default: 'schedule://default'` avec `RecurringMessage::every('5 minutes', new ReconcilePaymentsMessage())` dans `App\Schedule` (conteneur `scheduler` de Compose consomme `scheduler_default`), plus la commande manuelle `app:payments:reconcile --limit=N` pour le diagnostic.
  - **Sélection** : intentions `pending` ou `submitted` dont le paiement associé est encore `pending`, soumises (ou créées) depuis plus de `PAYMENT_RECONCILE_AFTER_SECONDS` (60 s par défaut) ou déjà expirées ; plafond `--limit` (50 par défaut).
  - **Décisions** : `SUCCESSFUL` → confirmation ; `FAILED` → échec ; `PENDING`/`timeout` → `pending` tant que l'intention n'est pas expirée, `expired` ensuite ; erreur technique → statistique `errors`, `last_error` renseigné et nouvel essai à la prochaine exécution (jamais de conclusion hâtive).
  - **Retour** : la commande affiche les compteurs (`traité`, `confirmé`, `déjà confirmé`, `en attente`, `échoué`, `expiré`, `anomalie`, `erreur`) et reste en succès tant que l'exécution est techniquement valide.
- **Conséquences** : Un paiement sans webhook converge vers la bonne issue en quelques minutes, et l'exécution répétée reste sans effet (idempotence prouvée par les tests).

---

## D-047 — Audit de conformité MTN MoMo : valeurs officielles et correctifs (sous-phase 3.7)

- **Date** : 2027-01-01
- **Statut** : Acceptée
- **Contexte** : La sous-phase 3.7 doit brancher l'intégration réelle MTN (sandbox d'abord). Conformément à la méthode validée, le code de la phase 3 a été confronté à la documentation officielle du portail MTN MoMo Developer (`getting-started`, `api-description`, `testing`/sandbox, `common-error`, `callback`, `best-practices`, opérations et schémas OpenAPI de l'API `Collection`) **avant toute modification** ; D-042 réservait cette confrontation à la validation sandbox.
- **Décision** :
  - **Conformités confirmées** : endpoints (`POST /collection/v1_0/requesttopay`, `GET /collection/v1_0/requesttopay/{referenceId}`, `POST /collection/token/`), en-têtes (`Authorization` Bearer, `X-Reference-Id` UUID v4, `X-Target-Environment`, `Ocp-Apim-Subscription-Key`, `X-Callback-Url` facultatif), corps (`amount` chaîne, `currency` ISO 4217, `externalId`, `payer{MSISDN, partyId}` au format E.164 sans `+`, messages ≤ 160 caractères), HTTP 202 jamais traité comme un encaissement, statuts `PENDING`/`SUCCESSFUL`/`FAILED`, polling systématique, UUID v4 persisté avant soumission, cache de jeton inférieur à sa durée de validité, retry unique après 401, credentials en variables d'environnement uniquement.
  - **Cible d'environnement** : `X-Target-Environment` vaut `sandbox` en test et `mtncongo` en production Congo (doc « NOT_ALLOWED_TARGET_ENVIRONMENT : MTN Congo = mtncongo, For Test Environment = sandbox ») ; `production` n'est pas une valeur documentée. En production, `ConfiguredPaymentProvider` refuse désormais une cible vide ou `sandbox`.
  - **Devises** : la sandbox n'accepte que **EUR** (« Test Currency : the currency used in Sandbox is EUR ») — un `INVALID_CURRENCY` sur XAF en sandbox est normal et ne doit **jamais** être contourné en production par un envoi en EUR ; la production exige la devise du pays (XAF). `MTN_MOMO_CURRENCY` reste `XAF` par défaut et devient un garde-fous de production ; l'EUR n'est admis qu'hors production, pour les tests sandbox uniquement.
  - **`reason` MTN** : objet `{code, message}` (schéma `ErrorReason`) — parsing corrigé (`reason` = message, `reasonCode` = code officiel, `failureReason()` combine les deux) ; plus aucun cast de tableau en chaîne.
  - **Authentification** : l'appel `POST /collection/token/` n'envoie plus de corps ni de `Content-Type` (la doc signale un corps sur `/token/` comme cause de 400).
  - **Montants** : les nombres décimaux JSON strictement entiers (ex. `300.0`) sont acceptés et convertis en entier ; tout autre format reste rejeté (aucun flottant stocké, aucun crédit sur une incohérence).
  - **Messages de refus** : les corps `ErrorReason` des 4xx sont restitués sous forme `CODE: message` ; les messages de montant minimum affichent la devise configurée au lieu d'un « XAF » codé en dur.
  - **Reporté** : la classification des erreurs 5xx métier (`INVALID_CURRENCY`, `NOT_ALLOWED_TARGET_ENVIRONMENT`, `INVALID_CALLBACK_URL_HOST`, `NOT_ALLOWED`) en refus définitif à la soumission reste à trancher (le traitement actuel — ambiguïté, puis éventuelle anomalie sans crédit — est conservé) ; l'exigence de format international du téléphone à l'inscription (E.164, risque `PAYER_NOT_FOUND`) est reportée à la phase 4.
  - **Checklist production** : callback en HTTPS port 443 avec hôte identique au `providerCallbackHost` de l'API user ; liste blanche IP et plages IP des callbacks à obtenir de MTN ; confirmation de l'acceptation de XAF par MTN Congo maintenue.
- **Conséquences** : le branchement sandbox peut démarrer avec des valeurs documentées (`MTN_MOMO_BASE_URL=https://sandbox.momodeveloper.mtn.com`, `MTN_MOMO_TARGET_ENVIRONMENT=sandbox`, `MTN_MOMO_CURRENCY=EUR` en local, `MTN_MOMO_CALLBACK_URL` vide sans HTTPS) ; D-042 reste applicable mais sa réserve « à confronter à la documentation officielle » est levée pour les points listés ci-dessus.

---

## D-048 — Tests sandbox MTN réels et message de paiement sans `#` (sous-phase 3.7)

- **Date** : 2027-01-01
- **Statut** : Acceptée
- **Contexte** : Premiers tests réels contre la sandbox MTN MoMo avec les credentials de test fournis, configurés uniquement dans le `.env` local ignoré par Git (`PAYMENT_DRIVER=mtn`, `MTN_MOMO_CURRENCY=EUR` pour la sandbox selon D-047).
- **Constat lors des tests (3.A→3.B)** :
  - `POST /collection/token/` via `Symfony HttpClient` (Basic auth + `Ocp-Apim-Subscription-Key`, sans corps) → **HTTP 200**, jeton d'une durée de 3600 s ; le client envoie `Content-Length: 0`. Un appel curl sans `Content-Length` reçoit un **HTTP 411** du gateway (pas un problème du code applicatif).
  - `POST /collection/v1_0/requesttopay` direct avec le corps fourni (`amount` `"100"`, `currency` `"EUR"`, `externalId` `"TEST-001"`, MSISDN `242066206174`) → **HTTP 202**, puis `GET` du statut → **`SUCCESSFUL`** (transaction `1617023094`).
  - **Rejet WAF** : le même appel avec les messages générés par l'application `Versement carte #1` (`#`) reçoit **HTTP 200** avec une page HTML « Request Rejected » (support ID) : la demande n'est pas créée (`GET` renvoie 404). Le gateway sandbox rejette donc tout payload contenant `#` dans `payerMessage`/`payeeNote`.
  - **Robustesse du code face au rejet** : le HTTP 200 inattendu est traité comme une erreur technique de soumission (paiement laissé `pending` avec `last_error`, aucun crédit) ; la réconciliation tente ensuite le statut, reçoit 404 et crée une anomalie **`provider_not_found`** sans crédit (paiement passé en `anomaly`). Comportement conforme à D-038/D-044/D-046 (aucun crédit sans confirmation).
- **Décision** :
  - Le message envoyé à MTN devient `Versement carte {id}` (sans `#`) ; `payeeNote` reprend le même message (le provider les aligne déjà).
  - Un test fonctionnel vérifie le message réellement transmis au provider (`Versement carte {id}`, sans `#`).
  - Aucune règle métier, aucun montant, aucune devise par défaut ne changent (`MTN_MOMO_CURRENCY=XAF` reste la valeur de production ; l'EUR reste limité aux tests sandbox locaux).
- **Validation du flux applicatif complet (3.B→3.E)** :
  - `POST /api/cards/1/payments` (`143 EUR`, en-tête `Idempotency-Key`) → **201**, paiement `pending`, intention `submitted`, référence UUID persistée ; rejeu de la même clé → même paiement ; même clé avec un autre montant → **409 `IDEMPOTENCY_KEY_CONFLICT`**.
  - Statut MTN réel **`SUCCESSFUL`** (transaction `1271113545`) ; réconciliation manuelle après le délai de 60 s → **1 confirmé** ; `GET /api/payments/2` → `confirmed`, transaction enregistrée, allocation de 143 sur l'échéance 1 (`paid`), carte `total_paid_amount` 143 / `remaining_to_save_amount` 858 / `last_confirmed_payment_at` renseigné.
  - Grand livre : écritures équilibrées débit 143 `mtn:collections` / crédit 143 `card:1:savings` (devise EUR de la sandbox), `app:payments:check-invariants` → **OK** ; seconde réconciliation → **0 traité** (idempotence).
  - Le scheduler a bien réconcilié seul le premier paiement rejeté (anomalie `provider_not_found` à 11:25:01).
- **Limites/points reportés** : le webhook réel n'est pas testé en local (`MTN_MOMO_CALLBACK_URL` vide, pas de callback HTTPS — la réconciliation couvre) ; la production reste désactivée ; credentials uniquement dans `.env` local ignoré (les tests/CI utilisent `FakePaymentProvider`).
- **Conséquences** : la chaîne MTN Collections réelle (jeton, soumission, statut, confirmation, imputation, grand livre) est validée en sandbox ; D-047 est confirmée sur les valeurs réelles (EUR, `X-Target-Environment: sandbox`, en-têtes, 202). Restent pour la production : confirmation XAF par MTN Congo, callback HTTPS public (hôte déclaré), liste blanche/plages IP callbacks, puis credentials de production.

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
