<p align="center"><img src="banniere.jpg" alt="MCIE WP Plugin"></p>

# MCIE WP Plugin

Les 22 extensions WordPress de l'intranet de formation [inframcie.fr](https://inframcie.fr), par Serge Martins.

Ce dépôt est le sous-dépôt d'[App-WordPress](https://github.com/mcie-project/app-wordpress). Guides illustrés : [les extensions](docs/guide-app-wordpress.pdf) et [tous les dépôts MCIE](docs/guide-github-complet.pdf).

## Installation

### Avec un ZIP

1. Téléchargez le ZIP de l'extension dans le tableau ci-dessous.
2. Dans WordPress : **Extensions › Ajouter › Téléverser une extension**.
3. Choisissez le ZIP, cliquez sur **Installer**, puis sur **Activer**.

### Avec le script

```bash
git clone https://github.com/app-wordpress/mcie-wp-plugin
cd mcie-wp-plugin
./installer.sh --liste
./installer.sh --wp /var/www/html --activer mcie-kanban mcie-stats
```

`--activer` demande [WP-CLI](https://wp-cli.org/fr/). Une extension déjà présente est déplacée dans `wp-content/sauvegardes-mcie` avant d'être remplacée. Toutes les options : `./installer.sh --aide`.

### WP Mail SMTP

Le site utilise aussi [WP Mail SMTP](https://fr.wordpress.org/plugins/wp-mail-smtp/) pour l'envoi des e-mails. C'est une extension tierce : installez-la depuis wordpress.org, ou avec `./installer.sh --wp CHEMIN --avec-smtp`.

## Les extensions

### Comptes et accès

| Extension | Version | Rôle | Installer |
|---|---|---|---|
| [`mcie-ldap`](plugins/mcie-ldap) | 1.42.0 | Connexion avec les comptes Active Directory ou LDAP Synology, synchronisation, groupes convertis en rôles | [ZIP](zip/mcie-ldap-1.42.0.zip) |
| [`mcie-acces-prive`](plugins/mcie-acces-prive) | 1.2.0 | Site réservé aux inscrits, avec essai de 15 jours | [ZIP](zip/mcie-acces-prive-1.2.0.zip) |
| [`mcie-essai-lecture`](plugins/mcie-essai-lecture) | 1.1.0 | Consultation sans téléchargement pendant l’essai | [ZIP](zip/mcie-essai-lecture-1.1.0.zip) |
| [`mcie-regles-acces`](plugins/mcie-regles-acces) | 1.1.0 | Durée des comptes appliquée dans l’annuaire (avec MCIE LDAP) | [ZIP](zip/mcie-regles-acces-1.1.0.zip) |

### Applications

| Extension | Version | Rôle | Installer |
|---|---|---|---|
| [`mcie-assistance`](plugins/mcie-assistance) | 1.30.1 | Demandes et incidents, suivi, niveaux de support, notifications | [ZIP](zip/mcie-assistance-1.30.1.zip) |
| [`mcie-kanban`](plugins/mcie-kanban) | 1.4.0 | Projets en tableaux, limites de travail en cours, couloirs, calendrier, statistiques | [ZIP](zip/mcie-kanban-1.4.0.zip) |
| [`mcie-visio`](plugins/mcie-visio) | 1.1.4 | Réunions en ligne, planifiées ou récurrentes, salle d’attente, invités externes | [ZIP](zip/mcie-visio-1.1.4.zip) |
| [`mcie-webmail`](plugins/mcie-webmail) | 1.5.0 | Webmail et administration d’un serveur Postfix et Dovecot | [ZIP](zip/mcie-webmail-1.5.0.zip) |

### Communication

| Extension | Version | Rôle | Installer |
|---|---|---|---|
| [`mcie-newsletter`](plugins/mcie-newsletter) | 1.10.0 | Inscription avec double confirmation, thèmes, envoi par lots, SMTP | [ZIP](zip/mcie-newsletter-1.10.0.zip) |
| [`mcie-prospection`](plugins/mcie-prospection) | 1.6.0 | Campagnes d’e-mails, import CSV, segments, suivi | [ZIP](zip/mcie-prospection-1.6.0.zip) |
| [`mcie-mailblock`](plugins/mcie-mailblock) | 1.1.0 | Blocage des messages par adresse IP, e-mail ou nom | [ZIP](zip/mcie-mailblock-1.1.0.zip) |

### Pédagogie

| Extension | Version | Rôle | Installer |
|---|---|---|---|
| [`mcie-devoirs`](plugins/mcie-devoirs) | 1.2.0 | Devoirs, dépôt des copies, notes | [ZIP](zip/mcie-devoirs-1.2.0.zip) |
| [`mcie-contenu`](plugins/mcie-contenu) | 1.3.19 | Structure de l’extension qui porte les fichiers des articles | [ZIP](zip/mcie-contenu-1.3.19.zip) |
| [`mcie-contenu-archives-1`](plugins/mcie-contenu-archives-1) | 1.0.3 | Fichiers des anciens articles, partie 1 | [ZIP](zip/mcie-contenu-archives-1-1.0.3.zip) |
| [`mcie-contenu-archives-2`](plugins/mcie-contenu-archives-2) | 1.0.3 | Fichiers des anciens articles, partie 2 | [ZIP](zip/mcie-contenu-archives-2-1.0.3.zip) |
| [`mcie-contenu-archives-3`](plugins/mcie-contenu-archives-3) | 1.0.3 | Fichiers des anciens articles, partie 3 | [ZIP](zip/mcie-contenu-archives-3-1.0.3.zip) |

### Outils du site

| Extension | Version | Rôle | Installer |
|---|---|---|---|
| [`mcie-stats`](plugins/mcie-stats) | 1.1.2 | Visites en temps réel, provenance, appareils, recherches, erreurs 404 | [ZIP](zip/mcie-stats-1.1.2.zip) |
| [`mcie-cache`](plugins/mcie-cache) | 1.2.2 | Cache du navigateur, compression, nettoyage | [ZIP](zip/mcie-cache-1.2.2.zip) |
| [`mcie-secours-redirection`](plugins/mcie-secours-redirection) | 1.0.1 | Redirection vers un site de secours en cas de panne | [ZIP](zip/mcie-secours-redirection-1.0.1.zip) |
| [`mcie-github`](plugins/mcie-github) | 1.7.2 | Bouton GitHub et article de présentation (propre à inframcie.fr) | [ZIP](zip/mcie-github-1.7.2.zip) |
| [`mcie-guides-en-ligne`](plugins/mcie-guides-en-ligne) | 1.2.1 | Guides PDF et HTML publics (propre à inframcie.fr) | [ZIP](zip/mcie-guides-en-ligne-1.2.1.zip) |
| [`mcie-smportfolio-admin`](plugins/mcie-smportfolio-admin) | 1.2.0 | Connexion unique entre l’intranet et le portfolio (propre à inframcie.fr) | [ZIP](zip/mcie-smportfolio-admin-1.2.0.zip) |

## À savoir

- **Prérequis :** WordPress 6.0 et PHP 7.4 ou plus récents. MCIE LDAP demande l'extension PHP `ldap`.
- **État des essais :** chaque extension s'active sur un WordPress neuf. Le reste a été éprouvé sur inframcie.fr seulement. Essayez d'abord sur un site de test.
- **Thème :** certaines fonctions s'appuient sur le thème `martins-cie`, qui n'est pas publié.
- **Contenus réservés :** les PDF des articles, les modèles de devoirs avec leurs attendus, la base de solutions de l'assistance et les listes de contacts ne sont pas dans ce dépôt.
- **Réglages par défaut :** ils utilisent un domaine d'exemple, `exemple.lan`. Remplacez-le par le vôtre.

> **Administrateurs d'inframcie.fr :** n'installez pas les ZIP de `mcie-contenu`, `mcie-contenu-archives-*`, `mcie-assistance`, `mcie-devoirs`, `mcie-prospection`, `mcie-kanban`, `mcie-ldap`, `mcie-webmail`, `mcie-essai-lecture` et `mcie-regles-acces` par-dessus ceux du site. Ils remplaceraient les versions complètes par des versions sans contenu ou avec des réglages d'exemple.

## Mettre à jour les ZIP

Après une modification du code : `./creer-zips.sh`. Les empreintes sont dans [`zip/SHA256SUMS`](zip/SHA256SUMS).

## Contribuer

Une erreur ou une idée ? [Ouvrez une issue](https://github.com/app-wordpress/mcie-wp-plugin/issues). N'y mettez ni mot de passe, ni adresse de serveur.

## Licence

[GPL version 2](LICENSE) ou ultérieure.
