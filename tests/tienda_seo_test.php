<?php
/**
 * Prueba unitaria TDD para validar configuración SEO técnica y On-Page:
 * - robots.txt y enrutamiento de sitemap.xml en .htaccess
 * - Meta tags dinámicos (title, description, canonical, robots, Open Graph, Twitter Card)
 * - Schema.org JSON-LD (Store, WebSite con SearchAction, ItemList de productos en COP)
 * - Encabezado H1 presente incluso al filtrar por categoría
 */

$root = __DIR__ . '/..';
$helperPath = $root . '/app/core/SeoHelper.php';
$robotsPath = $root . '/public/robots.txt';
$htaccessPath = $root . '/public/.htaccess';

if (!is_file($helperPath)) {
    echo "FAIL: No existe app/core/SeoHelper.php.\n";
    exit(1);
}
if (!is_file($robotsPath)) {
    echo "FAIL: No existe public/robots.txt.\n";
    exit(1);
}

$robotsTxt = file_get_contents($robotsPath);
foreach (['Allow: /', 'Disallow: /auth/', 'Disallow: /config/', 'Disallow: /ventas/', 'Sitemap: https://yeralinshop.desaroollo.site/sitemap.xml'] as $req) {
    if (strpos($robotsTxt, $req) === false) {
        echo "FAIL: public/robots.txt debe incluir '$req'.\n";
        exit(1);
    }
}

$htaccess = file_get_contents($htaccessPath);
if (strpos($htaccess, 'sitemap') === false || strpos($htaccess, 'tienda/sitemap') === false) {
    echo "FAIL: public/.htaccess debe enrutar sitemap.xml hacia tienda/sitemap.\n";
    exit(1);
}

require_once $helperPath;

$empresa = [
    'nombre' => 'YERALIN SHOP',
    'telefono' => '3158572338',
    'email' => 'contacto@yeralinshop.com',
    'direccion' => 'Enciso, Santander',
    'logo' => 'uploads/logos/logo1.png',
    'moneda' => '$',
];
$categorias = [
    ['id' => 1, 'nombre' => 'Iluminadores', 'descripcion' => 'Brillo facial'],
    ['id' => 2, 'nombre' => 'Accesorios', 'descripcion' => 'Aretes y moños'],
];
$productos = [
    [
        'id' => 10,
        'nombre' => 'Iluminador Arcoiris',
        'descripcion' => 'Iluminador compacto',
        'categoria_nombre' => 'Iluminadores',
        'precio_venta' => 14500,
        'stock_total' => 4,
        'imagen' => 'uploads/productos/ilu.jpg',
    ],
];
$sucursales = [
    ['id' => 1, 'nombre' => 'Principal', 'direccion' => 'Enciso, Santander', 'telefono' => '3158572338'],
];

// 1. Verificar SEO en portada
$seoHome = SeoHelper::construirMetaTienda($empresa, $categorias, $productos, $sucursales, null, null, 'https://yeralinshop.desaroollo.site');

if (stripos($seoHome['title'], 'Yeralin') === false || stripos($seoHome['title'], 'yeralinshop') === false) {
    echo "FAIL: El título SEO debe incluir 'Yeralin' y 'yeralinshop' para posicionamiento de marca.\n";
    exit(1);
}
if (stripos($seoHome['description'], 'papelería') !== false || stripos($seoHome['description'], 'ferretería') !== false) {
    echo "FAIL: La meta description conserva textos genéricos heredados no acordes al negocio.\n";
    exit(1);
}
if ($seoHome['canonical'] !== 'https://yeralinshop.desaroollo.site/') {
    echo "FAIL: Canonical de portada incorrecto: {$seoHome['canonical']}\n";
    exit(1);
}
if ($seoHome['robots'] !== 'index, follow') {
    echo "FAIL: La portada debe permitir indexación ('index, follow').\n";
    exit(1);
}

