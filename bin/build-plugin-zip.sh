#!/usr/bin/env bash
#
# Build a release zip of the plugin.
#
# Includes only the files needed at runtime on the merchant's WP install:
#   - the main plugin file + uninstall.php
#   - includes/ (PSR-4 PHP)
#   - build/   (compiled JS / CSS / asset manifests)
#   - vendor/  (production Composer deps only — no dev tools), installed into
#              the staging directory from composer.json + composer.lock
#   - composer.json (Plugin Check expects it beside a shipped vendor/)
#   - languages/ (.pot + .po, plus the .mo/.json compiled below)
#   - assets/, readme.txt (WP plugin manifest), license.txt
#
# Excludes everything else (src, tests, node_modules, dotfiles, dev configs,
# README.md, package.json, composer.lock, phpunit/phpcs/phpstan configs, …).
#
# Behaviour:
#   1. Build a fresh `npm run build` so build/ is current, and compile the
#      translations.
#   2. Stage only the whitelisted files into a temp dir.
#   3. Install vendor/ there with --no-dev --optimize-autoloader, from the lock
#      file. The working tree's vendor/ (with phpunit, phpcs and the rest) is
#      never copied and never touched, so a release cannot pick it up, and a
#      developer's install is left as it was.
#   4. Check the payload (bin/check-release-payload.php): a dev package, a test
#      folder or any file outside the list above fails the build. WordPress.org
#      turned down a zip whose vendor/ held the dev tools.
#   5. Zip it.

set -euo pipefail

NAME="arkid-catalogue-link"
ROOT="$(cd -- "$(dirname -- "$0")/.." && pwd)"
ZIP_PATH="${ROOT}/${NAME}.zip"

cd "${ROOT}"

# Fail before doing any work rather than after staging everything.
for tool in npm composer php wp zip; do
	command -v "$tool" >/dev/null 2>&1 || {
		echo "[plugin-zip] Required tool '$tool' is not installed." >&2
		exit 1
	}
done

echo "[plugin-zip] Compiling production assets…"
npm run build --silent

echo "[plugin-zip] Compiling translations (.mo + .json)…"
# Generated artifacts are gitignored and rebuilt fresh on every release so
# they always match the committed .po sources and the current build/ output
# (the JSON filename hash is md5(scriptHandleSrc), so it must point at build/).
# Run inside the devcontainer (wp-cli is on PATH there); make-mo/make-json need
# no WordPress install. The script also fails when a script has lost its strings.
bash bin/compile-translations.sh languages

# Stage into a temp dir so the zip has a clean ${NAME}/ root folder.
STAGE_DIR="$(mktemp -d)"
trap 'rm -rf "${STAGE_DIR}"' EXIT
PAYLOAD="${STAGE_DIR}/${NAME}"
mkdir -p "${PAYLOAD}"

echo "[plugin-zip] Staging release payload…"
cp -p "${NAME}.php" "${PAYLOAD}/"
cp -p uninstall.php "${PAYLOAD}/"
cp -p readme.txt    "${PAYLOAD}/"
cp -p license.txt   "${PAYLOAD}/"
cp -p composer.json "${PAYLOAD}/"
cp -rp assets/      "${PAYLOAD}/assets"
cp -rp build/       "${PAYLOAD}/build"
cp -rp includes/    "${PAYLOAD}/includes"
cp -rp languages/   "${PAYLOAD}/languages"

echo "[plugin-zip] Installing the production Composer dependencies into the payload…"
# From the lock, into the payload: the autoloader's class map is made from the
# staged includes/, and only the `packages` of the lock are installed, never the
# `packages-dev`. No plugins or scripts run: a dev package's installer has no
# business in a release. The lock is not shipped (composer.json is: Plugin Check
# expects it beside a shipped vendor/).
cp -p composer.lock "${PAYLOAD}/composer.lock"
composer install \
	--working-dir="${PAYLOAD}" \
	--no-dev --optimize-autoloader --no-plugins --no-scripts \
	--no-interaction --no-progress --quiet
rm -f "${PAYLOAD}/composer.lock"

# Belt-and-braces cleanup of files that should never end up in a release.
find "${PAYLOAD}" -name '.DS_Store' -delete
find "${PAYLOAD}" -name '.git' -type d -prune -exec rm -rf {} + 2>/dev/null || true
find "${PAYLOAD}" -name '.gitkeep' -delete
find "${PAYLOAD}" -name '.gitignore' -delete
find "${PAYLOAD}" -name '.gitattributes' -delete
find "${PAYLOAD}" -name 'phpunit.xml*' -delete
find "${PAYLOAD}" -path '*/tests' -type d -prune -exec rm -rf {} + 2>/dev/null || true

php "${ROOT}/bin/check-release-payload.php" "${PAYLOAD}" "${ROOT}/composer.lock"

rm -f "${ZIP_PATH}"
echo "[plugin-zip] Creating ${ZIP_PATH}…"
( cd "${STAGE_DIR}" && zip -qr "${ZIP_PATH}" "${NAME}" )

echo
echo "[plugin-zip] Done. $(du -h "${ZIP_PATH}" | cut -f1) — $(unzip -Z -1 "${ZIP_PATH}" | wc -l) files"
