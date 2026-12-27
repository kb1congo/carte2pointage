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
- l'objectif demandé en XAF.

| Durée | Fréquences autorisées |
|---|---|
| 1 semaine | journalière uniquement |
| 1 mois | journalière, hebdomadaire |
| 3 mois | journalière, hebdomadaire, mensuelle |
| 6 mois | journalière, hebdomadaire, mensuelle |
| 1 an | journalière, hebdomadaire, mensuelle |

Le catalogue des durées est fermé : aucune durée intermédiaire entre 1 semaine et 1 mois n’est proposée. Les fréquences trimestrielle, semestrielle et annuelle ne sont pas proposées au MVP. Pour la fréquence hebdomadaire, la dernière période peut être incomplète (1 à 7 jours) et la dernière échéance tombe exactement à `end_date` ; le client voit l’aperçu des dates.

Le système détermine le nombre d'échéances `N`, leur date et le montant fixe de chaque échéance. L'objectif final peut être supérieur à l'objectif demandé en raison de l'arrondi au franc supérieur ; il doit être affiché et accepté explicitement par le client avant toute création.

Règles de validation (D-037) :

- le minimum applicable est déterminé uniquement par la durée : **1 000 XAF** pour une durée de 1 semaine (`minimum_weekly_amount`), **5 000 XAF** pour une durée supérieure à 1 semaine (`minimum_long_amount`). Ces minimums sont configurables par l'administrateur ;
- l'objectif demandé est un entier XAF supérieur ou égal au minimum applicable. Un montant inférieur est refusé avec un message explicite (`422 BELOW_MINIMUM`), sans remplacement silencieux ;
- toutes les échéances ont un montant identique : `installment_amount = ceil(objectif_demandé / N)` ; l'objectif final ajusté est `target_amount = installment_amount × N` (plus le solde reporté éventuel pour un renouvellement) ;
- le minimum est affiché avant la saisie ; avant confirmation, le client visualise le minimum applicable, le nombre d'échéances et l'aperçu des dates, le montant fixe, l'objectif final ajusté et l'écart avec l'objectif demandé, avec l'explication de l'arrondi ; la création exige une acceptation explicite (`accept_adjusted_target: true` et `accepted_target_amount`) et le serveur recalcule l'offre avec les paramètres courants ; en cas d'écart, il refuse et renvoie la nouvelle offre ;
- un client peut détenir au maximum **10 cartes ouvertes non complètes** (statuts `active` ou `dormant`, D-039) ; cette limite est configurable. Les cartes `complete`, `closed` et `renewed` ne sont pas comptées.

Les conditions générales d'utilisation (CGU) sont versionnées et archivées dans `terms_versions` ; la création d'une carte exige l'acceptation de la **version courante** (`terms_version` + `accept_terms: true`) et enregistre cette version ainsi que la date d'acceptation (D-032, D-041). En MVP, la publication est immédiate (pas de brouillon) et la version courante est la plus récente avec `effective_at <= maintenant` (UTC), départagée par `id` décroissant en cas d'égalité. Le contenu de la version `v1` doit être validé avant la mise en production ; une fixture peut être utilisée en développement et en test.

### 5.3 Calcul des échéances

Montants :

- Tous les montants sont exprimés et stockés en **entiers XAF**.
- Le montant de chaque échéance est identique et arrondi au franc supérieur : `installment_amount = ceil(objectif_demandé / N)`.
- L'objectif final ajusté est `target_amount = installment_amount × N` (+ `carried_amount` pour une carte renouvelée) ; la dernière échéance n'est plus ajustée séparément (D-008 remplacée par D-037).
- La carte conserve `requested_target_amount`, `installment_count`, `installment_amount`, `base_target_amount = installment_amount × N`, `carried_amount` et `target_amount` ; `target_amount = base_target_amount + carried_amount` et la somme des `amount_due` des échéances vaut `base_target_amount`.
- Exemple : objectif demandé 1 000 XAF sur 7 jours en fréquence journalière → 7 échéances de 143 XAF, objectif final 1 001 XAF.
- Exemple d'arrondi : objectif demandé 5 000 XAF sur un mois calendaire de 31 jours en fréquence journalière → 31 échéances de 162 XAF, objectif final 5 022 XAF.
- Exemple : objectif demandé 5 000 XAF sur 1 an en fréquence journalière (365 échéances) → 365 échéances de 14 XAF, objectif final 5 110 XAF.

