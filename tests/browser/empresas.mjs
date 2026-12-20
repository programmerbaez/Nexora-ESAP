import assert from 'node:assert/strict';
import axe from 'axe-core';
import { chromium } from 'playwright-core';

const base = process.env.NEXORA_PRUEBAS_URL ?? 'http://127.0.0.1:8000';
const correo = process.env.NEXORA_PRUEBAS_CORREO;
const clave = process.env.NEXORA_PRUEBAS_CLAVE;
if (!correo || !clave) throw new Error('Configura una cuenta administradora verificada de un entorno descartable.');

const navegador = await chromium.launch({ executablePath: process.env.NEXORA_NAVEGADOR });
const pagina = await navegador.newPage({ viewport: { width: 1280, height: 940 } });
pagina.setDefaultTimeout(10000);
const boton = nombre => pagina.getByRole('button', { name: nombre, exact: true });
const campo = etiqueta => pagina.getByLabel(etiqueta, { exact: true });

async function accesibilidad(vista) {
    await pagina.addScriptTag({ content: axe.source });
    const resultado = await pagina.evaluate(() => window.axe.run());
    assert.deepEqual(resultado.violations.map(({ id, nodes }) => ({ id, elementos: nodes.map(nodo => nodo.target) })), [], vista);
}

async function incorporar(nombre, identificacion, conLogo = false) {
    await pagina.goto(new URL('/empresas/incorporar', base).href);
    await campo('Nombre comercial').fill(nombre);
    await campo('Razón social').fill(nombre);
    await campo('NIT o identificación tributaria').fill(identificacion);
    if (conLogo) await campo('Logotipo (opcional)').setInputFiles({
        name: 'demo.png', mimeType: 'image/png',
        buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aAzsAAAAASUVORK5CYII=', 'base64'),
    });
    await boton('Continuar').click();
    await campo('Código de sede').fill('sede');
    await campo('Nombre de sede').fill(`Sede de ${nombre}`);
    await campo('Ciudad').fill('Ciudad de ejemplo');
    await campo('Código de planta').fill('planta');
    await campo('Nombre de planta').fill('Planta de ejemplo');
    await boton('Continuar').click();
    await campo('Código de departamento').fill('cal');
    await campo('Nombre de departamento').fill('Calidad de ejemplo');
    await campo('Planta del departamento').selectOption('planta');
    await boton('Continuar').click();
    await campo('Correo del administrador').fill(correo);
    await boton('Continuar').click();
    await campo('Calidad').check();
    await boton('Continuar').click();
    await boton('Crear empresa').click();
    await pagina.getByRole('heading', { name: nombre, exact: true }).waitFor();
    if (conLogo) {
        const imagen = pagina.getByRole('img', { name: `Logotipo de ${nombre}` });
        await imagen.evaluate(elemento => elemento.decode());
    }
    return pagina.url();
}

try {
    await pagina.goto(new URL('/iniciar-sesion', base).href);
    await campo('Correo electrónico').fill(correo);
    await campo('Contraseña').fill(clave);
    await boton('Iniciar sesión').click();
    await pagina.waitForURL(url => url.pathname === '/dashboard');

    const identificador = Date.now();
    const primera = await incorporar('Empresa Alfa de prueba', `A${identificador}`, true);
    const segunda = await incorporar('Empresa Beta de prueba', `B${identificador}`);
    assert.equal((await pagina.request.get(primera)).status(), 404);
    await pagina.getByRole('link', { name: 'Cambiar empresa' }).click();
    await pagina.getByRole('heading', { name: 'Empresas', exact: true }).waitFor();
    await pagina.getByRole('listitem').filter({ hasText: 'Empresa Alfa de prueba' }).getByRole('button', { name: 'Abrir empresa' }).click();
    await pagina.waitForURL(primera);
    assert.equal((await pagina.request.get(segunda)).status(), 404);
    await accesibilidad('Organización empresarial');
    await boton('Solicitar CSV').click();
    const descargar = pagina.getByRole('link', { name: 'Descargar CSV' });
    for (let intento = 0; intento < 20 && await descargar.count() === 0; intento++) {
        await boton('Actualizar lista').click();
        await new Promise(resolver => setTimeout(resolver, 500));
    }
    const link = await descargar.getAttribute('href');
    const csv = await pagina.request.get(new URL(link, base).href);
    assert.equal(csv.status(), 200);
    assert.match(await csv.text(), /Sede de Empresa Alfa de prueba/);
    assert.doesNotMatch(await csv.text(), /Sede de Empresa Beta de prueba/);
    await pagina.setViewportSize({ width: 320, height: 800 });
    await pagina.reload();
    await pagina.getByRole('heading', { name: 'Empresa Alfa de prueba', exact: true }).waitFor();
    await pagina.evaluate(() => window.scrollTo(0, 0));
    const ancho = await pagina.evaluate(() => document.documentElement.scrollWidth);
    assert.ok(ancho <= 320, `La organización ocupa ${ancho} px en un viewport de 320 px.`);
    await pagina.getByRole('link', { name: 'Mi cuenta', exact: true }).click();
    await boton('Cerrar sesión').click();
    await pagina.waitForURL(url => url.pathname === '/');
    console.log('Asistente de seis pasos, cambio de empresa, cola, CSV aislado y accesibilidad básica verificados.');
} finally {
    await navegador.close();
}
