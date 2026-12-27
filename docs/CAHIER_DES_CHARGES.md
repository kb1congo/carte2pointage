# Cahier des charges — Carte de Pointage v1

> Document de référence fonctionnel et technique. Il décrit **ce que le système doit faire**.
> Les choix d'architecture sont détaillés dans [`ARCHITECTURE.md`](ARCHITECTURE.md), l'historique des décisions dans [`DECISIONS.md`](DECISIONS.md) et l'avancement dans [`PROGRESSION.md`](PROGRESSION.md).

## 1. Objet et contexte

Carte de Pointage est une application web mobile-first d'épargne numérique reposant sur des contrats appelés « cartes de pointage ». Un client adhère à un contrat, effectue des versements réguliers vers un compte marchand Mobile Money de la plateforme, suit sa progression dans une grille d'échéances, puis peut retirer son épargne ou renouveler sa carte à l'échéance.

Le projet est porté par une société déclarée en République du Congo. Le cadre juridique est considéré comme réglé par le porteur du projet. Le MVP se concentre sur MTN MoMo ; Airtel Money est prévu en version ultérieure.

## 2. Objectifs

- Permettre à un client de créer et suivre une ou plusieurs cartes d'épargne indépendantes.
- Collecter les versements via Mobile Money avec un compte marchand central.
- Calculer automatiquement les échéances et le montant minimum à verser.
- Suivre fidèlement les versements, les reports et les retraits dans un grand livre financier.
- Notifier le client et lui permettre de clôturer ou renouveler sa carte.
- Fournir un back-office d'administration simple et auditable.

## 3. Périmètre

### 3.1 MVP

- Inscription, vérification OTP SMS à l'inscription, connexion.
- Création de cartes avec durée, fréquence et objectif.
- Calcul des échéances et affichage de la grille.
- Paiement MTN MoMo en mode demande de paiement (option A).
- Webhook, réconciliation et imputation des paiements.
- Grand livre et historique des opérations.
- Notifications web.
- Clôture, rupture, renouvellement et décaissement MTN automatique.
- Back-office administrateur simplifié avec journal d'audit.
- PWA mobile-first en français.

### 3.2 Version ultérieure

- Airtel Money.
- Paiement manuel avec référence (option B) en complément de l'option A.
- Rappels SMS et réinitialisation de mot de passe par OTP SMS.
- Relances avancées, exports comptables, supervision enrichie.
- Application mobile native éventuelle.

### 3.3 Hors périmètre initial

