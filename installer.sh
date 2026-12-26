#!/usr/bin/env bash
# Installe les extensions MCIE sur un site WordPress.
set -euo pipefail
ICI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WP=""; ACTIVER=0; TOUT=0; SMTP=0; CHOIX=()

aide() { cat <<'A'
Utilisation : ./installer.sh --wp CHEMIN [options] extension [extension...]

  --wp CHEMIN     dossier de WordPress (celui qui contient wp-content)
  --liste         affiche les extensions disponibles
  --tout          installe toutes les extensions
  --activer       active les extensions installées (demande WP-CLI)
  --avec-smtp     installe aussi WP Mail SMTP depuis wordpress.org (demande WP-CLI)
  --aide          affiche cette aide

Exemple : ./installer.sh --wp /var/www/html --activer mcie-kanban mcie-stats
Une extension déjà présente est déplacée dans wp-content/sauvegardes-mcie avant d'être remplacée.
A
}
version() { sed -n 's/^.*Version: *\([0-9][0-9.]*\).*$/\1/p' "$ICI/plugins/$1/$1.php" | head -n 1; }
liste() { local d n; for d in "$ICI"/plugins/*/; do n="$(basename "$d")"; printf '%-28s %s\n' "$n" "$(version "$n")"; done; }
erreur() { echo "Erreur : $*" >&2; exit 1; }

while [ $# -gt 0 ]; do
  case "$1" in
    --wp) [ $# -ge 2 ] || erreur "--wp attend un chemin."; WP="$2"; shift ;;
    --liste) liste; exit 0 ;;
    --tout) TOUT=1 ;;
    --activer) ACTIVER=1 ;;
    --avec-smtp) SMTP=1 ;;
    --aide|-h) aide; exit 0 ;;
    -*) erreur "option inconnue : $1 (voir --aide)" ;;
    *) CHOIX+=("$1") ;;
  esac
  shift
done

[ -n "$WP" ] || { aide; exit 1; }
[ -d "$WP/wp-content/plugins" ] || erreur "$WP ne contient pas wp-content/plugins."
if [ "$TOUT" = 1 ]; then CHOIX=(); for d in "$ICI"/plugins/*/; do CHOIX+=("$(basename "$d")"); done; fi
[ "${#CHOIX[@]}" -gt 0 ] || [ "$SMTP" = 1 ] || erreur "indiquez au moins une extension, ou --tout."
if [ "$ACTIVER" = 1 ] || [ "$SMTP" = 1 ]; then command -v wp >/dev/null || erreur "WP-CLI (commande wp) est introuvable."; fi
for n in ${CHOIX[@]+"${CHOIX[@]}"}; do
  case "$n" in */*|.*) erreur "nom d'extension non valide : $n" ;; esac
  [ -f "$ICI/plugins/$n/$n.php" ] || erreur "extension inconnue : $n (voir --liste)"
done

DEST="$WP/wp-content/plugins"; SAUV="$WP/wp-content/sauvegardes-mcie/$(date +%Y%m%d-%H%M%S)"
for n in ${CHOIX[@]+"${CHOIX[@]}"}; do
  if [ -e "$DEST/$n" ]; then
    mkdir -p "$SAUV"; printf 'Require all denied\n' > "$WP/wp-content/sauvegardes-mcie/.htaccess"
    mv "$DEST/$n" "$SAUV/$n"; echo "Sauvegarde : $SAUV/$n"
  fi
  cp -R "$ICI/plugins/$n" "$DEST/$n"
  if [ "$(id -u)" = 0 ]; then chown -R --reference="$DEST" "$DEST/$n" 2>/dev/null || true; fi
  echo "Installée : $n $(version "$n")"
  if [ "$ACTIVER" = 1 ]; then wp --path="$WP" plugin activate "$n"; fi
done
if [ "$SMTP" = 1 ]; then wp --path="$WP" plugin install wp-mail-smtp --activate; fi
echo "Terminé."
