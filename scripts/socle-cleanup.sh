#!/usr/bin/env bash
# Nettoyage du socle : à lancer UNE fois depuis la racine du projet,
# après avoir dézippé 02-socle.zip.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

echo "1) Retrait de node_modules du suivi git (les fichiers restent sur le disque)"
for d in symfony/vue/node_modules node_modules vue/node_modules; do
  if [ -n "$(git ls-files "$d" | head -n 1)" ]; then
    git rm -r -q --cached "$d"
    echo "   - $d retiré de l'index"
  fi
done

echo "2) Normalisation des fins de ligne (CRLF -> LF)"
git add --renormalize .

echo "3) Ajout des fichiers du correctif"
git add .gitignore .gitattributes vue/package-lock.json scripts/socle-cleanup.sh

echo
git status --short | head -n 30
echo "..."
echo "Vérifie puis commite :  git commit -m \"Socle : lockfile résolu, node_modules hors git, fins de ligne LF\""
