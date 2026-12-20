import assert from 'node:assert/strict';
import axe from 'axe-core';
import { chromium } from 'playwright-core';

const base = process.env.NEXORA_PRUEBAS_URL ?? 'http://127.0.0.1:8000';
const correo = process.env.NEXORA_PRUEBAS_CORREO;
const clave = process.env.NEXORA_PRUEBAS_CLAVE;
if (!correo || !clave) throw new Error('Configura un administrador verificado de la empresa ficticia de un entorno descartable.');

const navegador = await chromium.launch({ executablePath: process.env.NEXORA_NAVEGADOR });
const pagina = await navegador.newPage({ viewport: { width: 1280, height: 960 } });
pagina.setDefaultTimeout(10000);
const rol = (tipo, name) => pagina.getByRole(tipo, { name, exact: true });

try {
    await pagina.goto(new URL('/iniciar-sesion', base).href);
    await pagina.getByLabel('Correo electrónico', { exact: true }).fill(correo);
    await pagina.getByLabel('Contraseña', { exact: true }).fill(clave);
    await rol('button', 'Iniciar sesión').click();
    await rol('heading', 'Dashboard').waitFor();
    await rol('combobox', 'Empresa activa').selectOption({ label: 'Alimentos Río Claro · Empresa ficticia' });
    await rol('link', 'Auditoría').click();
    await rol('heading', 'Auditoría empresarial').waitFor();

    await rol('combobox', 'Acción').selectOption('acceso');
    await rol('button', 'Aplicar filtros').click();
    await pagina.waitForURL(url => url.searchParams.get('accion') === 'acceso');
    await rol('button', 'Ver detalle').first().click();
    const detalle = pagina.getByRole('dialog');
    await detalle.getByText('Correlación', { exact: true }).waitFor();
    await pagina.keyboard.press('Escape');
    await rol('button', 'Verificar integridad').click();
    await pagina.getByText('Cadena verificada', { exact: true }).waitFor();

    const descargar = await rol('link', 'Exportar CSV').getAttribute('href');
    const csv = await pagina.request.get(new URL(descargar, base).href);
    assert.equal(csv.status(), 200);
    assert.match(await csv.text(), /Secuencia/);
    await pagina.getByLabel('Días de retención', { exact: true }).fill('120');
    await rol('button', 'Guardar política').click();
    await pagina.getByText('Plazo de retención actualizado para los eventos nuevos.', { exact: true }).waitFor();

    await pagina.addScriptTag({ content: axe.source });
    const resultado = await pagina.evaluate(() => window.axe.run());
    assert.deepEqual(resultado.violations.map(({ id, nodes }) => ({ id, elementos: nodes.map(nodo => nodo.target) })), []);
    await pagina.setViewportSize({ width: 320, height: 850 });
    await pagina.reload();
    await rol('heading', 'Auditoría empresarial').waitFor();
    assert.equal(await pagina.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    await rol('link', 'Mi cuenta').click();
    await rol('button', 'Cerrar sesión').click();
    await pagina.waitForURL(url => url.pathname === '/');
    console.log('Auditoría verificada con filtros, detalle, integridad, CSV, retención y vista móvil.');
} finally {
    await navegador.close();
}