- Paiement inférieur au minimum dû (reste de l'échéance impayée la plus ancienne) ou retrait partiel. Une échéance future peut être partiellement alimentée par un paiement supérieur au minimum (D-038).
- Prêts, intérêts, produits financiers.
- Multi-devises et multi-langue.
- Parrainage, scoring, offres promotionnelles.
- Paiement automatique par prélèvement bancaire.

## 4. Acteurs

- **Client** : crée et gère ses cartes, verse, reçoit les notifications, clôture ou renouvelle.
- **Administrateur** : consulte et accompagne les clients, réconcilie, relance, modifie un numéro ou réinitialise un accès.
- **Système** : calcule les échéances, impute les paiements, applique les frais, réconcilie, notifie et déclenche les décaissements.
- **Services externes** : MTN MoMo Collections, MTN MoMo Disbursements, MTN SMS, Web Push.

## 5. Exigences fonctionnelles

### 5.1 Inscription et authentification

- Inscription avec nom, numéro de téléphone et mot de passe.
- Vérification du numéro par code OTP envoyé par SMS MTN, à l'inscription uniquement.
- Connexion par numéro de téléphone et mot de passe.
- Le numéro de téléphone sert à la fois pour les versements et pour les retraits.
- Après inscription, le numéro est verrouillé. Seul un administrateur peut le modifier, avec journal d'audit.
- Au MVP, la réinitialisation de mot de passe est effectuée uniquement par l'administrateur (action auditée). En V2, elle pourra utiliser un OTP SMS.
- KYC MVP : nom + téléphone + OTP.

### 5.2 Création et gestion des cartes

Le client peut posséder plusieurs cartes indépendantes, avec des conditions identiques ou différentes (durée, fréquence, objectif). Chaque carte possède son propre solde crédit.

Lors de la création, le client choisit :

- la durée : 1 semaine, 1 mois, 3 mois, 6 mois ou 1 an ;
- une fréquence parmi celles autorisées pour la durée ;
- l'objectif en XAF.

| Durée | Fréquences autorisées |
|---|---|
| 1 semaine | journalière |
| 1 mois | journalière, hebdomadaire |
| 3 mois | journalière, hebdomadaire, mensuelle |
| 6 mois | journalière, hebdomadaire, mensuelle |
| 1 an | journalière, hebdomadaire, mensuelle |

Le système détermine le nombre d'échéances, leur date et leur montant.

Règles de validation (D-037) :

- l'objectif est un entier XAF supérieur ou égal à **1 000 XAF** ;
- la dernière échéance calculée doit être supérieure ou égale à 1 XAF ; sinon la création est refusée et l'API peut proposer le prochain montant valide `N * ceil(objectif / N)`, où `N` est le nombre d'échéances ;
- un client peut détenir au maximum **10 cartes ouvertes non complètes** (statuts `active` ou `dormant`, D-039) ; cette limite est configurable. Les cartes `complete`, `closed` et `renewed` ne sont pas comptées.

Les conditions générales d'utilisation (CGU) sont versionnées et archivées dans `terms_versions` ; la création d'une carte exige l'acceptation de la **version courante** (`terms_version` + `accept_terms: true`) et enregistre cette version ainsi que la date d'acceptation (D-032, D-041). Le contenu de la version `v1` doit être validé avant la mise en production ; une fixture peut être utilisée en développement et en test.

### 5.3 Calcul des échéances

Montants :

- Tous les montants sont exprimés et stockés en **entiers XAF**.
- Le montant minimum par échéance est arrondi au franc supérieur.
- La dernière échéance est ajustée afin que le total des échéances corresponde exactement au montant à financer (`target_amount - carried_amount`).
- La dernière échéance doit être supérieure ou égale à 1 XAF (D-037).
- Exemple : objectif de 1 000 XAF sur 7 jours en fréquence journalière → 6 échéances de 143 XAF et une dernière échéance ajustée à 142 XAF.
- Exemple d'arrondi : objectif de 1 000 XAF sur un mois calendaire de 30 jours en fréquence journalière → minimum calculé au franc supérieur (34 XAF) et dernière échéance ajustée à 14 XAF.

Dates (D-036) :

- Les dates métier (`start_date`, `end_date`, `due_date`) sont calculées en date locale **Africa/Brazzaville** et stockées en `DATE` ; les horodatages techniques restent en UTC.
- Durées : 1 semaine = +7 jours ; 1 mois = +1 mois calendaire ; 3 mois = +3 mois calendaires ; 6 mois = +6 mois calendaires ; 1 an = +12 mois calendaires. Un jour inexistant dans le mois cible est ramené au dernier jour du mois (31 janvier + 1 mois = 28/29 février ; 29 février + 1 an = 28 février).
- Fréquences : journalière = +1 jour ; hebdomadaire = +7 jours ; mensuelle = +1 mois calendaire avec ancrage sur le jour de début et repli sur le dernier jour du mois si besoin.
- La première échéance est due à la fin de la première période, jamais le jour de la création. La dernière échéance correspond exactement à `end_date`.
- Nombre d'échéances : journalière = nombre de jours entre `start_date` et `end_date` ; hebdomadaire = `ceil(nombre_de_jours / 7)` (la dernière période peut être plus courte) ; mensuelle (3, 6 ou 12 mois) = 3, 6 ou 12.
- La date de fin est atteinte lorsque `date_locale_aujourd_hui >= end_date` (borne incluse). Une échéance est en retard lorsque `date_locale_aujourd_hui > due_date`.
- Un mois calendaire peut compter 28, 29, 30 ou 31 jours : une durée d'un mois n'est pas une durée fixe de 30 jours.

### 5.4 Paiement et imputation

- Le client initie un paiement depuis l'application.
- MVP : une demande de paiement MTN est envoyée sur le téléphone du client (option A). Le client valide avec son code MoMo.
- Un paiement non confirmé par MTN n'est jamais crédité.
- Un paiement confirmé s'impute d'abord sur l'échéance impayée la plus ancienne, puis sur les échéances suivantes, y compris les échéances futures.
- Un paiement peut donc couvrir plusieurs échéances en retard ou en avance.
- Le montant minimum d'un paiement correspond au **reste dû** de l'échéance impayée la plus ancienne (`amount_due - amount_paid`) ; un montant inférieur est refusé (D-038).
- Un paiement supérieur ou égal au minimum s'impute sur les échéances dans l'ordre : une échéance peut être partiellement alimentée si le paiement dépasse l'échéance courante sans suffire pour la suivante. Les statuts d'échéance sont `pending`, `partial` et `paid`.
- « Toutes échéances payées » signifie que chaque échéance est intégralement soldée (`amount_paid == amount_due`), et non seulement qu'un montant global a été versé.
- Un paiement partiel au sens « versement inférieur au minimum dû » reste hors périmètre MVP ; une confirmation MTN inattendue inférieure au minimum sera traitée comme une anomalie en phase 3.
- Seuls les paiements confirmés réinitialisent le compteur de dormance (D-039).
- Si un paiement dépasse la dernière échéance, le surplus devient un **solde crédit de la carte**.
- Un même paiement MTN ne peut jamais être crédité deux fois : idempotence obligatoire.
- En cas de webhook absent ou retardé, un job de réconciliation interroge MTN et met à jour le paiement.
- Les paiements en double distincts suivent la règle normale d'imputation ; un doublon technique du même identifiant MTN est ignoré.

### 5.5 Solde crédit

- Le solde crédit est propre à chaque carte.
- Il n'est pas soumis aux frais de clôture.
- Il n'entre pas dans l'objectif de la carte.
- Il est restitué au client à la clôture.
- En cas de renouvellement, il est reporté sur la nouvelle carte.

### 5.6 Frais de clôture

L'assiette des frais est l'épargne de la carte restituée : `somme(amount_paid des échéances) + carried_amount` (solde reporté d'un renouvellement). Les montants partiellement imputés sur une échéance font partie de l'assiette. Le solde crédit est exclu de l'assiette (D-029, D-038, D-040).

| Type de carte | Situation | Frais |
|---|---|---|
| Initiale | Date de fin atteinte **et** toutes les échéances payées | 3 % |
| Initiale | Clôture avant la date de fin, même si toutes les échéances sont payées | 3,5 % |
| Initiale | Date de fin atteinte mais échéances incomplètes | 3,5 % |
| Renouvelée | Date de fin atteinte **et** toutes les échéances payées | 0 % |
| Renouvelée | Sinon : clôture avant terme ou échéances incomplètes | 3,5 % |

Règle d'interprétation : payer toutes les échéances avant la date de fin ne suffit pas à obtenir le taux normal. Il faut également que la date de fin soit atteinte. « Toutes échéances payées » signifie que chaque échéance est intégralement soldée (`amount_paid == amount_due`), et non seulement qu'un montant global a été versé (D-038).

Règles complémentaires validées (D-028 et D-029) :

- les frais sont arrondis au franc XAF supérieur ;
- l'assiette inclut le solde reporté en cas de clôture prématurée d'une carte renouvelée.

### 5.7 Clôture et retrait

- Le client peut demander la clôture à tout moment.
- Le système calcule l'épargne, le solde crédit, les frais et le montant net.
- La carte passe au statut `closed`, terminal : aucun paiement n'est plus accepté (D-039).
- Le retrait est envoyé sur le numéro MTN du client via l'API MTN Disbursements.
- Le décaissement est automatisé, avec suivi de statut, relance en cas d'échec et traitement manuel par l'administrateur si nécessaire.
- Le client reçoit une notification du statut.

### 5.8 Renouvellement

Le renouvellement est possible lorsque la date de fin est atteinte et que **toutes les échéances sont intégralement payées** (`amount_paid == amount_due`, D-038).

En phase 2, le calcul est exposé sous forme de devis (`GET /api/cards/{id}/renewal-quote`) et la table `card_renewals` est créée ; l'exécution réelle (`POST /api/cards/{id}/renew`) est livrée en phase 5 avec les clôtures et le grand livre (D-040).

- Les frais applicables à la carte sont calculés sur l'assiette `somme(amount_paid) + carried_amount`, solde crédit exclu, et déduits au moment du renouvellement.
- Le solde net devient le solde reporté de la nouvelle carte.
- La nouvelle carte conserve la durée et la fréquence d'origine.
- La nouvelle carte commence à la **date effective du renouvellement** (date locale), et non à l'ancienne date de fin, pour éviter des échéances immédiatement en retard.
- Le nouvel objectif est égal à : **solde reporté + objectif initial** (où l'objectif initial de référence est `target_amount - carried_amount` de l'ancienne carte).
- Les nouvelles échéances portent sur l'objectif initial.
- Le solde crédit éventuel est reporté sur la nouvelle carte, séparément, hors objectif et hors frais.
- L'ancienne carte passe au statut `renewed` (terminal) et la nouvelle carte exige l'acceptation de la version courante des CGU.

Exemple :

1. Carte initiale : objectif 1 000 XAF, 7 jours, fréquence journalière.
2. À l'échéance, 3 % = 30 XAF. Solde net reporté = 970 XAF.
3. Nouvelle carte : objectif = 970 + 1 000 = 1 970 XAF ; nouvelles échéances pour 1 000 XAF.
4. Au renouvellement suivant, si la carte renouvelée est complète et arrivée à terme : 0 % de frais ; solde reporté = 1 970 XAF ; nouvel objectif = 1 970 + 1 000 = 2 970 XAF.

### 5.9 Dormance et notifications

- Notifications web : rappel d'échéance à la fréquence de la carte, confirmation de paiement, carte complète, arrivée à terme, passage en dormant, statut de retrait.
- Interface uniquement en français au MVP.
- Notifications web via PWA et centre de notifications intégré ; SMS de rappel en V2.

Machine d'états des cartes (D-039) :

- `active` : carte ouverte avec au moins une échéance non entièrement payée ;
- `complete` : toutes les échéances sont intégralement payées, même avant la date de fin ; une carte `complete` reste ouverte, peut être clôturée ou renouvelée selon les conditions de frais, et ne devient jamais `dormant` ;
- `dormant` : carte non complète sans paiement confirmé depuis 1 an ; la référence est la date du dernier paiement confirmé, ou la date de création si aucun paiement n'a eu lieu ;
- `closed` : carte clôturée après retrait, statut terminal ;
- `renewed` : carte remplacée par une nouvelle carte, statut terminal.

Règles de dormance :

- Le passage en dormant intervient lorsque `date_locale_aujourd_hui >= référence + 1 an`. Seuls les paiements **confirmés** remettent le compteur à zéro.
- En dormant : rappel mensuel, carte toujours ouverte, aucune clôture automatique.
- Une carte `dormant` redevient `active` automatiquement à la réception d'un paiement confirmé (ou passe à `complete` si ce paiement solde toutes les échéances), ou peut être réactivée manuellement par l'administrateur.
- `closed` et `renewed` sont terminaux : aucun paiement n'est accepté.

### 5.10 Administration

- Le premier administrateur est créé par la commande interactive `app:create-admin` ; aucun compte administrateur par défaut n'est livré (D-031). Les administrateurs ainsi créés ont le téléphone vérifié et le rôle `ROLE_ADMIN`.
- Tableau de bord : clients, cartes actives, paiements du jour, retraits en attente, incidents.
- Liste et fiche client : cartes, échéances, paiements, retraits, solde crédit.
- Actions : réconciliation, relance, réinitialisation de mot de passe, changement de numéro, réactivation.
- Toute action sensible est journalisée.
- L'administrateur ne modifie pas arbitrairement un solde ; toute correction passe par une opération tracée.

## 6. Exigences non fonctionnelles

- Interface mobile-first en français, installable en PWA.
- Capacité initiale : 500 clients, extensible sans refonte.
- Intégrité financière et traçabilité prioritaires.
- Montants en XAF entiers, jamais en nombres flottants.
- Dates métier calculées et affichées en date locale Africa/Brazzaville et stockées en `DATE` ; horodatages techniques stockés en UTC (D-036).
- Journal d'audit, sauvegardes chiffrées, restauration testée.
- Tests automatisés sur toutes les règles d'argent.
- Code maintenable par un développeur seul, documentation à jour.

## 7. Sécurité

- Mots de passe hachés avec Argon2id.
- OTP SMS haché, à durée limitée, nombre de tentatives limité.
- API client sans état par JWT `Bearer` signé HS256, stocké dans `localStorage` côté navigateur (D-024) ; risque XSS accepté explicitement, mitigé par CSP et échappement strict. Le back-office EasyAdmin conserve une session cookie `HttpOnly`, `Secure`, `SameSite` avec protection CSRF.
- Rôles et voters Symfony pour l'accès aux cartes, paiements et actions admin.
- Limitation de débit sur inscription, connexion, OTP, paiements et retraits.
- Webhooks vérifiés, idempotents et journalisés.
- Aucune donnée de carte bancaire.
- Secrets en variables d'environnement.
- `composer audit` et `npm audit` suivis.
- Journal d'audit des actions client et admin.

## 8. Stack technique retenue

- Backend : Symfony 7.4 LTS, PHP 8.4.
- Base de données : PostgreSQL.
- Asynchrone : Symfony Messenger + Redis.
- Frontend client : React + Vite + TypeScript, PWA.
- Administration : EasyAdmin au démarrage.
- Serveur web : Nginx.
- Environnement local : Docker Compose.
- Tests : PHPUnit, Vitest, Playwright.

Voir [`ARCHITECTURE.md`](ARCHITECTURE.md) pour le détail.

## 9. Critères d'acceptation clés

- Un client peut s'inscrire, vérifier son numéro par OTP et se connecter.
- Un client peut créer plusieurs cartes indépendantes avec durée, fréquence et objectif, dans la limite de 10 cartes ouvertes non complètes ; l'objectif minimum est de 1 000 XAF et la dernière échéance calculée doit être ≥ 1 XAF.
- Les CGU courantes sont acceptées explicitement et la version acceptée est archivée avec la date d'acceptation.
- Les échéances et montants correspondent au calendrier réel Africa/Brazzaville (fins de mois et années bissextiles incluses) et aux règles d'arrondi.
- Un paiement inférieur au reste dû de l'échéance impayée la plus ancienne est refusé ; l'imputation peut laisser une échéance partiellement payée (`pending`, `partial`, `paid`).
- Un paiement MTN confirmé est imputé une seule fois, dans le bon ordre.
- Un paiement non confirmé n'est jamais crédité.
- Un trop-perçu au-delà de la dernière échéance devient un solde crédit.
- Les frais de clôture respectent le tableau validé et l'assiette `somme(amount_paid) + carried_amount`, solde crédit exclu.
- Les statuts de carte `active`, `complete`, `dormant`, `closed`, `renewed` respectent la machine d'états ; une carte complète ne devient jamais dormante et une carte dormante est réactivée par un paiement confirmé ou par l'admin.
- Un renouvellement exige la date de fin atteinte et toutes échéances intégralement payées ; la nouvelle carte démarre à la date effective, reporte le solde net et le solde crédit séparément et calcule le nouvel objectif correctement.
- Un retrait est déclenché via MTN Disbursements et son statut est suivi.
- Une carte non complète sans paiement confirmé pendant 1 an devient dormante sans être fermée.
- L'admin peut consulter, réconcilier, relancer et auditer les actions.
- Les tests des règles financières passent.

## 10. Documents liés

- [`ARCHITECTURE.md`](ARCHITECTURE.md) — architecture technique et organisation des dossiers.
- [`DECISIONS.md`](DECISIONS.md) — décisions validées, remplacées et points ouverts.
- [`PROGRESSION.md`](PROGRESSION.md) — avancement et reprise du travail.
- [`../README.md`](../README.md) — présentation et installation.
