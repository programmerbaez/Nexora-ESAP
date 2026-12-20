import assert from 'node:assert/strict';
import axe from 'axe-core';
import { chromium } from 'playwright-core';

const base = process.env.NEXORA_PRUEBAS_URL ?? 'http://127.0.0.1:8000';
const correo = process.env.NEXORA_PRUEBAS_CORREO;
const clave = process.env.NEXORA_PRUEBAS_CLAVE;
if (!correo || !clave) throw new Error('Configura una cuenta verificada vinculada a la empresa ficticia.');

const navegador = await chromium.launch({ executablePath: process.env.NEXORA_NAVEGADOR });
const pagina = await navegador.newPage({ viewport: { width: 1280, height: 960 } });
pagina.setDefaultTimeout(10000);
const rol = (tipo, name) => pagina.getByRole(tipo, { name, exact: true });
const boton = nombre => rol('button', nombre);
const apertura = titulo => rol('dialog', titulo);

async function accesibilidad(vista) {
    await pagina.addScriptTag({ content: axe.source });
    const resultado = await pagina.evaluate(() => window.axe.run());
    assert.deepEqual(resultado.violations.map(({ id, nodes }) => ({ id, elementos: nodes.map(nodo => nodo.target) })), [], vista);
}

try {
    await pagina.goto(new URL('/iniciar-sesion', base).href);
    await pagina.getByLabel('Correo electrónico', { exact: true }).fill(correo);
    await pagina.getByLabel('Contraseña', { exact: true }).fill(clave);
    await boton('Iniciar sesión').click();
    await rol('heading', 'Dashboard').waitFor();
    await rol('combobox', 'Empresa activa').selectOption({ label: 'Alimentos Río Claro · Empresa ficticia' });
    await pagina.getByText('Demostración · Datos ficticios', { exact: true }).waitFor();
    await rol('heading', 'Indicadores empresariales').waitFor();
    await boton('Mes siguiente').waitFor();
    await accesibilidad('Dashboard de escritorio');
    await boton('Mes siguiente').click();
    await boton('Mes anterior').click();

    await Promise.all([
        pagina.waitForResponse(respuesta => respuesta.url().endsWith('/dashboard/contexto') && respuesta.request().method() === 'POST'),
        rol('combobox', 'Sede activa').selectOption({ label: 'Sede Industrial Ficticia' }),
    ]);
    await rol('heading', 'Indicadores empresariales').waitFor();
    await boton('Buscar en la organización').click();
    await pagina.getByLabel('Nombre o código', { exact: true }).fill('empaque');
    await boton('Buscar').click();
    await apertura('Buscar en la organización').getByText('Planta de Empaque de Ejemplo', { exact: true }).waitFor();
    await pagina.keyboard.press('Escape');

    await boton('Centro de notificaciones').click();
    await apertura('Centro de notificaciones').getByText('Demostración disponible', { exact: true }).waitFor();
    await pagina.keyboard.press('Escape');
    await boton('Mensajes').click();
    await apertura('Mensajes').getByText('Mensaje del equipo de calidad', { exact: true }).waitFor();
    await pagina.keyboard.press('Escape');

    await boton('Personalizar').click();
    const panel = apertura('Personalizar widgets');
    await panel.getByRole('checkbox', { name: 'Tareas pendientes', exact: true }).uncheck();
    await panel.getByRole('button', { name: 'Subir Calendario', exact: true }).click();
    await boton('Guardar disposición').click();
    await panel.waitFor({ state: 'hidden' });
    await pagina.reload();
    await rol('heading', 'Calendario').waitFor();
    assert.equal(await rol('heading', 'Tareas pendientes').count(), 0);
    const titulos = await pagina.locator('main h2').allTextContents();
    assert.ok(titulos.indexOf('Calendario') < titulos.indexOf('Actividad reciente'));

    await pagina.setViewportSize({ width: 320, height: 850 });
    await pagina.evaluate(() => window.scrollTo(0, 0));
    assert.equal(await pagina.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    await boton('Abrir navegación').focus();
    await pagina.keyboard.press('Enter');
    await apertura('Nexora ERP').getByRole('link', { name: 'Organización activa' }).waitFor();
    await pagina.keyboard.press('Escape');
    assert.equal(await pagina.evaluate(() => document.activeElement.getAttribute('aria-label')), 'Abrir navegación');
    await accesibilidad('Dashboard móvil');

    await rol('link', 'Mi cuenta').click();
    await boton('Cerrar sesión').click();
    await pagina.waitForURL(url => url.pathname === '/');
    console.log('Dashboard verificado con sede, búsqueda, notificaciones, mensajes de demostración, preferencias persistentes y teclado móvil.');
} finally {
    await navegador.close();
}
