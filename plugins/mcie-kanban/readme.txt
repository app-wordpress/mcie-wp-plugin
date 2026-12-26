=== MCIE Kanban ===
Version : 1.3.1
Nécessite : WordPress 6.0, PHP 7.4
Site : https://inframcie.fr

Gestion de projets en tableau Kanban pour l'intranet INFRAMCIE, inspirée de Kanboard,
intégrée au site (aux couleurs du thème INFRAMCIE, clair et sombre).

== Installation ==
1. Extensions > Ajouter > Téléverser : mcie-kanban-1.0.0.zip, puis Activer.
2. À l'activation : création des tables (préfixe wp_mck_), de la page « Kanban » (/kanban/)
   avec le shortcode [mcie_kanban], et du dossier protégé wp-content/uploads/mcie-kanban/.
   Si la page est supprimée, elle est recréée au prochain passage dans l'administration.
3. Avec le thème INFRAMCIE, « Kanban » apparaît dans le sous-menu « Applications »
   et en carte sur la page Applications.
4. Réservé aux utilisateurs connectés.

== Projets ==
- Création par tout utilisateur connecté (filtre mck_can_create_project pour restreindre).
- Modèle par défaut : Backlog, Prêt, En cours (limite 3), Terminé ; ou reprise de la structure
  (colonnes, couloirs, catégories) d'un projet existant.
- Nom, identifiant, description, couleur, dates de début et de fin, projet public (lecture pour
  tous les connectés), archivage, suppression (confirmation par le nom), export CSV (Excel).
- Membres et rôles : Responsable (tout gérer), Membre (créer et modifier les tâches),
  Lecteur (consulter). Le propriétaire et les administrateurs WordPress sont responsables.

== Tableau ==
- Colonnes avec limite de tâches (WIP) : la colonne passe en rouge quand elle est dépassée.
- Couloirs (swimlanes) repliables, masquables, réordonnables.
- Glisser-déposer des cartes (souris ; sur téléphone/tablette : appui long puis glisser),
  défilement automatique, ordre conservé dans chaque colonne.
- Carte : n°, priorité, catégorie, complexité, assigné, titre, étiquettes, échéance (orange à
  J-2, rouge en retard), sous-tâches faites/total, commentaires, fichiers, liens, référence.
- Actualisation automatique toutes les 30 secondes (onglet visible).

== Tâches ==
- Titre, description en Markdown (gras, italique, listes, cases à cocher, code, liens, #12 pour
  citer une tâche), couleur (16), assignation, catégorie, priorité (0 à 3), complexité,
  étiquettes, référence, échéance, date de début, temps estimé et passé.
- Sous-tâches : À faire / En cours / Terminée (clic pour avancer), assignation, temps passé,
  ordre ; plusieurs d'un coup (une par ligne).
- Commentaires (Markdown, modification/suppression par l'auteur ou un responsable).
- Fichiers joints (glisser-déposer, aperçu des images) : stockés dans un dossier protégé,
  téléchargement contrôlé par les droits du projet. 20 Mo par fichier (filtre mck_max_upload).
- Liens entre tâches : est lié à, bloque / est bloqué par, duplique, parent / enfant.
- Fermer / rouvrir, dupliquer, copier ou déplacer vers un autre projet, supprimer.
- Historique de la tâche.

== Vues ==
Tableau, Liste (tri par colonne, tâches fermées), Calendrier des échéances (glisser une tâche
sur un autre jour change son échéance), Activité du projet, Statistiques (avancement, retards,
temps passé/estimé, délai et cycle moyens, répartition par colonne, personne, catégorie,
priorité, couleur, tâches terminées par semaine), Réglages (responsables).

== Filtres ==
Champ de filtre avec mots libres et syntaxe proche de Kanboard :
assignee:me | assignee:nobody | assignee:nom, creator:me, color:rouge, category:nom,
tag:réseau, priority:3, due:overdue | today | week | none | <2026-12-31,
column:nom, swimlane:nom, status:closed, #12.
Filtres rapides : mes tâches, non assignées, en retard, cette semaine…

== Raccourcis clavier ==
N nouvelle tâche · / ou F filtrer · B tableau · L liste · C calendrier · Échap fermer.

== Tableau de bord ==
Mes projets (ouvertes, fermées, en retard, membres), mes tâches, mes sous-tâches,
choix des notifications par e-mail.

== Notifications par e-mail ==
Tâche ou sous-tâche assignée, commentaire sur une tâche dont on est assigné ou créateur,
tâche créée fermée, ajout à un projet. Désactivables par chaque utilisateur ; filtre mck_send_mail.
Envoi par wp_mail : configurez un SMTP sur le site.

== API ==
REST : /wp-json/mck/v1/ (cookie de session + jeton wp_rest).

== Désinstallation ==
Supprimer l'extension efface les tables, les réglages et les fichiers joints.

== 1.4.0 ==
- Projet « INFRAMCIE.fr » (INFRA) créé une fois et attribué à Serge.Martins : 5 colonnes, 5 couloirs, 7 catégories, 22 tâches détaillées avec sous-tâches, commentaires, liens et pièces jointes (guide d'installation, dossier technique, procédure DNSSEC, guide Prospection et RGPD, schémas, fichier des établissements BTS SIO, visuels).

== 1.3.1 ==
- Correctif : le formulaire « nouvelle catégorie » (carte) restait affiché alors qu’il devait être masqué ; le attribut hidden l’emporte désormais sur l’affichage des composants.

== 1.3.0 ==
- Bouton « Membre » (responsables et propriétaire) : ajout d'un utilisateur présent dans WordPress ET relié à l'annuaire LDAP.
- Bouton « Équipe » : crée le groupe « equipe-nom » et le sous-groupe « equipe-nom-responsables » dans l'annuaire LDAP (groupes POSIX, donc à plat) et les rôles WordPress « Groupe : … », puis ajoute les membres au projet. Nécessite l'extension MCIE LDAP active, avec droit d'écriture.
- Cartes : extrait de la description, bouton Modifier (crayon) ; formulaire complet de modification ; pièces jointes à la création et à la modification.
- Catégories : choix dans le formulaire, création à la volée si elle n'existe pas, liste prédéfinie de 20 catégories (ajoutée aux nouveaux projets et sur demande).
- Interface d'administration (espace Administration du thème, section « Kanban ») : projets, propriétaires, équipes, archivage, suppression.

== 1.2.0 ==
- Compatibilité avec le thème INFRAMCIE en verre dépoli (--bg et --surface transparents) : cartes et colonnes à demi opaques,
  menus, fenêtres, bulles et en-têtes de colonnes opaques, champs lisibles, listes déroulantes lisibles.
- Texte blanc sur les boutons principaux, y compris au survol, au clic et au focus.
