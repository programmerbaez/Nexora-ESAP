import assert from 'node:assert/strict';
import axe from 'axe-core';
import { chromium } from 'playwright-core';

const base = process.env.NEXORA_PRUEBAS_URL ?? 'http://127.0.0.1:8000';
const correo = process.env.NEXORA_PRUEBAS_CORREO;
const clave = process.env.NEXORA_PRUEBAS_CLAVE;
if (!correo || !clave) throw new Error('Configura una cuenta administradora verificada en un entorno descartable.');

const navegador = await chromium.launch({ executablePath: process.env.NEXORA_NAVEGADOR });
const pagina = await navegador.newPage({ viewport: { width: 1280, height: 900 } });
pagina.setDefaultTimeout(12000);
const rol = (tipo, name) => pagina.getByRole(tipo, { name, exact: true });
const nombre = 'Prueba documental ' + Date.now();

try {
    await pagina.goto(new URL('/iniciar-sesion', base).href);
    await pagina.getByLabel('Correo electrónico', { exact: true }).fill(correo);
    await pagina.getByLabel('Contraseña', { exact: true }).fill(clave);
    await rol('button', 'Iniciar sesión').click();
    await rol('heading', 'Dashboard').waitFor();
    await rol('combobox', 'Empresa activa').selectOption({ label: 'Alimentos Río Claro · Empresa ficticia' });
    await rol('link', 'Documentos').first().click();
    await rol('heading', 'Documentos').waitFor();
    await rol('button', 'Nueva carpeta').click();
    await pagina.getByRole('dialog').getByLabel('Nombre', { exact: true }).fill(nombre);
    await rol('button', 'Crear carpeta').click();
    await rol('link', nombre).click();
    const contenido = 'Instructivo ficticio de prueba.';
    await pagina.locator('input[type=file][multiple]').first().setInputFiles([
        { name: 'guia.txt', mimeType: 'text/plain', buffer: Buffer.from(contenido) },
        { name: 'registro.txt', mimeType: 'text/plain', buffer: Buffer.from('Registro ficticio de prueba.') },
    ]);
    await pagina.getByText('Importación completada.', { exact: true }).waitFor();
    const transferencia = await pagina.evaluateHandle(() => {
        const datos = new DataTransfer();
        datos.items.add(new File(['Otro contenido ficticio de prueba.'], 'arrastrado.txt', { type: 'text/plain' }));
        return datos;
    });
    await pagina.getByRole('region', { name: 'Carga de documentos' }).dispatchEvent('drop', { dataTransfer: transferencia });
    await pagina.getByText('arrastrado.txt', { exact: true }).waitFor();
    const fila = pagina.getByRole('listitem').filter({ hasText: 'guia.txt' });
    await fila.getByRole('button', { name: 'Vista previa' }).click();
    const marco = pagina.frameLocator('iframe[title="Contenido de guia.txt"]');
    await marco.getByText(contenido).waitFor();
    await pagina.keyboard.press('Escape');
    const enlace = await fila.getByRole('link', { name: 'Descargar' }).getAttribute('href');
    const descarga = await pagina.request.get(new URL(enlace, base).href);
    assert.equal(await descarga.text(), contenido);
    await fila.getByRole('button', { name: 'Gestionar', exact: true }).click();
    await rol('button', 'Copiar').click();
    await rol('button', 'Copiar aquí').click();
    await pagina.getByRole('dialog').waitFor({ state: 'hidden' });
    await fila.getByRole('button', { name: 'Marcar como favorito' }).click();
    await fila.getByRole('button', { name: 'Quitar de favoritos' }).waitFor();
    await fila.getByRole('button', { name: 'Papelera' }).click();
    const confirmacion = pagina.getByRole('alertdialog');
    await confirmacion.getByRole('button', { name: 'Enviar a la papelera' }).click();
    await fila.waitFor({ state: 'detached' });
    await rol('link', 'Papelera').click();
    await rol('button', 'Restaurar').click();
    await fila.waitFor({ state: 'detached' });
    await pagina.getByLabel('Buscar por nombre, descripción o etiqueta').fill('guia.txt');
    await rol('button', 'Buscar').click();
    await fila.waitFor();
    await pagina.addScriptTag({ content: axe.source });
    const resultado = await pagina.evaluate(() => window.axe.run());
    assert.deepEqual(resultado.violations.map(({ id, nodes }) => ({ id, elementos: nodes.map(nodo => nodo.target) })), []);
    await pagina.setViewportSize({ width: 320, height: 850 });
    await pagina.reload();
    await fila.waitFor();
    assert.equal(await pagina.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    const historial = () => rol('button', 'Historial de guia.txt').last().click();
    const panel = pagina.getByRole('dialog');
    await historial();
    await rol('button', 'Subir revisión').click();
    await panel.locator('input[type=file]').setInputFiles({
        name: 'guia.txt', mimeType: 'text/plain', buffer: Buffer.from('Texto de la segunda versión.'),
    });
    await panel.getByLabel('Motivo del cambio').fill('Revisión de prueba');
    await rol('button', 'Guardar nueva versión').click();
    await panel.waitFor({ state: 'hidden' });
    await historial();
    await rol('button', 'Comparar versiones').click();
    await panel.getByText('Texto distinto desde', { exact: false }).waitFor();
    await pagina.keyboard.press('Escape');
    await panel.waitFor({ state: 'hidden' });
    await historial();
    await rol('button', 'Restaurar contenido de la versión 1').click();
    await panel.getByLabel('Motivo del cambio').fill('Recuperar original');
    await rol('button', 'Confirmar restauración').click();
    await panel.waitFor({ state: 'hidden' });
    await historial();
    await rol('heading', 'Versión actual: 3').waitFor();
    assert.equal(await (await pagina.request.get(new URL(enlace, base).href)).text(), contenido);
    console.log('Documentos verificados con carga, arrastre, vista previa, descarga, copia, favoritos, papelera, búsqueda, axe, vista móvil, comparación y recuperación de versiones.');
} finally {
    await navegador.close();
}
