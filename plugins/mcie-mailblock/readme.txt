=== MCIE Mail Block – blocage des e-mails par IP, adresse et nom ===
Contributors: martinscie
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later

Bloque les messages envoyés depuis le site et les e-mails envoyés par WordPress selon l'adresse IP, l'adresse e-mail, le nom affiché et des mots-clés.

== Description ==

* Règles par adresse IP (exacte, réseau CIDR IPv4/IPv6, plage, joker), adresse e-mail (exacte, domaine et sous-domaines, joker, contient, expression régulière), nom affiché (contient, exact, commence par, joker, expression régulière) et mot-clé (sujet ou message).
* Liste blanche prioritaire.
* Par règle : canaux concernés, action (bloquer, silencieux, indésirable, journal seul), durée (1 h à 1 an ou date), note, activation, compteur d'utilisation.
* Canaux : formulaires du thème INFRAMCIE, Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Formidable, Fluent Forms, Elementor Pro, commentaires, inscription, connexion, mot de passe oublié, WooCommerce, e-mails envoyés par WordPress (destinataires, expéditeur, Reply-To, nom affiché), contrôle générique des autres formulaires.
* Mode test, message de refus avec numéro de référence, adresses jetables, refus des messages sans e-mail ou avec trop de liens.
* Limitation du nombre d'envois par IP et blocage automatique des IP insistantes.
* Source de l'adresse IP : connexion directe, proxy inverse (X-Forwarded-For) avec proxys de confiance, Cloudflare, Nginx.
* Journal filtrable (canal, action, raison, règle, dates, recherche), détails, blocage ou liste blanche en un clic, export CSV, anonymisation des IP, durée de conservation.
* Tableau de bord : statistiques, graphique sur 30 jours, IP, adresses et noms les plus bloqués, ajout rapide ; widget dans le tableau de bord de WordPress.
* Testeur, import/export JSON, CSV et texte, notifications immédiates ou résumé quotidien, choix des comptes exemptés et de qui gère l'extension.
* API : apply_filters( 'mciemb_verifier', null, $canal, $donnees ).
* Secours : define( 'MCIEMB_DESACTIVER', true ); dans wp-config.php.

== Changelog ==

= 1.1.0 =
* Tickets et messages dont la description vaut « test » : refusés pour tout le monde (ticket non créé, message non envoyé), fenêtre d'avertissement, journalisés sans blocage de l'IP. Réglable dans Réglages > Tickets et messages « test ».

= 1.0.1 =
* Version précédente.
