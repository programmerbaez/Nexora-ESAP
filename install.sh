#!/bin/sh
set -eu
cd -- "$(dirname -- "$0")"
if ! command -v node >/dev/null 2>&1; then
    printf '%s\n' 'Instala Node.js 22.12 o posterior con npm y agrega node al PATH.' >&2
    exit 1
fi
exec node scripts/nexora.mjs install "$@"