Dates (D-036) :

- Les dates métier (`start_date`, `end_date`, `due_date`) sont calculées en date locale **Africa/Brazzaville** et stockées en `DATE` ; les horodatages techniques restent en UTC.
- Durées : 1 semaine = +7 jours ; 1 mois = +1 mois calendaire ; 3 mois = +3 mois calendaires ; 6 mois = +6 mois calendaires ; 1 an = +12 mois calendaires. Un jour inexistant dans le mois cible est ramené au dernier jour du mois (31 janvier + 1 mois = 28/29 février ; 29 février + 1 an = 28 février).
- Fréquences : journalière = +1 jour ; hebdomadaire = +7 jours ; mensuelle = +1 mois calendaire avec ancrage sur le jour de début et repli sur le dernier jour du mois si besoin.
- La première échéance est due à la fin de la première période, jamais le jour de la création. La dernière échéance correspond exactement à `end_date`.
- Nombre d'échéances : journalière = `D`, nombre de jours entre `start_date` et `end_date` ; hebdomadaire = `ceil(D / 7)` avec échéances à `start_date + 7 × k` pour `k = 1 … N-1` et dernière échéance exactement à `end_date` (dernière période incomplète possible, de 1 à 7 jours) ; mensuelle (3, 6 ou 12 mois) = 3, 6 ou 12, chaque date étant calculée directement depuis `start_date` (`ajouterMois(start_date, k)`) pour éviter toute dérive.
- La date de fin est atteinte lorsque `date_locale_aujourd_hui >= end_date` (borne incluse). Une échéance est en retard lorsque `date_locale_aujourd_hui > due_date`.
- Un mois calendaire peut compter 28, 29, 30 ou 31 jours : une durée d'un mois n'est pas une durée fixe de 30 jours. Exemples : 1 mois journalier à partir du 31 janvier 2027 → 28 échéances jusqu'au 28 février 2027 ; 1 mois hebdomadaire à partir du 30 janvier 2027 → 5 échéances (6, 13, 20, 27 février puis 28 février) ; 3 mois mensuelle à partir du 31 janvier 2027 → 28 février, 31 mars et 30 avril 2027.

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
- Une carte déjà `complete` refuse toute nouvelle demande de paiement ; un paiement qui dépasse la dernière échéance crée le solde crédit dans la transaction qui termine la carte.
- Une confirmation MTN tardive ou concurrente arrivant après le passage de la carte à `complete`, `closed` ou `renewed` est mise en anomalie/quarantaine, sans crédit automatique ni réouverture de carte ; l'administrateur la traite (remboursement ou décision tracée). Un montant nul ou négatif est refusé.
- Un même paiement MTN ne peut jamais être crédité deux fois : idempotence obligatoire. Contraintes d'unicité sur l'identifiant de transaction fournisseur, la référence externe de l'intention et l'identifiant d'événement webhook ; la confirmation (`pending → confirmed`) est une transition unique transactionnelle partagée par le webhook et la réconciliation ; une confirmation incohérente (montant ou carte) est mise en anomalie sans crédit automatique.
- Invariants comptables : `0 ≤ amount_paid ≤ amount_due` par échéance ; `paiement.amount = somme(imputations) + part en solde crédit` ; `solde_crédit + somme(amount_paid) = solde_crédit_initial + somme(paiements confirmés)`.
- En cas de webhook absent ou retardé, un job de réconciliation interroge MTN et met à jour le paiement.
- Les paiements en double distincts suivent la règle normale d'imputation ; un doublon technique du même identifiant MTN est ignoré.

### 5.5 Solde crédit

- Le solde crédit est propre à chaque carte.
- Il n'est pas soumis aux frais de clôture.
- Il n'entre pas dans l'objectif de la carte.
- Il est restitué au client à la clôture.
- En cas de renouvellement, il est reporté sur la nouvelle carte.

