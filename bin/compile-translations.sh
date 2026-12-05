#!/usr/bin/env bash
#
# Compile the .po files into the .mo and .json files WordPress loads.
#
#     bin/compile-translations.sh [OUT_DIR]     # OUT_DIR defaults to languages/
#
# The release script runs it into languages/, and CI runs it into a scratch
# directory to know that every .po compiles and that no script lost its
# translations. The .mo and .json files are not committed.
#
# Both wp-cli commands read a scratch copy of the .po files, so the same
# invocation works on every wp-cli i18n-command (CI installs the latest wp-cli,
# so the version moves without notice):
#   - up to 2.6, make-json deletes the JS-only strings from the .po it reads
#     unless passed --no-purge;
#   - 2.7 removed that flag (passing it is now a fatal "unknown parameter")
#     and does the same filtering in make-mo instead.
# make-json runs first, so on 2.6 make-mo compiles the already-purged copy. On
# every version, then, the .mo leaves out the strings only the JS uses (they
# ship in the .json), the output is the same, and the committed .po files are
# never modified.
#
# A script's strings are read from `<domain>-<locale>-<md5 of its path>.json`
# (the path inside the plugin, as the .pot cites it). make-json names the files
# after the references in the .po, so a .po that lost them, or a script that was
# renamed, compiles without a word and the translations are gone. The last step
# fails on that.

set -euo pipefail

DOMAIN="arkid-catalogue-link"
ROOT="$(cd -- "$(dirname -- "$0")/.." && pwd)"
OUT_DIR="${1:-${ROOT}/languages}"

cd "${ROOT}"

for tool in wp node; do
	command -v "$tool" >/dev/null 2>&1 || {
		echo "[translations] Required tool '$tool' is not installed." >&2
		exit 1
	}
done

mkdir -p "${OUT_DIR}"
PO_DIR="$(mktemp -d)"
trap 'rm -rf "${PO_DIR}"' EXIT
cp -p languages/*.po "${PO_DIR}/"

wp i18n make-json "${PO_DIR}" "${OUT_DIR}" --pretty-print >/dev/null
wp i18n make-mo "${PO_DIR}" "${OUT_DIR}" >/dev/null

# Every script the .pot cites has a .json for every language.
missing=0
while IFS= read -r script; do
	hash="$(node -p "require('node:crypto').createHash('md5').update(process.argv[1]).digest('hex')" "${script}")"
	for po in languages/${DOMAIN}-*.po; do
		locale="${po#languages/${DOMAIN}-}"
		locale="${locale%.po}"
		file="${OUT_DIR}/${DOMAIN}-${locale}-${hash}.json"
		if [ ! -s "${file}" ]; then
			echo "[translations] No ${file##*/} for ${script}: its strings are not in ${po}." >&2
			missing=1
		fi
	done
done < <(grep '^#: ' "languages/${DOMAIN}.pot" | tr ' ' '\n' | sed 's/:[0-9]*$//' | grep -E '^build/.+\.js$' | sort -u)

[ "${missing}" -eq 0 ] || exit 1
echo "[translations] Compiled $(ls "${OUT_DIR}"/*.mo | wc -l) .mo and $(ls "${OUT_DIR}"/*.json | wc -l) .json files into ${OUT_DIR}."
