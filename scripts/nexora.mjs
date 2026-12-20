import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { closeSync, existsSync, mkdirSync, openSync, readFileSync, rmdirSync, unlinkSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:net';
import { createServer as crearControl } from 'node:http';
import { fileURLToPath } from 'node:url';
import { setTimeout as esperar } from 'node:timers/promises';

const [, , accion, ...opciones] = process.argv;
const raiz = fileURLToPath(new URL('../', import.meta.url));
process.chdir(raiz);
const host = '127.0.0.1';
const estadoArchivo = 'storage/framework/nexora-servicios.json';
const bloqueo = 'storage/framework/nexora-operacion';
const registro = 'storage/logs/nexora-servicios.log';
const windows = process.platform === 'win32';
const entorno = { ...process.env };
delete entorno.PHP_CLI_SERVER_WORKERS;

function ejecutar(comando, argumentos, capturar = false) {
    const resultado = spawnSync(comando, argumentos, {
        // Composer y npm se distribuyen como archivos .bat o .cmd en Windows.
        shell: windows && ['composer', 'npm'].includes(comando),
        stdio: capturar ? ['ignore', 'pipe', 'inherit'] : 'inherit',
        encoding: 'utf8',
        env: entorno,
    });
    if (resultado.error || resultado.status !== 0) {
        throw new Error(`Falló ${comando} ${argumentos.join(' ')}. Comprueba su instalación, el PATH y los mensajes anteriores.`);
    }
    return resultado.stdout?.trim();
}

function requisitos() {
    console.log(`Sistema: ${process.platform} (${process.arch}).`);
    const php = ejecutar('php', ['-r', 'echo PHP_VERSION, " ", PHP_OS_FAMILY, " ", PHP_INT_SIZE * 8;'], true);
    const [mayor, menor] = php.split('.').map(Number);
    console.log(`PHP: ${php} bits.`);
    if (mayor !== 8 || menor < 3) throw new Error('Instala PHP CLI 8.3 o posterior de la serie 8.');
    const extensiones = ejecutar('php', ['-m'], true).toLowerCase().split(/\s+/);
    const faltantes = ['ctype', 'dom', 'fileinfo', 'filter', 'hash', 'mbstring', 'openssl', 'pdo',
        'pdo_sqlite', 'session', 'tokenizer', 'xml', 'phar'].filter(extension => !extensiones.includes(extension));
    if (faltantes.length) throw new Error(`Habilita estas extensiones en el php.ini de la CLI: ${faltantes.join(', ')}.`);
    const composer = ejecutar('composer', ['--version', '--no-ansi'], true);
    if (!/^Composer version 2\./.test(composer)) throw new Error('Instala Composer 2.');
    console.log(composer.split('\n')[0]);
    console.log(`Node.js: ${process.version}. npm: ${ejecutar('npm', ['--version'], true)}.`);
    if (!existsSync('composer.lock') || !existsSync('package-lock.json')) {
        throw new Error('Faltan archivos de bloqueo. Extrae el ZIP completo.');
    }
    ejecutar('composer', ['check-platform-reqs', '--lock', '--no-interaction']);
}

function puertoDisponible(puerto) {
    return new Promise((resolver, rechazar) => {
        const prueba = createServer();
        prueba.once('error', error => {
            const detalle = error.code === 'EADDRINUSE' ? 'Está ocupado. Usa otro con --port.' : `Comprueba los permisos de red (${error.code}).`;
            rechazar(new Error(`El puerto ${puerto} no está disponible en ${host}. ${detalle}`));
        });
        prueba.listen(puerto, host, () => prueba.close(resolver));
    });
}

function leerEstado() {
    if (!existsSync(estadoArchivo)) return null;
    let estado;
    try {
        estado = JSON.parse(readFileSync(estadoArchivo, 'utf8'));
    } catch {
        throw new Error('No se pudo leer el archivo de control de servicios.');
    }
    if (!estado || !Number.isInteger(estado.control) || estado.control < 1 || estado.control > 65535
        || !Number.isInteger(estado.puerto) || estado.puerto < 1 || estado.puerto > 65535
        || !/^[a-f0-9]{64}$/.test(estado.token)) {
        throw new Error('El archivo de control de servicios contiene datos inválidos.');
    }
    return estado;
}

async function control(estado, detener = false) {
    let respuesta;
    try {
        respuesta = await fetch(`http://${host}:${estado.control}/`, {
            method: detener ? 'POST' : 'GET',
            headers: { Authorization: `Bearer ${estado.token}` },
            redirect: 'error',
            signal: AbortSignal.timeout(7000),
        });
    } catch (error) {
        if (error.cause?.code === 'ECONNREFUSED') return false;
        throw new Error(`El supervisor local no respondió. Consulta ${registro}.`);
    }
    return respuesta.status === 204;
}

async function comprobarWeb(puerto) {
    for (const ruta of ['/up', '/']) {
        try {
            const respuesta = await fetch(`http://${host}:${puerto}${ruta}`, {
                redirect: 'error', signal: AbortSignal.timeout(2000),
            });
            if (!respuesta.ok) throw new Error();
            if (ruta === '/up' && (await respuesta.json()).estado !== 'operativo') throw new Error();
            if (ruta === '/') {
                const html = await respuesta.text();
                if (!html.includes('data-page=') || !html.includes('/build/assets/')) throw new Error();
            }
        } catch {
            throw new Error(`Falló la comprobación HTTP de ${ruta}. Consulta ${registro} y los registros de Laravel.`);
        }
    }
}

async function supervisar(puerto, trabajador) {
    const procesos = [];
    let detener;
    const fin = new Promise(resolver => { detener = resolver; });
    const token = randomBytes(32).toString('hex');
    const controlLocal = crearControl(async (peticion, respuesta) => {
        if (peticion.headers.authorization !== `Bearer ${token}`) {
            respuesta.writeHead(404).end();
        } else if (peticion.method === 'POST') {
            detener();
            await detenidos;
            respuesta.writeHead(204).end();
        } else {
            respuesta.writeHead(204).end();
        }
    });

    function servicio(nombre, argumentos, cwd = raiz) {
        const hijo = spawn('php', argumentos, { cwd, env: entorno, stdio: ['ignore', 1, 2], windowsHide: true });
        const terminado = new Promise(resolver => {
            hijo.once('close', (codigo) => {
                console.log(`Finalizó ${nombre} (código ${codigo ?? 'señal'}).`);
                detener();
                resolver();
            });
            hijo.once('error', error => console.error(`No se pudo iniciar ${nombre}: ${error.message}`));
        });
        procesos.push({ hijo, terminado });
        return hijo;
    }

    const detenidos = fin.then(async () => {
        for (const { hijo } of procesos) hijo.kill();
        await Promise.all(procesos.map(({ terminado }) => terminado));
        controlLocal.close();
    });
    process.once('SIGTERM', detener);
    process.once('SIGINT', detener);
    process.once('disconnect', () => { if (!publicado) detener(); });
    let publicado = false;

    try {
        await new Promise((resolver, rechazar) => {
            controlLocal.once('error', rechazar);
            controlLocal.listen(0, host, resolver);
        });
        const router = fileURLToPath(new URL('../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php', import.meta.url));
        const servidor = servicio('HTTP', ['-S', `${host}:${puerto}`, router], 'public');
        for (let intento = 0; ; intento++) {
            await esperar(200);
            if (servidor.exitCode !== null || servidor.signalCode !== null || !servidor.pid) throw new Error('El servidor HTTP terminó.');
            try {
                await comprobarWeb(puerto);
                break;
            } catch (error) {
                if (intento === 19) throw error;
            }
        }
        if (trabajador) {
            servicio('la cola SQLite', ['artisan', 'queue:work', 'database', '--sleep=2', '--timeout=0', '--no-interaction']);
            servicio('el programador', ['artisan', 'schedule:work', '--no-interaction']);
        }
        process.once('message', mensaje => {
            if (mensaje === 'recibido') {
                publicado = true;
                process.disconnect();
            }
        });
        process.send({ control: controlLocal.address().port, puerto, token });
    } catch (error) {
        console.error(error.message);
        detener();
        if (process.connected) process.disconnect();
    }
}

async function iniciar(puerto, trabajador) {
    const log = openSync(registro, 'a');
    try {
        const supervisor = spawn(process.execPath, [fileURLToPath(import.meta.url), 'supervisar', String(puerto), String(trabajador)], {
            detached: true, stdio: ['ignore', log, log, 'ipc'], windowsHide: true,
        });
        try {
            await new Promise((resolver, rechazar) => {
                const temporizador = setTimeout(() => {
                    if (supervisor.connected) supervisor.disconnect();
                    rechazar(new Error('El arranque superó el tiempo de espera.'));
                }, 25000);
                let recibido = false;
                supervisor.once('error', rechazar);
                supervisor.once('disconnect', () => {
                    clearTimeout(temporizador);
                    if (recibido) resolver();
                    else rechazar(new Error(`Falló el arranque. Consulta ${registro}.`));
                });
                supervisor.once('message', estado => {
                    try {
                        writeFileSync(estadoArchivo, JSON.stringify(estado), { mode: 0o600 });
                        recibido = true;
                        supervisor.send('recibido');
                    } catch (error) {
                        rechazar(error);
                    }
                });
            });
        } finally {
            if (supervisor.connected) supervisor.disconnect();
            supervisor.unref();
        }
    } finally {
        closeSync(log);
    }
}

async function principal() {
    const [mayor, menor] = process.versions.node.split('.').map(Number);
    if (mayor < 22 || (mayor === 22 && menor < 12)) throw new Error('Instala Node.js 22.12 o posterior.');
    if (accion === 'supervisar' && process.send) return supervisar(Number(opciones[0]), opciones[1] === 'true');
    const puerto = opciones.length === 0 ? 8000 : Number(opciones[1]);
    if (!['install', 'start', 'stop', 'doctor'].includes(accion)
        || (opciones.length && (!['start', 'doctor'].includes(accion) || opciones.length !== 2
            || opciones[0] !== '--port' || !/^\d+$/.test(opciones[1]) || puerto < 1 || puerto > 65535))) {
        throw new Error('Usa install, stop, start [--port PUERTO] o doctor [--port PUERTO].');
    }

    if (accion !== 'doctor') {
        try {
            mkdirSync(bloqueo);
        } catch (error) {
            if (error.code !== 'EEXIST') throw error;
            throw new Error(`Hay una operación en curso. Si un cierre abrupto dejó el bloqueo, compruébalo antes de retirar el directorio vacío ${bloqueo}.`);
        }
    }
    try {
        const estado = leerEstado();
        const activo = estado && await control(estado, accion === 'stop');
        if (accion === 'stop') {
            if (estado) unlinkSync(estadoArchivo);
            console.log(activo ? 'Servicios de Nexora detenidos.' : 'Nexora ya estaba detenido.');
            return;
        }
        if (accion === 'install' && activo) throw new Error('Ejecuta stop antes de reinstalar las dependencias.');
        requisitos();
        if (accion === 'install') {
            if (!existsSync('.env')) writeFileSync('.env', readFileSync('.env.example'), { flag: 'wx', mode: 0o600 });
            ejecutar('composer', ['install', '--no-interaction', '--prefer-dist']);
            ejecutar('php', ['scripts/entorno.php', 'install']);
            ejecutar('npm', ['ci', '--include=dev', '--include=optional']);
            ejecutar('npm', ['run', 'build']);
            ejecutar('php', ['artisan', 'nexora:administrador', '--instalacion', ...(process.stdin.isTTY ? [] : ['--no-interaction'])]);
            console.log('Instalación completa. Ejecuta start para abrir Nexora ERP.');
            return;
        }

        if (!existsSync('.env') || !existsSync('vendor/autoload.php') || !existsSync('node_modules/vite/package.json')) {
            throw new Error('Faltan archivos de instalación. Ejecuta install.');
        }
        const trabajador = ejecutar('php', ['scripts/entorno.php', 'queue'], true) === 'database';
        if (activo) {
            await comprobarWeb(estado.puerto);
            console.log(`Nexora está en ejecución en http://${host}:${estado.puerto}.`);
            if (opciones.length && puerto !== estado.puerto) {
                await puertoDisponible(puerto);
                if (accion === 'start') throw new Error('Ejecuta stop antes de cambiar el puerto.');
            }
        } else {
            await puertoDisponible(puerto);
            if (accion === 'start') {
                await iniciar(puerto, trabajador);
                console.log(`Nexora está disponible en http://${host}:${puerto}. Registro: ${registro}.`);
            } else {
                console.log(`Puerto ${puerto} disponible. Al ejecutar start se comprobarán / y /up.`);
            }
        }
        if (accion === 'doctor') console.log('Entorno local verificado.');
    } finally {
        if (accion !== 'doctor') rmdirSync(bloqueo);
    }
}

principal().catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});