### 5.6 Frais de clôture

L'assiette des frais est l'épargne de la carte restituée : `somme(amount_paid des échéances) + carried_amount` (solde reporté d'un renouvellement), compté une seule fois et distinct des montants imputés aux échéances. Les montants partiellement imputés sur une échéance font partie de l'assiette. Le solde crédit est exclu de l'assiette (D-029, D-038, D-040). Aucun frais n'est appliqué deux fois dans un même événement ; D-029 est maintenue : en clôture prématurée d'une carte renouvelée, le solde reporté entre dans l'assiette à 3,5 %.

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
- La carte passe au statut `closed` dès l'acceptation de la demande de clôture, terminal : aucun paiement n'est plus accepté et le renouvellement est interdit (D-039). Le statut du décaissement MTN est suivi séparément dans `withdrawals` ; en cas d'échec, l'administrateur relance ou traite le décaissement (D-034) sans rouvrir la carte.
- Le retrait est envoyé sur le numéro MTN du client via l'API MTN Disbursements.
- Le décaissement est automatisé, avec suivi de statut, relance en cas d'échec et traitement manuel par l'administrateur si nécessaire.
- Le client reçoit une notification du statut.

### 5.8 Renouvellement

Le renouvellement est possible si et seulement si la carte est au statut `complete` (toutes les échéances intégralement payées, `amount_paid == amount_due`, D-038), que la date de fin est atteinte (`date_locale_aujourd_hui >= end_date`), que la carte n'est ni `closed` ni `renewed`, et que le client accepte la version courante des CGU pour la nouvelle carte (D-040, D-041). Le plafond des cartes ouvertes non complètes s'applique à la nouvelle carte `active` ; les minimums ne bloquent pas un renouvellement.

En phase 2, le calcul est exposé sous forme de devis (`GET /api/cards/{id}/renewal-quote`) et la table `card_renewals` est créée ; l'exécution réelle (`POST /api/cards/{id}/renew`) est livrée en phase 5 avec les clôtures et le grand livre (D-040).

- Les frais applicables à la carte sont calculés sur l'assiette `somme(amount_paid) + carried_amount`, solde crédit exclu, et déduits au moment du renouvellement : 3 % pour une carte initiale, 0 % pour une carte renouvelée (conditions remplies).
- Le solde net devient le solde reporté de la nouvelle carte : `carried_new = assiette - frais`.
- La nouvelle carte conserve la durée et la fréquence d'origine, donc le même `N` et le même `installment_amount` ; `base_new = base_old = target_amount - carried_amount` de l'ancienne carte.
- La nouvelle carte commence à la **date effective du renouvellement** (date locale), et non à l'ancienne date de fin, pour éviter des échéances immédiatement en retard.
- Le nouvel objectif final est égal à : **solde reporté + objectif de référence** (`base_new`), soit `target_new = carried_new + base_new`. Les nouvelles échéances portent sur l'objectif de référence ; le montant restant à épargner au démarrage est `base_new`.
- Le solde crédit éventuel est reporté sur la nouvelle carte dans son champ distinct `credit_balance` ; l'ancien solde devient 0, le transfert n'est pas un paiement et ne crée aucune imputation. Il reste hors objectif, hors échéances, hors assiette et hors frais.
- Le solde reporté est compté une seule fois dans l'assiette (jamais inclus dans `amount_paid`), les nouvelles échéances ne le refinancent pas, et aucun frais n'est facturé sur le solde crédit.
- À la clôture de la nouvelle carte : `assiette = somme(amount_paid) + carried_amount` ; `montant restitué = (assiette - frais) + credit_balance`. Le solde crédit est ajouté une seule fois, hors frais.
- L'ancienne carte passe au statut `renewed` (terminal).

Exemple complet :

1. Carte initiale : objectif demandé 1 000 XAF, 1 semaine, fréquence journalière (`N = 7`) → 7 échéances de 143 XAF, objectif final 1 001 XAF. Les 7 échéances sont payées (1 001 XAF) et un versement supplémentaire de 50 XAF est porté en solde crédit.
2. À la date de fin, la carte est complète : assiette = 1 001 XAF ; frais 3 % = `ceil(30,03)` = 31 XAF ; solde reporté = 970 XAF ; solde crédit conservé séparément = 50 XAF.
3. Nouvelle carte : objectif de référence = 1 001 XAF ; nouvel objectif final = 970 + 1 001 = 1 971 XAF ; nouvelles échéances = 7 × 143 = 1 001 XAF ; montant restant à épargner = 1 001 XAF ; crédit reporté séparément = 50 XAF.
4. Vérification : valeur nette ancienne carte = 1 001 + 50 - 31 = 1 020 = 970 reportés + 50 crédit ; nouvelle carte à terme = 1 971 + 50 = 2 021 = 1 020 + 1 001 nouveaux versements.
5. Au renouvellement suivant, si la carte renouvelée est complète et arrivée à terme : 0 % de frais ; assiette = 1 001 + 970 = 1 971 XAF ; solde reporté = 1 971 XAF ; objectif de référence toujours 1 001 XAF ; nouvel objectif = 1 971 + 1 001 = 2 972 XAF ; nouvelles échéances 7 × 143 = 1 001 XAF ; crédit 50 XAF toujours séparé.
6. Clôture de la nouvelle carte à terme après paiement des 7 échéances (1 001 XAF) : assiette = 1 001 + 970 = 1 971 XAF ; frais 0 % (carte renouvelée, terme atteint, échéances complètes) ; montant restitué = 1 971 + 50 = 2 021 XAF. Variante de clôture prématurée après 3 échéances payées (429 XAF) : assiette = 429 + 970 = 1 399 XAF ; frais 3,5 % = ceil(48,965) = 49 XAF ; épargne nette = 1 350 XAF ; montant restitué = 1 350 + 50 = 1 400 XAF.
7. Affichage client de la nouvelle carte : épargne reportée 970 XAF, reste à épargner 1 001 XAF (7 × 143 XAF), objectif final 1 971 XAF, solde crédit séparé 50 XAF. Le client distingue ainsi le montant déjà acquis, le montant encore à verser, l'objectif total et le crédit hors frais.

### 5.9 Dormance et notifications

- Notifications web : rappel d'échéance à la fréquence de la carte, confirmation de paiement, carte complète, arrivée à terme, passage en dormant, statut de retrait.
- Interface uniquement en français au MVP.
- Notifications web via PWA et centre de notifications intégré ; SMS de rappel en V2.

Machine d'états des cartes (D-039) :

- `active` : carte ouverte avec au moins une échéance non entièrement payée, hors dormance ;
- `complete` : toutes les échéances sont intégralement payées, même avant la date de fin ; une carte `complete` reste ouverte, peut être clôturée ou renouvelée selon les conditions de frais, et ne devient jamais `dormant` ;
- `dormant` : carte non complète sans paiement confirmé depuis 1 an ; la référence est la date locale `Africa/Brazzaville` du dernier paiement confirmé, ou la date locale de création si aucun paiement n'a eu lieu. Pour une carte issue d'un renouvellement, la référence initiale est sa propre date de création (date effective du renouvellement), jamais le dernier paiement de l'ancienne carte ;
- `closed` : carte clôturée dès l'acceptation de la demande de clôture, statut terminal ;
- `renewed` : carte remplacée par une nouvelle carte, statut terminal.

Règles de dormance et transitions :

- Le passage en dormant intervient lorsque `date_locale_aujourd_hui >= référence + 1 an` (12 mois calendaires avec repli D-036, ex. 29 février 2028 → 28 février 2029) ; un job quotidien effectue le passage et déclenche la notification. Seuls les paiements **confirmés** remettent le compteur à zéro (référence mise à jour à leur date locale).
- En dormant : rappel mensuel, carte toujours ouverte, aucune clôture automatique.
- Une carte `dormant` redevient `active` automatiquement à la réception d'un paiement confirmé (ou passe à `complete` si ce paiement solde toutes les échéances), ou peut être réactivée manuellement par l'administrateur ; la réactivation administrative remet la référence de dormance à la date locale de réactivation, avec journal d'audit.
- `active` et `dormant` ne peuvent pas être renouvelées tant qu'elles ne sont pas `complete`.
- `closed` et `renewed` sont terminaux : aucun paiement, aucune réactivation, aucun renouvellement.

### 5.10 Administration

- Le premier administrateur est créé par la commande interactive `app:create-admin` ; aucun compte administrateur par défaut n'est livré (D-031). Les administrateurs ainsi créés ont le téléphone vérifié et le rôle `ROLE_ADMIN`.
- Tableau de bord : clients, cartes actives, paiements du jour, retraits en attente, incidents.
- Liste et fiche client : cartes, échéances, paiements, retraits, solde crédit.
- Actions : réconciliation, relance, réinitialisation de mot de passe, changement de numéro, réactivation.
- Écran « Paramètres des cartes » (`card_settings`, ligne unique) : modification seule des minimums `minimum_weekly_amount` (1 000 XAF) et `minimum_long_amount` (5 000 XAF) et du plafond `max_open_incomplete_cards` (10), sans création ni suppression de ligne ; validation d'entiers strictement positifs et audit des valeurs avant/après. Les changements s'appliquent aux nouvelles demandes et créations, sans recalculer les cartes existantes (D-037).
- Écran des CGU : création d'une nouvelle version publiée immédiatement ; aucune modification ni suppression d'une version publiée (D-041).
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
- Un client peut créer plusieurs cartes indépendantes avec durée, fréquence et objectif demandé, dans la limite configurable de 10 cartes ouvertes non complètes ; le minimum est de 1 000 XAF (1 semaine) ou 5 000 XAF (durée supérieure), toutes les échéances ont un montant fixe égal à `ceil(objectif / N)`, l'objectif final ajusté est affiché et accepté explicitement.
- Les CGU courantes sont acceptées explicitement et la version acceptée est archivée avec la date d'acceptation.
- Les échéances et montants correspondent au calendrier réel Africa/Brazzaville (fins de mois, années bissextiles, semaines incomplètes incluses) et aux règles d'arrondi.
- Un paiement inférieur au reste dû de l'échéance impayée la plus ancienne est refusé ; l'imputation peut laisser une échéance partiellement payée (`pending`, `partial`, `paid`) ; une carte `complete` refuse tout nouveau paiement.
- Un paiement MTN confirmé est imputé une seule fois, dans le bon ordre ; webhooks répétés et réconciliation sont idempotents et les invariants comptables sont vérifiés.
- Un paiement non confirmé n'est jamais crédité.
- Un trop-perçu au-delà de la dernière échéance devient un solde crédit.
- Les frais de clôture respectent le tableau validé et l'assiette `somme(amount_paid) + carried_amount`, solde crédit exclu, solde reporté compté une seule fois.
- Les statuts de carte `active`, `complete`, `dormant`, `closed`, `renewed` respectent la machine d'états ; une carte complète ne devient jamais dormante, une carte dormante est réactivée par un paiement confirmé ou par l'admin avec remise à zéro tracée de la référence, et `closed` est immédiat à la demande de clôture.
- Un renouvellement exige le statut `complete`, la date de fin atteinte et l'acceptation des CGU courantes ; la nouvelle carte démarre à la date effective, reporte le solde net et le solde crédit séparément, conserve le montant fixe d'échéance et calcule `target_amount = carried_amount + base_target_amount` correctement.
- L'administrateur peut modifier les minimums et la limite de cartes depuis EasyAdmin, avec audit, et publier une nouvelle version immuable des CGU.
- Un retrait est déclenché via MTN Disbursements et son statut est suivi.
- Une carte non complète sans paiement confirmé pendant 1 an devient dormante sans être fermée.
- L'admin peut consulter, réconcilier, relancer et auditer les actions.
- Les tests des règles financières passent.

## 10. Documents liés

- [`ARCHITECTURE.md`](ARCHITECTURE.md) — architecture technique et organisation des dossiers.
- [`DECISIONS.md`](DECISIONS.md) — décisions validées, remplacées et points ouverts.
- [`PROGRESSION.md`](PROGRESSION.md) — avancement et reprise du travail.
- [`../README.md`](../README.md) — présentation et installation.
