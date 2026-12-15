#!/usr/bin/env bash
# Build an installable zip of the Graph Grid Zabbix module.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST="${ROOT}/dist"
MODULE_NAME="graph_grid"
STAGE="${DIST}/${MODULE_NAME}"
VERSION="$(python3 - <<'PY' 2>/dev/null || true
import json
print(json.load(open("manifest.json"))["version"])
PY
)"

if [[ -z "${VERSION}" ]]; then
	VERSION="$(sed -n 's/.*"version"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' "${ROOT}/manifest.json" | head -1)"
fi

ZIP_NAME="${MODULE_NAME}-${VERSION}.zip"

rm -rf "${STAGE}"
mkdir -p "${STAGE}" "${DIST}"

# Installable module contents only (repo extras stay outside the zip).
rsync -a \
	--exclude '.git/' \
	--exclude 'dist/' \
	--exclude 'docker/' \
	--exclude 'docs/' \
	--exclude 'scripts/' \
	--exclude '.gitignore' \
	--exclude '.env' \
	--exclude '.env.*' \
	--exclude '*.zip' \
	--exclude '.DS_Store' \
	"${ROOT}/" "${STAGE}/"

# Keep LICENSE and README inside the package for operators.
cd "${DIST}"
rm -f "${ZIP_NAME}"
zip -r "${ZIP_NAME}" "${MODULE_NAME}" >/dev/null
rm -rf "${STAGE}"

echo "Created ${DIST}/${ZIP_NAME}"
