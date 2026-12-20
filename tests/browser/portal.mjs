import assert from 'node:assert/strict';
import axe from 'axe-core';
import { chromium } from 'playwright-core';

const base = process.env.NEXORA_PRUEBAS_URL ?? 'http://127.0.0.1:8000';
const navegador = await chromium.launch({ executablePath: process.env.NEXORA_NAVEGADOR });
const pagina = await navegador.newPage({ viewport: { width: 1440, height: 960 }, colorScheme: 'light' });
pagina.setDefaultTimeout(10000);
const porRol = (rol, name) => pagina.getByRole(rol, { name, exact: true });
const tituloHome = 'Conecta tu empresa. Transforma tus operaciones.';

async function accesibilidad(vista) {
    await pagina.addScriptTag({ content: axe.source });
    const resultado = await pagina.evaluate(() => window.axe.run());
    assert.deepEqual(resultado.violations.map(({ id, nodes }) => ({ id, elementos: nodes.map(nodo => nodo.target) })), [], vista);
}

async function ancho() {
    assert.equal(await pagina.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
}

try {
    await pagina.goto(base);
    await porRol('heading', tituloHome).waitFor();
    await pagina.locator('figure img').evaluate(imagen => imagen.decode());
    assert.match(await pagina.locator('figure img').evaluate(imagen => imagen.currentSrc), /\/imagenes\/planta-alimentaria-\d+\.webp$/);
    await ancho();
    assert.equal(await pagina.locator('meta[name=description]').count(), 1);
    assert.equal(await pagina.locator('link[rel=canonical]').count(), 1);
    if (process.env.NEXORA_CAPTURA_HOME) await pagina.screenshot({ path: process.env.NEXORA_CAPTURA_HOME });

    await pagina.keyboard.press('Tab');
    assert.equal(await pagina.evaluate(() => document.activeElement.textContent.trim()), 'Saltar al contenido');
    await pagina.keyboard.press('Enter');
    assert.equal(await pagina.evaluate(() => document.activeElement.id), 'contenido-publico');
    await accesibilidad('Inicio claro');

    await porRol('link', 'Explorar soluciones').click();
    assert.equal(new URL(pagina.url()).hash, '#soluciones');
    await porRol('link', 'Conocer plataforma').click();
    assert.equal(new URL(pagina.url()).hash, '#plataforma');
    await pagina.getByText('Demostración · Datos ficticios', { exact: true }).waitFor();
    const pregunta = pagina.locator('summary').first();
    await pregunta.focus();
    await pagina.keyboard.press('Enter');
    assert.equal(await pregunta.evaluate(elemento => elemento.parentElement.open), true);

    const enlaces = [
        ['Soluciones', '/soluciones'],
        ['Módulos', '/modulos'],
        ['Industrias', '/industrias'],
        ['Acerca de', '/acerca-de'],
        ['Documentación', '/documentacion'],
    ];
    for (const [etiqueta, ruta] of enlaces) {
        await porRol('navigation', 'Navegación principal').getByRole('link', { name: etiqueta, exact: true }).click();
        await pagina.waitForURL(url => url.pathname === ruta);
        await porRol('heading', etiqueta).waitFor();
        await pagina.waitForFunction(destino => document.querySelector('link[rel=canonical]')?.href.endsWith(destino), ruta);
    }
    for (const [etiqueta, ruta] of [['Política de privacidad', '/privacidad'], ['Términos de uso', '/terminos-de-uso']]) {
        await porRol('link', etiqueta).click();
        await pagina.waitForURL(url => url.pathname === ruta);
        await porRol('heading', etiqueta).waitFor();
    }
    await porRol('link', 'Iniciar sesión').click();
    await porRol('heading', 'Iniciar sesión').waitFor();
    await porRol('textbox', 'Correo electrónico').waitFor();
    await porRol('link', '¿Olvidaste tu contraseña?').waitFor();
    await pagina.goto(new URL('/dashboard', base).href);
    await pagina.waitForURL(url => url.pathname === '/iniciar-sesion');
    await pagina.locator('meta[name=robots]').waitFor({ state: 'attached' });
    const seo = await pagina.locator('meta[name=robots]').getAttribute('content');
    assert.match(seo, /noindex/);

    await pagina.goto(base);
    await porRol('heading', tituloHome).waitFor();
    await porRol('combobox', 'Tema de la interfaz').selectOption('oscuro');
    await pagina.waitForFunction(() => document.documentElement.dataset.tema === 'oscuro');
    await accesibilidad('Inicio oscuro');
    await porRol('combobox', 'Tema de la interfaz').selectOption('claro');
    for (const width of [1280, 1024, 768, 390, 320]) {
        await pagina.setViewportSize({ width, height: 900 });
        await ancho();
    }
    if (process.env.NEXORA_CAPTURA_HOME_MOVIL) await pagina.screenshot({ path: process.env.NEXORA_CAPTURA_HOME_MOVIL });
    await accesibilidad('Inicio móvil');
    await porRol('button', 'Abrir menú').focus();
    await pagina.keyboard.press('Enter');
    const menu = porRol('dialog', 'Navegación');
    await menu.waitFor();
    await accesibilidad('Menú móvil');
    await pagina.keyboard.press('Escape');
    assert.equal(await pagina.evaluate(() => document.activeElement.getAttribute('aria-label')), 'Abrir menú');
    await porRol('button', 'Abrir menú').click();
    await menu.getByRole('link', { name: 'Módulos', exact: true }).click();
    await pagina.waitForURL(url => url.pathname === '/modulos');
    await porRol('heading', 'Módulos').waitFor();
    assert.equal(await menu.count(), 0);
    console.log('Portal verificado con rutas públicas, acceso, enlaces internos, tema, teclado y axe en escritorio y móvil.');
} finally {
    await navegador.close();
}