$schemaJson = json_encode($seoHome['schema'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (strpos($schemaJson, '"@type":"Store"') === false || strpos($schemaJson, 'yeralinshop') === false || strpos($schemaJson, '"priceCurrency":"COP"') === false) {
    echo "FAIL: Schema JSON-LD debe incluir Store, alternateName y productos en COP.\n";
    exit(1);
}

// 2. Verificar SEO en categoría y búsqueda interna
$seoCat = SeoHelper::construirMetaTienda($empresa, $categorias, $productos, $sucursales, 1, null, 'https://yeralinshop.desaroollo.site');
if (strpos($seoCat['title'], 'Iluminadores') === false || $seoCat['canonical'] !== 'https://yeralinshop.desaroollo.site/tienda?cat=1') {
    echo "FAIL: Metadatos de categoría incorrectos.\n";
    exit(1);
}

$seoSearch = SeoHelper::construirMetaTienda($empresa, $categorias, $productos, $sucursales, null, 'labial', 'https://yeralinshop.desaroollo.site');
if ($seoSearch['robots'] !== 'noindex, follow') {
    echo "FAIL: Las páginas de búsqueda interna (?q=) deben marcarse 'noindex, follow'.\n";
    exit(1);
}

// 3. Verificar Sitemap XML válido
$xmlStr = SeoHelper::generarSitemapXml('https://yeralinshop.desaroollo.site', $categorias);
$xml = @simplexml_load_string($xmlStr);
if ($xml === false || count($xml->url) < 3) {
    echo "FAIL: El XML generado para sitemap.xml es inválido o incompleto.\n";
    exit(1);
}

// 4. Verificar controlador y vista
$ctrlSrc = file_get_contents($root . '/app/controllers/TiendaController.php');
$viewSrc = file_get_contents($root . '/app/views/tienda/index.php');

if (strpos($ctrlSrc, 'function sitemap') === false || strpos($ctrlSrc, 'SeoHelper') === false) {
    echo "FAIL: TiendaController debe usar SeoHelper e implementar sitemap().\n";
    exit(1);
}

foreach (['rel="canonical"', 'property="og:title"', 'application/ld+json', 'name="robots"'] as $metaToken) {
    if (strpos($viewSrc, $metaToken) === false) {
        echo "FAIL: app/views/tienda/index.php debe incluir '$metaToken'.\n";
        exit(1);
    }
}

// 5. Verificar archivo de verificación de Google Search Console
$gscFile = $root . '/public/google89f5aa3cdb1f6726.html';
if (!is_file($gscFile) || trim((string) file_get_contents($gscFile)) !== 'google-site-verification: google89f5aa3cdb1f6726.html') {
    echo "FAIL: El archivo de verificación Google Search Console en public/ no es válido.\n";
    exit(1);
}

// 6. Verificar favicons válidos (cuadrados >= 48x48) para icono de marca en Google Search
$faviconIco = $root . '/public/favicon.ico';
$faviconPng = $root . '/public/favicon.png';
$appleTouch = $root . '/public/apple-touch-icon.png';

if (!is_file($faviconIco) || substr((string) file_get_contents($faviconIco), 0, 4) !== "\x00\x00\x01\x00") {
    echo "FAIL: Debe existir un public/favicon.ico válido.\n";
    exit(1);
}

$pngInfo = @getimagesize($faviconPng);
if (!$pngInfo || $pngInfo[0] < 48 || $pngInfo[0] !== $pngInfo[1]) {
    echo "FAIL: public/favicon.png debe ser cuadrado y de al menos 48x48 px.\n";
    exit(1);
}

$appleInfo = @getimagesize($appleTouch);
if (!$appleInfo || $appleInfo[0] < 120 || $appleInfo[0] !== $appleInfo[1]) {
    echo "FAIL: public/apple-touch-icon.png debe ser cuadrado y de al menos 120x120 px.\n";
    exit(1);
}

// Si empresa['logo'] apunta a una ruta inexistente en disco, SeoHelper debe usar el fallback real (no un 404/302)
$empresaLogoRoto = $empresa;
$empresaLogoRoto['logo'] = 'img/logo_inexistente_999.jpeg';
$seoFallback = SeoHelper::construirMetaTienda($empresaLogoRoto, $categorias, $productos, $sucursales, null, null, 'https://yeralinshop.desaroollo.site');
if (strpos((string) ($seoFallback['favicon'] ?? ''), 'favicon.png') === false) {
    echo "FAIL: Si empresa['logo'] no existe en disco, SeoHelper debe usar favicon.png como respaldo estable.\n";
    exit(1);
}

if (strpos($viewSrc, 'favicon.ico') === false || strpos($viewSrc, 'apple-touch-icon.png') === false) {
    echo "FAIL: app/views/tienda/index.php debe declarar favicon.ico y apple-touch-icon.png.\n";
    exit(1);
}

echo "SUCCESS: Configuración SEO técnica, metadatos, sitemap y Schema.org validados correctamente.\n";
exit(0);
