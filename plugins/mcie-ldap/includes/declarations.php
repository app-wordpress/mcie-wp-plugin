<?php
/* Généré automatiquement : fonctions et classes déclarées par chaque fichier (contrôle anti-conflit au chargement). */
if ( ! defined( 'ABSPATH' ) ) { exit; }
return array (
  'ldap.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_defaults',
      1 => 'mciel_is_syno',
      2 => 'mciel_detect_type',
      3 => 'mciel_base',
      4 => 'mciel_dn',
      5 => 'mciel_opt',
      6 => 'mciel_crypt_key',
      7 => 'mciel_encrypt',
      8 => 'mciel_decrypt',
      9 => 'mciel_bind_pass',
      10 => 'mciel_bind_dn',
      11 => 'mciel_admin_pass',
      12 => 'mciel_available',
      13 => 'mciel_raw_connect',
      14 => 'mciel_connect',
      15 => 'mciel_normalize_login',
      16 => 'mciel_first',
      17 => 'mciel_entry_login',
      18 => 'mciel_entry_guid',
      19 => 'mciel_entry_display',
      20 => 'mciel_find_user',
      21 => 'mciel_in_group',
      22 => 'mciel_role_map',
      23 => 'mciel_role_for',
      24 => 'mciel_ad_code',
      25 => 'mciel_check',
      26 => 'mciel_guid',
    ),
    'c' => 
    array (
    ),
  ),
  'auth.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_is_linked',
      1 => 'mciel_user_by_guid',
      2 => 'mciel_authenticate',
      3 => 'mciel_essais_cles',
      4 => 'mciel_essais_bloque',
      5 => 'mciel_essais_echec',
      6 => 'mciel_essais_reussite',
      7 => 'mciel_profile_note',
      8 => 'mciel_connexion_paiement',
      9 => 'mciel_bind_reactive_test',
      10 => 'mciel_mdp_secours_maj',
    ),
    'c' => 
    array (
    ),
  ),
  'admin.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_sanitize',
      1 => 'mciel_run_test',
      2 => 'mciel_page',
    ),
    'c' => 
    array (
    ),
  ),
  'provision.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_auto_ready',
      1 => 'mciel_essai_ready',
      2 => 'mciel_req_essai',
      3 => 'mciel_reserved_uids',
      4 => 'mciel_check_password',
      5 => 'mciel_ssha',
      6 => 'mciel_ascii',
      7 => 'mciel_ldap_err',
      8 => 'mciel_group',
      9 => 'mciel_profile_map',
      10 => 'mciel_profile_groups',
      11 => 'mciel_valid_group_name',
      12 => 'mciel_next_gidnumber',
      13 => 'mciel_create_group',
      14 => 'mciel_ensure_profile_groups',
      15 => 'mciel_next_uidnumber',
      16 => 'mciel_samba_sid',
      17 => 'mciel_nt_hash',
      18 => 'mciel_ldap_taken',
      19 => 'mciel_provision_signup',
      20 => 'mciel_run_write_test',
      21 => 'mciel_pending_link',
    ),
    'c' => 
    array (
    ),
  ),
  'diagnostic.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_step',
      1 => 'mciel_diagnose',
      2 => 'mciel_diag_box',
    ),
    'c' => 
    array (
    ),
  ),
  'reset.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_can_write_password',
      1 => 'mciel_ldap_set_password',
    ),
    'c' => 
    array (
    ),
  ),
  'sync.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_sync_ready',
      1 => 'mciel_syncing',
      2 => 'mciel_sync_notice',
      3 => 'mciel_role_slug',
      4 => 'mciel_group_excluded',
      5 => 'mciel_ldap_groups',
      6 => 'mciel_sync_roles',
      7 => 'mciel_user_groups',
      8 => 'mciel_groupes_de',
      9 => 'mciel_apply_group_roles',
      10 => 'mciel_set_membership',
      11 => 'mciel_wp_ldap_ids',
      12 => 'ldap_unescape_dn',
      13 => 'mciel_import_all',
      14 => 'mciel_push_on',
      15 => 'mciel_groups_box',
      16 => 'mciel_save_groups',
      17 => 'mciel_group_protected',
      18 => 'mciel_role_to_group',
      19 => 'mciel_role_group_cn',
      20 => 'mciel_role_ignored',
      21 => 'mciel_group_for_role',
      22 => 'mciel_admin_create_role',
      23 => 'mciel_groups_for_existing_roles',
      24 => 'mciel_link_role_group',
      25 => 'mciel_role_group',
      26 => 'mciel_group_size',
    ),
    'c' => 
    array (
    ),
  ),
  'policy.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_policy',
      1 => 'mciel_policy_rules',
      2 => 'mciel_policy_check',
      3 => 'mciel_read_policy',
    ),
    'c' => 
    array (
    ),
  ),
  'profil.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_profile_uid',
    ),
    'c' => 
    array (
    ),
  ),
  'compte-nas.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_comptes_nas',
      1 => 'mciel_uid_compte_nas',
      2 => 'mciel_est_compte_nas',
      3 => 'mciel_nas_ecriture_libre',
      4 => 'mciel_nas_fiche',
    ),
    'c' => 
    array (
    ),
  ),
  'comptes-lot.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_lot_mail_dispo',
      1 => 'mciel_lot_domaines',
      2 => 'mciel_lot_wp_user',
      3 => 'mciel_lot_boite',
      4 => 'mciel_lot_rapport',
      5 => 'mciel_lot_boite_apres_creation',
      6 => 'mciel_lot_champs_mail',
      7 => 'mciel_lot_afficher_rapport',
    ),
    'c' => 
    array (
    ),
  ),
  'boite-auto.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_boite_auto_on',
      1 => 'mciel_boite_auto_domaine',
      2 => 'mciel_boite_auto_file',
      3 => 'mciel_boite_auto_creer',
      4 => 'mciel_boite_auto_rattrapage',
    ),
    'c' => 
    array (
    ),
  ),
  'comptes.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_comptes_can',
      1 => 'mciel_nl_statut',
      2 => 'mciel_nl_definir',
      3 => 'mciel_comptes_url',
      4 => 'mciel_cset',
      5 => 'mciel_app_default_group',
      6 => 'mciel_groupes_tout',
      7 => 'mciel_dans_groupes_tout',
      8 => 'mciel_apps',
      9 => 'mciel_app_by_name',
      10 => 'mciel_entry_disabled',
      11 => 'mciel_comptes_list',
      12 => 'mciel_compte_protege',
      13 => 'mciel_wp_user_for',
      14 => 'mciel_refresh_user',
      15 => 'mciel_grant_app',
      16 => 'mciel_accorder_toutes_demandes',
      17 => 'mciel_apps_exclues',
      18 => 'mciel_apps_exclues_maj',
      19 => 'mciel_accorder_tout_a_compte',
      20 => 'mciel_accorder_tout_a_tous',
      21 => 'mciel_essai_jours',
      22 => 'mciel_essai_fini',
      23 => 'mciel_ldap_etat',
      24 => 'mciel_set_expire',
      25 => 'mciel_essai_couvert',
      26 => 'mciel_essais_fin_run',
      27 => 'mciel_comptes_back',
      28 => 'mciel_nouveaux_groupes',
      29 => 'mciel_creer_compte_post',
      30 => 'mciel_promo_groupes',
      31 => 'mciel_promo_groupes_sync',
      32 => 'mciel_ecole_esup_nom',
      33 => 'mciel_ecole_exclus',
      34 => 'mciel_ecole_tous',
    ),
    'c' => 
    array (
    ),
  ),
  'admin-complet.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_admins_complets',
      1 => 'mciel_est_admin_complet',
      2 => 'mciel_admin_complet_wp',
      3 => 'mciel_admin_complet_ldap',
      4 => 'mciel_admin_complet_appliquer',
    ),
    'c' => 
    array (
    ),
  ),
  'connexion-adresses.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_connexion_resoudre',
    ),
    'c' => 
    array (
    ),
  ),
  'devweb-comme-admin.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_devweb_membres',
    ),
    'c' => 
    array (
    ),
  ),
  'promos.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_promo_types',
      1 => 'mciel_promo_durees',
      2 => 'mciel_promo_cibles',
      3 => 'mciel_promo_defaut',
      4 => 'mciel_promo_code_propre',
      5 => 'mciel_promos',
      6 => 'mciel_promos_reprise',
      7 => 'mciel_promo_save',
      8 => 'mciel_promo_delete',
      9 => 'mciel_promo_used',
      10 => 'mciel_promo_compter',
      11 => 'mciel_promo_deja_client',
      12 => 'mciel_promo_refus',
      13 => 'mciel_promo_get',
      14 => 'mciel_promo_resume',
      15 => 'mciel_promo_prix',
      16 => 'mciel_promo_user',
      17 => 'mciel_promo_stripe_en_cours',
      18 => 'mciel_promo_user_permanent',
      19 => 'mciel_promo_plans',
      20 => 'mciel_promo_attribuer',
      21 => 'mciel_promo_from_post',
      22 => 'mciel_promo_generer',
      23 => 'mciel_promos_post',
      24 => 'mciel_promo_comptes',
    ),
    'c' => 
    array (
    ),
  ),
  'comptes-gestion.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_exp_raccourcis',
      1 => 'mciel_exp_calcul',
      2 => 'mciel_compte_expiration',
      3 => 'mciel_exp_texte',
      4 => 'mciel_exp_prevenir',
      5 => 'mciel_gestion_post',
      6 => 'mciel_exp_lot_post',
    ),
    'c' => 
    array (
    ),
  ),
  'suppression-forcee.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_serveurs',
      1 => 'mciel_srv_connect',
      2 => 'mciel_ldap_suppr_arbre',
      3 => 'mciel_srv_supprimer_uid',
      4 => 'mciel_force_refus',
      5 => 'mciel_suppression_forcee',
      6 => 'mciel_force_opts_post',
      7 => 'mciel_force_cases',
      8 => 'mciel_serveurs_post',
      9 => 'mciel_serveurs_panel',
    ),
    'c' => 
    array (
    ),
  ),
  'expiration.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_exp_ts',
      1 => 'mciel_ldap_sans_expiration',
      2 => 'mciel_ldap_expire_lue',
      3 => 'mciel_compte_permanent',
      4 => 'mciel_permanent_nettoyer',
      5 => 'mciel_permanents_run',
      6 => 'mciel_exp_interdit',
      7 => 'mciel_exp_appliquer',
      8 => 'mciel_exp_desactiver',
      9 => 'mciel_exp_section',
      10 => 'mciel_ldap_expirations',
      11 => 'mciel_exp_synology',
      12 => 'mciel_exp_run',
      13 => 'mciel_validite_texte',
      14 => 'mciel_validite_regles',
      15 => 'mciel_validite_pour',
      16 => 'mciel_validite_panel',
    ),
    'c' => 
    array (
    ),
  ),
  'role-dev.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_devweb_caps',
      1 => 'mciel_devweb_renommer_ldap',
      2 => 'mciel_devweb_renommer_site',
      3 => 'mciel_devweb_install',
    ),
    'c' => 
    array (
    ),
  ),
  'purge-groupes.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_purge_can',
      1 => 'mciel_purge_url',
      2 => 'mciel_purge_proteges',
      3 => 'mciel_purge_gids',
      4 => 'mciel_purge_analyse',
      5 => 'mciel_purge_page',
    ),
    'c' => 
    array (
    ),
  ),
  'groupes.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_grp_systeme',
      1 => 'mciel_grp_liens',
      2 => 'mciel_grp_liste',
      3 => 'mciel_grp_suivre',
      4 => 'mciel_grp_modifier',
      5 => 'mciel_grp_supprimer',
      6 => 'mciel_groupes_panel',
    ),
    'c' => 
    array (
    ),
  ),
  'dsm-sso.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_sso',
      1 => 'mciel_sso_base',
      2 => 'mciel_sso_compte',
      3 => 'mciel_sso_exclu',
      4 => 'mciel_sso_script',
      5 => 'mciel_sso_post',
      6 => 'mciel_sso_panel',
    ),
    'c' => 
    array (
    ),
  ),
  'oidc.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_oidc',
      1 => 'mciel_oidc_issuer',
      2 => 'mciel_oidc_url',
      3 => 'mciel_oidc_b64',
      4 => 'mciel_oidc_cles',
      5 => 'mciel_oidc_jwt',
      6 => 'mciel_oidc_claims',
      7 => 'mciel_oidc_redirect_ok',
      8 => 'mciel_oidc_json',
      9 => 'mciel_oidc_erreur',
      10 => 'mciel_oidc_ep_configuration',
      11 => 'mciel_oidc_ep_jwks',
      12 => 'mciel_oidc_ep_authorize',
      13 => 'mciel_oidc_client_ok',
      14 => 'mciel_oidc_ep_token',
      15 => 'mciel_oidc_ep_userinfo',
      16 => 'mciel_oidc_post',
      17 => 'mciel_oidc_panel',
    ),
    'c' => 
    array (
    ),
  ),
  'certification-cisco.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_cisco_rubriques',
      1 => 'mciel_cisco_groupes',
      2 => 'mciel_cisco_groupes_pour',
      3 => 'mciel_cisco_creer_groupes',
      4 => 'mciel_cisco_page',
    ),
    'c' => 
    array (
    ),
  ),
  'entreprise.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_entreprise_aucune',
      1 => 'mciel_entreprise_norm',
      2 => 'mciel_entreprise_get',
      3 => 'mciel_entreprise_set',
      4 => 'mciel_groupe_entreprise',
      5 => 'mciel_groupe_ecole',
      6 => 'mciel_groupe_entreprises',
      7 => 'mciel_groupe_ecoles',
      8 => 'mciel_ent_file',
      9 => 'mciel_ent_membre',
      10 => 'mciel_ent_appliquer',
      11 => 'mciel_ent_tous',
      12 => 'mciel_entreprise_profil',
      13 => 'mciel_entreprise_profil_save',
    ),
    'c' => 
    array (
    ),
  ),
  'comptes-envoi.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_envoi_comptes',
      1 => 'mciel_envoi_entreprise',
      2 => 'mciel_envoi_comptes_maison',
      3 => 'mciel_envoi_domaine',
      4 => 'mciel_envoi_groupe',
      5 => 'mciel_uid_envoi',
      6 => 'mciel_est_compte_envoi',
      7 => 'mciel_envoi_mdp',
      8 => 'mciel_envoi_conformer',
      9 => 'mciel_envoi_tout',
    ),
    'c' => 
    array (
    ),
  ),
  'synology-apps.php' => 
  array (
    'f' => 
    array (
      0 => 'mciel_syno_opts',
      1 => 'mciel_syno_niveaux',
      2 => 'mciel_syno_catalogue',
      3 => 'mciel_syno_niveaux_sync',
      4 => 'mciel_syno_personnes',
      5 => 'mciel_syno_exclus',
      6 => 'mciel_syno_vcard_esc',
      7 => 'mciel_syno_vcard',
      8 => 'mciel_syno_dav',
      9 => 'mciel_syno_dav_liste',
      10 => 'mciel_syno_carnet_sync',
      11 => 'mciel_syno_chat_poster',
      12 => 'mciel_syno_sync',
      13 => 'mciel_syno_page',
    ),
    'c' => 
    array (
    ),
  ),
);
