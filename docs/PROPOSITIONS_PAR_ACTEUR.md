# Propositions par acteur — SIRH UDB

Ce document liste, pour chaque rôle existant dans le système, les améliorations à apporter, les
fonctionnalités à ajouter et les comptes à créer. Les rôles et les accès décrits ci-dessous viennent
du code actuel (`backend/routes/api.php`, `RoleAndPermissionSeeder`, `CompleteSeeder`).

Aucun mot de passe n'est reproduit ici. Les comptes de démonstration sont listés par adresse e-mail seulement.

---

## Vue d'ensemble des rôles

| Rôle (code) | Libellé | Comptes de démo existants |
|---|---|---|
| `admin` | Administrateur système | `admin@sirh.local` |
| `hr_manager` | Responsable RH / administratif | `rh@sirh.local` |
| `academic_manager` | Chef d'UFR / responsable académique | `academic@sirh.local` |
| `accountant` | Comptable | `compta@sirh.local` |
| `teacher` | Enseignant | `prof@sirh.local`, `diop@sirh.local`, `sarr@sirh.local` |

---

## 1. Administrateur système (`admin`)

**Accès actuel** : tout le système — utilisateurs, UFR, matières, salles, emplois du temps, RH, paie,
présences, congés, documents, journal d'audit, diagnostics.

**À améliorer**
- Séparer les actions dangereuses (suppression d'utilisateur, purge du journal d'audit, réinitialisation
  de base) derrière une confirmation renforcée et une saisie du mot de passe.
- Le journal d'audit (`/audit-logs`) ne se filtre que par texte : ajouter filtres par acteur, par action
  et par plage de dates, et un export CSV.
- La route `/diagnostic/database-counts` expose des compteurs : la limiter à l'environnement de
  développement ou la retirer en production.
- Ajouter un tableau de bord de santé (file d'attente, erreurs récentes, dernière sauvegarde).

**Fonctionnalités à ajouter**
- Sauvegarde et restauration de la base depuis l'interface (avec historique).
- Gestion des paramètres globaux (fenêtres de pointage, seuils de retard, jours fériés) sans
  modifier le code.
- Gestion des rôles et permissions depuis l'interface, pour ne plus dépendre du seeder.

**Comptes à créer**
- Un second administrateur de secours (évite le blocage si le seul admin est indisponible).
- Un compte « support technique » en lecture seule, pour le dépannage sans risque de modification.

---

## 2. Responsable RH / administratif (`hr_manager`)

**Accès actuel** : utilisateurs, enseignants (création, contrats, archivage), congés, documents,
journal d'audit, rapports de présence, saisie d'absences.

**À améliorer**
- La création d'utilisateur ne propose pas encore de visualiser les comptes en attente d'activation
  et de renvoyer le lien en un clic depuis la même liste.
- Les contrats enseignants gagneraient à avoir une date de fin avec alerte avant expiration.
- Les congés : ajouter un workflow d'approbation à deux niveaux (chef d'UFR puis RH).

**Fonctionnalités à ajouter**
- Tableau de bord RH : effectifs par UFR, contrats qui expirent, congés en attente.
- Export Excel/PDF des fiches du personnel et des contrats.
- Génération de documents types (attestation de travail, attestation de salaire) à partir de modèles.
- Gestion des dossiers administratifs (pièces d'identité, diplômes) avec dates de validité.

**Comptes à créer**
- Un ou deux adjoints RH (rôle `hr_manager`) pour répartir les validations.

---

## 3. Chef d'UFR / responsable académique (`academic_manager`)

**Accès actuel** : UFR, matières, salles, emplois du temps, devoirs (approbation, planification),
examens, validation des absences de son UFR, enseignants de son UFR.

**À améliorer**
- Le pointage d'un enseignant hors fenêtre déclenche une alerte à chaque tentative : elle est maintenant
  limitée à une par jour, mais il faudrait une vue dédiée « tentatives de pointage » pour la traiter.
- Les conflits d'emploi du temps (salle, enseignant, groupe) doivent être affichés avant validation,
  pas seulement signalés à l'enregistrement.
- La liste des enseignants de l'UFR devrait montrer leur charge horaire restante.

**Fonctionnalités à ajouter**
- Vue temps réel des présences de l'UFR le jour même (qui est arrivé, qui est en retard, qui est absent).
- Validation groupée des absences et des justificatifs.
- Planification des examens avec affichage des surveillants disponibles.
- Notifications automatiques aux enseignants quand leur emploi du temps change.

**Comptes à créer**
- Un chef d'UFR par UFR existante (une seule UFR est rattachée aujourd'hui au compte de démo).
- Un responsable de scolarité ou d'examens (rôle à créer, avec accès limité aux examens et aux salles).

---

## 4. Comptable (`accountant`)

**Accès actuel** : paie et honoraires (lecture et calcul), documents, présences (statistiques et export),
congés (lecture).

**À améliorer**
- Le calcul des honoraires doit afficher le détail heure par heure avant validation.
- Une fois un bulletin validé, il ne devrait plus être modifiable : ajouter un verrouillage et un
  avoir pour corriger.
- Les exports de présences doivent pouvoir être filtrés par UFR et par mois.

**Fonctionnalités à ajouter**
- Historique des paiements par enseignant, avec statut (à payer, payé, annulé).
- Export comptable (CSV compatible logiciel de comptabilité) des bulletins d'un mois.
- Tableau de bord des charges : masse salariale par UFR, par type d'enseignement, par mois.

**Comptes à créer**
- Un second comptable pour la validation à deux (préparation / validation des paiements).

---

## 5. Enseignant (`teacher`)

**Accès actuel** : pointage par code PIN (arrivée et sortie), consultation de son emploi du temps,
devoirs, documents personnels, bulletins, profil, déclaration de disponibilité.

**À améliorer**
- Le bouton de pointage est maintenant activé uniquement dans la fenêtre autorisée : ajouter un
  compte à rebours « pointage ouvert dans X min » plutôt qu'un simple message.
- Le code PIN temporaire doit expirer et être affiché clairement avec sa durée de validité.
- La page profil doit permettre de changer le téléphone et de vérifier l'e-mail en un clic.

**Fonctionnalités à ajouter**
- Rappel (notification ou e-mail) quelques minutes avant chaque cours.
- Historique personnel des présences et des retards, téléchargeable.
- Demande de remplacement ou d'échange de créneau avec un collègue de la même matière.
- Dépôt de justificatif d'absence avec pièce jointe.

**Comptes à créer**
- Les enseignants restants de chaque UFR, un compte par enseignant (les trois comptes actuels sont des
  démonstrations).

---

## Transverse (tous les rôles)

- **Accueil et connexion** : page d'accueil publique, page de connexion claire (faite), reste à ajouter
  la réinitialisation de mot de passe par SMS si l'e-mail n'est pas accessible.
- **Notifications** : préférences par type (e-mail, SMS, in-app), et une page « tout marquer comme lu ».
- **Accessibilité** : contrastes vérifiés, navigation au clavier sur les tableaux, libellés de formulaires.
- **Qualité** : réduire les 13 avertissements ESLint restants, uniformiser le format des réponses API,
  ajouter des tests sur chaque rôle (qui peut voir quoi).
- **Données** : pagination côté serveur sur toutes les grandes listes (utilisateurs, présences, audit).
