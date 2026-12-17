#!/usr/bin/env bash
# Build dist/HardalAnalytics.zip for Shopware Extensions → My extensions → Upload extension.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DIST="${ROOT}/dist"
STAGE="$(mktemp -d)"
TARGET="${STAGE}/HardalAnalytics"
ZIP="${DIST}/HardalAnalytics.zip"

cleanup() {
  rm -rf "${STAGE}"
}
trap cleanup EXIT

mkdir -p "${TARGET}/src" "${DIST}"
cp "${ROOT}/composer.json" "${ROOT}/LICENSE" "${ROOT}/README.md" "${ROOT}/.shopware-extension.yml" "${TARGET}/"
cp -a "${ROOT}/src/." "${TARGET}/src/"

rm -f "${ZIP}"
(
  cd "${STAGE}"
  zip -r -X "${ZIP}" "HardalAnalytics" >/dev/null
)

python3 - "${ZIP}" <<'PY'
import sys
import zipfile

path = sys.argv[1]
with zipfile.ZipFile(path) as archive:
    names = archive.namelist()

required = [
    "HardalAnalytics/composer.json",
    "HardalAnalytics/LICENSE",
    "HardalAnalytics/README.md",
    "HardalAnalytics/src/HardalAnalytics.php",
    "HardalAnalytics/.shopware-extension.yml",
    "HardalAnalytics/src/Resources/config/plugin.png",
    "HardalAnalytics/src/Resources/config/config.xml",
    "HardalAnalytics/src/Resources/config/services.xml",
    "HardalAnalytics/src/Resources/public/hardal-analytics.js",
]
missing = [name for name in required if name not in names]
if missing:
    raise SystemExit("zip is missing: " + ", ".join(missing))

for name in names:
    if name.startswith("/") or ".." in name.split("/"):
        raise SystemExit("unsafe zip entry: " + name)
    if not name.startswith("HardalAnalytics/"):
        raise SystemExit("zip entry is outside HardalAnalytics/: " + name)

print(path)
print(f"{len(names)} entries")
PY
