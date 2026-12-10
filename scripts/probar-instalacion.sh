#!/bin/sh
# Ejecutar desde una copia recién extraída del ZIP.
set -eu
cd -- "$(dirname -- "$0")/.."
puerto="${1:-19427}"
if [ -e .env ] || [ -e database/database.sqlite ]; then
    printf '%s\n' 'Usa una copia nueva del ZIP para esta prueba.' >&2
    exit 1
fi

trap './stop.sh' 0
./install.sh
php -r '$db = new PDO("sqlite:database/database.sqlite"); $db->exec("CREATE TABLE verificacion (valor TEXT); INSERT INTO verificacion VALUES (char(65));");'
firma="$(cksum .env)"
./install.sh
test "$firma" = "$(cksum .env)"
php -r '$db = new PDO("sqlite:database/database.sqlite"); exit($db->query("SELECT valor FROM verificacion")->fetchColumn() === "A" ? 0 : 1);'

node --input-type=module <<'JS'
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createServer } from 'node:net';

const servidor = createServer();
servidor.listen(0, '127.0.0.1', () => {
    try {
        const argumentos = ['--port', String(servidor.address().port)];
        for (const comando of ['./doctor.sh', './start.sh']) {
            const resultado = spawnSync(comando, argumentos, { encoding: 'utf8' });
            assert.equal(resultado.status, 1, resultado.stdout + resultado.stderr);
            assert.match(resultado.stderr, /Está ocupado/);
        }
        assert.equal(spawnSync('./stop.sh').status, 0);
        assert.ok(servidor.listening);
    } finally {
        servidor.close();
    }
});
JS

./doctor.sh --port "$puerto"
./start.sh --port "$puerto"
./start.sh --port "$puerto"
./doctor.sh --port "$puerto"
curl --fail --silent "http://127.0.0.1:$puerto/up" | php -r 'exit((json_decode(stream_get_contents(STDIN), true)["estado"] ?? "") === "operativo" ? 0 : 1);'
curl --fail --silent "http://127.0.0.1:$puerto/" | grep -q 'data-page='
./stop.sh
./stop.sh
./doctor.sh --port "$puerto"
