#!/usr/bin/env bash
# Supprime 3 repositories qui pointent vers des entités inexistantes
# (App\Entity\ActorCategory, Organisation, AdministrativeScope). Aucun code ne les utilise.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
for f in ActorCategoryRepository OrganisationRepository AdministrativeScopeRepository; do
  p="symfony/src/Repository/$f.php"
  if git ls-files --error-unmatch "$p" >/dev/null 2>&1; then git rm -q "$p"; echo "supprimé : $p"
  elif [ -f "$p" ]; then rm "$p"; echo "supprimé : $p"; fi
done
