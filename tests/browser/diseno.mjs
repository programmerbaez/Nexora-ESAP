import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import axe from 'axe-core';

const base = process.env.NEXORA_PRUEBAS_URL ?? 'http://127.0.0.1:8000';
const browser = await chromium.launch({ executablePath: process.env.NEXORA_NAVEGADOR });
const pagina = await browser.newPage({ viewport: { width: 1440, height: 1000 }, colorScheme: 'light' });
pagina.setDefaultTimeout(10000);
const porRol = (rol, name) => pagina.getByRole(rol, { name, exact: true });
const tabla = pagina.getByRole('table');

async function textoVisible(texto) {
    await pagina.getByText(texto, { exact: true }).first().waitFor();
}

async function revisarAccesibilidad(vista) {
    await pagina.addScriptTag({ content: axe.source });
    const resultados = await pagina.evaluate(() => window.axe.run());
    assert.deepEqual(resultados.violations.map(({ id, nodes }) => ({ id, elementos: nodes.map(nodo => nodo.target) })), [], vista);
}

async function comprobarAncho() {
    assert.equal(await pagina.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true, 'El documento desborda horizontalmente.');
}

async function comprobarFoco(nombre) {
    assert.equal(await pagina.evaluate(() => document.activeElement?.getAttribute('aria-label') ?? document.activeElement?.textContent?.trim()), nombre);
}

try {
    await pagina.goto(new URL('/desarrollo/componentes', base).href);
    await porRol('heading', 'Sistema de diseño').waitFor();
    await comprobarAncho();
    if (process.env.NEXORA_CAPTURA) await pagina.screenshot({ path: process.env.NEXORA_CAPTURA, fullPage: true });
    await pagina.keyboard.press('Tab');
    await comprobarFoco('Saltar al contenido');
    await pagina.keyboard.press('Enter');
    assert.equal(await pagina.evaluate(() => document.activeElement.id), 'contenido');

    await revisarAccesibilidad('Escritorio claro');

    await porRol('button', 'Contraer navegación').click();
    await porRol('button', 'Expandir navegación').waitFor();
    await porRol('button', 'Expandir navegación').click();

    await porRol('button', 'Página siguiente').click();
    await textoVisible('Página 2 de 2');
    await porRol('combobox', 'Filtrar por estado').selectOption('revision');
    assert.equal(await tabla.getByRole('row').count(), 3);
    await porRol('searchbox', 'Buscar registros').fill('sin coincidencias');
    await textoVisible('Sin resultados');
    await porRol('button', 'Limpiar').click();
    assert.equal(await tabla.getByRole('row').count(), 5);

    const detalle = porRol('button', 'Ver detalle de Guía de operaciones');
    await detalle.focus();
    await pagina.keyboard.press('Enter');
    await porRol('dialog', 'Guía de operaciones').waitFor();
    await pagina.keyboard.press('Escape');
    await comprobarFoco('Ver detalle de Guía de operaciones');

    await porRol('button', 'Nuevo registro').focus();
    await pagina.keyboard.press('Enter');
    const modal = porRol('dialog', 'Nuevo registro');
    await modal.waitFor();
    await modal.getByRole('button', { name: 'Guardar registro' }).click();
    await textoVisible('Escribe el nombre del registro.');
    assert.equal(await modal.getByRole('textbox', { name: 'Nombre del registro' }).getAttribute('aria-invalid'), 'true');
    await revisarAccesibilidad('Formulario modal con error');
    for (let i = 0; i < 9; i++) {
        await pagina.keyboard.press('Tab');
        assert.equal(await pagina.evaluate(() => Boolean(document.activeElement.closest('[role="dialog"]'))), true);
    }
    await modal.getByRole('textbox', { name: 'Nombre del registro' }).fill('Registro de la prueba');
    await modal.getByRole('button', { name: 'Guardar registro' }).click();
    await textoVisible('Registro guardado');
    await comprobarFoco('Nuevo registro');

    await porRol('button', 'Probar eliminación').click();
    const confirmacion = porRol('alertdialog', '¿Eliminar el primer registro?');
    await confirmacion.waitFor();
    await comprobarFoco('Cancelar');
    await pagina.keyboard.press('Escape');
    await tabla.getByText('Registro de la prueba').waitFor();
    await porRol('button', 'Probar eliminación').click();
    await confirmacion.getByRole('button', { name: 'Eliminar registro' }).click();
    await textoVisible('Registro de ejemplo eliminado');
    assert.equal(await tabla.getByText('Registro de la prueba').count(), 0);
    await porRol('button', 'Cerrar notificación: Registro de ejemplo eliminado').click();

    const selector = porRol('combobox', 'Tema de la interfaz');
    await selector.selectOption('oscuro');
    await pagina.waitForFunction(() => document.documentElement.dataset.tema === 'oscuro');
    await pagina.reload();
    assert.equal(await selector.inputValue(), 'oscuro');
    await revisarAccesibilidad('Escritorio oscuro');
    await selector.selectOption('automatico');
    await pagina.emulateMedia({ colorScheme: 'light' });
    await pagina.waitForFunction(() => document.documentElement.dataset.tema === 'claro');
    await pagina.emulateMedia({ colorScheme: 'dark' });
    await pagina.waitForFunction(() => document.documentElement.dataset.tema === 'oscuro');

    for (const ancho of [1024, 768, 390, 320]) {
        await pagina.setViewportSize({ width: ancho, height: 900 });
        await comprobarAncho();
    }
    await selector.selectOption('claro');
    await revisarAccesibilidad('Móvil de 320 px');
    await porRol('button', 'Abrir navegación').focus();
    await pagina.keyboard.press('Enter');
    const menu = porRol('dialog', 'Nexora ERP');
    await menu.getByRole('link', { name: 'Inicio' }).waitFor();
    await revisarAccesibilidad('Navegación móvil abierta');
    await pagina.keyboard.press('Escape');
    await comprobarFoco('Abrir navegación');
    if (process.env.NEXORA_CAPTURA_MOVIL) {
        await pagina.evaluate(() => { document.activeElement.blur(); window.scrollTo(0, 0); });
        await pagina.screenshot({ path: process.env.NEXORA_CAPTURA_MOVIL, fullPage: true });
    }

    console.log('Demostración verificada con teclado, temas, filtros, paginación, formularios y axe en escritorio y móvil.');
} finally {
    await browser.close();
}
