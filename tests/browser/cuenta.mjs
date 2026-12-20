import assert from 'node:assert/strict';
import axe from 'axe-core';
import { chromium } from 'playwright-core';

const base = process.env.NEXORA_PRUEBAS_URL ?? 'http://127.0.0.1:8000';
const correo = process.env.NEXORA_PRUEBAS_CORREO;
const clave = process.env.NEXORA_PRUEBAS_CLAVE;
if (!correo || !clave) throw new Error('Configura una cuenta verificada de prueba mediante las variables NEXORA_PRUEBAS_CORREO y NEXORA_PRUEBAS_CLAVE.');

const navegador = await chromium.launch({ executablePath: process.env.NEXORA_NAVEGADOR });
const principal = await navegador.newPage();
const secundaria = await navegador.newPage();

async function acceso(pagina) {
    pagina.setDefaultTimeout(10000);
    await pagina.goto(new URL('/iniciar-sesion', base).href);
    await pagina.getByLabel('Correo electrónico').fill(correo);
    await pagina.getByLabel('Contraseña', { exact: true }).fill(clave);
    await pagina.getByRole('button', { name: 'Iniciar sesión' }).click();
    await pagina.waitForURL(url => url.pathname === '/dashboard');
}

async function accesibilidad(pagina, vista) {
    await pagina.addScriptTag({ content: axe.source });
    const resultado = await pagina.evaluate(() => window.axe.run());
    assert.deepEqual(resultado.violations.map(({ id, nodes }) => ({ id, elementos: nodes.map(nodo => nodo.target) })), [], vista);
}

try {
    await acceso(principal);
    await acceso(secundaria);
    await principal.getByRole('link', { name: 'Mi cuenta' }).click();
    await principal.getByRole('heading', { name: 'Perfil y preferencias', exact: true }).waitFor();
    await accesibilidad(principal, 'Perfil');
    await principal.getByRole('link', { name: 'Seguridad y sesiones' }).click();
    await principal.waitForURL(url => url.pathname === '/confirmar-contrasena');
    await principal.getByLabel('Contraseña', { exact: true }).fill(clave);
    await principal.getByRole('button', { name: 'Confirmar contraseña' }).click();
    await principal.waitForURL(url => url.pathname === '/cuenta/seguridad');
    await principal.getByRole('button', { name: 'Configurar segundo factor' }).click();
    await principal.getByRole('img', { name: 'Código QR para configurar el segundo factor' }).waitFor();
    await principal.getByRole('button', { name: 'Ver clave de configuración manual' }).click();
    await principal.getByRole('button', { name: 'Ocultar clave de configuración' }).waitFor();
    await principal.getByRole('button', { name: 'Ocultar clave de configuración' }).click();
    await principal.getByRole('button', { name: 'Desactivar segundo factor' }).click();
    await principal.getByRole('alertdialog').getByRole('button', { name: 'Desactivar', exact: true }).click();
    await principal.getByRole('button', { name: 'Configurar segundo factor' }).waitFor();
    await principal.getByRole('button', { name: 'Revocar sesión', exact: true }).click();
    await principal.getByRole('alertdialog').getByRole('button', { name: 'Revocar sesión', exact: true }).click();
    await principal.getByText('Sesión revocada.', { exact: true }).waitFor();
    await secundaria.goto(new URL('/dashboard', base).href);
    await secundaria.waitForURL(url => url.pathname === '/iniciar-sesion');
    await secundaria.setViewportSize({ width: 320, height: 850 });
    await accesibilidad(secundaria, 'Ingreso móvil');
    await principal.getByRole('link', { name: 'Perfil y preferencias' }).click();
    await principal.getByRole('button', { name: 'Cerrar sesión' }).click();
    await principal.waitForURL(url => url.pathname === '/');
    await principal.getByRole('heading', { name: 'Conecta tu empresa. Transforma tus operaciones.' }).waitFor();
    console.log('Navegador verificado con ingreso, salida, perfil, configuración TOTP, foco accesible y revocación real entre dos sesiones.');
} finally {
    await navegador.close();
}
