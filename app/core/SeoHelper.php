<?php
/**
 * Utilidad centralizada para construir metadatos SEO (Open Graph, canonical, robots),
 * datos estructurados JSON-LD (Schema.org) y sitemap XML de la tienda pública.
 */
class SeoHelper
{
    /**
     * Construye el conjunto completo de metadatos SEO y esquema JSON-LD para la tienda.
     *
     * @param array       $empresa    Datos de la empresa configurados en BD.
     * @param array       $categorias Categorías activas de la tienda.
     * @param array       $productos  Productos mostrados en la vista actual.
     * @param array       $sucursales Sucursales registradas para enriquecer LocalBusiness/Store.
     * @param int|null    $catId      ID de categoría filtrada o null en portada.
     * @param string|null $busqueda   Término buscado por el usuario o null.
     * @param string      $baseUrl    URL base pública (sin barra final).
     * @return array<string, mixed> Arreglo asociativo con title, description, canonical, robots, og, twitter, categoria_actual y schema.
     */
    public static function construirMetaTienda(
        array $empresa,
        array $categorias,
        array $productos,
        array $sucursales,
        ?int $catId,
        ?string $busqueda,
        string $baseUrl
    ): array {
        $base = rtrim($baseUrl, '/');
        $nombreBruto = trim((string) ($empresa['nombre'] ?? 'Yeralin Shop'));
        $nombreEmpresa = $nombreBruto !== '' ? $nombreBruto : 'Yeralin Shop';
        $nombreTitle = (mb_strtoupper($nombreEmpresa, 'UTF-8') === $nombreEmpresa)
            ? mb_convert_case(mb_strtolower($nombreEmpresa, 'UTF-8'), MB_CASE_TITLE, 'UTF-8')
            : $nombreEmpresa;

        $aliasCompacto = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $nombreEmpresa));
        if ($aliasCompacto === '') {
            $aliasCompacto = 'yeralinshop';
        }

        $categoriaActual = null;
        if ($catId !== null && $catId > 0) {
            foreach ($categorias as $cat) {
                if ((int) ($cat['id'] ?? 0) === $catId) {
                    $categoriaActual = $cat;
                    break;
                }
            }
        }

        $busquedaLimpia = trim((string) ($busqueda ?? ''));
        $robots = 'index, follow';

        if ($busquedaLimpia !== '') {
            $title = "Buscar: {$busquedaLimpia} | {$nombreTitle} ({$aliasCompacto})";
            $description = "Resultados de búsqueda para {$busquedaLimpia} en {$nombreTitle} ({$aliasCompacto}). Maquillaje, skincare y accesorios.";
            $canonical = $base . '/';
            $robots = 'noindex, follow';
        } elseif ($categoriaActual !== null) {
            $catNombre = trim((string) ($categoriaActual['nombre'] ?? 'Categoría'));
            $title = "{$catNombre} | {$nombreTitle} ({$aliasCompacto})";
            $description = "Explora {$catNombre} en {$nombreTitle} ({$aliasCompacto}). Productos originales, precios en COP y pedidos directos por WhatsApp.";
            $canonical = $base . '/tienda?cat=' . (int) $categoriaActual['id'];
        } else {
            $title = "{$nombreTitle} ({$aliasCompacto}) | Maquillaje, Skincare y Accesorios";
            $description = "Compra en {$nombreTitle} ({$aliasCompacto}): maquillaje, skincare, cuidado facial y accesorios de moda. Envíos rápidos y atención por WhatsApp.";
            $canonical = $base . '/';
        }

        $publicDir = dirname(__DIR__, 2) . '/public';
        $ogImage = $base . '/img/hero-beauty-bg.jpg';
        if (!is_file($publicDir . '/img/hero-beauty-bg.jpg')) {
            $ogImage = $base . '/' . self::resolverLogoPublico($empresa, $publicDir);
        }
        $logoUrl = $base . '/' . self::resolverLogoPublico($empresa, $publicDir);
        $faviconRel = is_file($publicDir . '/favicon.png') ? 'favicon.png' : self::resolverLogoPublico($empresa, $publicDir);
        $faviconUrl = $base . '/' . $faviconRel;

        $schema = self::construirJsonLd(
            $base,
            $canonical,
            $nombreTitle,
            $nombreEmpresa,
            $aliasCompacto,
            $description,
            $ogImage,
            $logoUrl,
            $empresa,
            $sucursales,
            $productos
        );

        return [
            'title' => $title,
            'description' => $description,
            'keywords' => "{$aliasCompacto}, {$nombreTitle}, maquillaje, skincare, cuidado facial, accesorios, tienda online colombia",
            'canonical' => $canonical,
            'robots' => $robots,
            'site_name' => $nombreTitle,
            'alias' => $aliasCompacto,
            'favicon' => $faviconUrl,
            'favicon_ico' => $base . '/favicon.ico',
            'apple_touch_icon' => $base . '/apple-touch-icon.png',
            'categoria_actual' => $categoriaActual,
            'og' => [
                'type' => 'website',
                'title' => $title,
                'description' => $description,
                'url' => $canonical,
                'site_name' => $nombreTitle,
                'locale' => 'es_CO',
                'image' => $ogImage,
            ],
            'twitter' => [
                'card' => 'summary_large_image',
                'title' => $title,
                'description' => $description,
                'image' => $ogImage,
            ],
            'schema' => $schema,
        ];
    }

    /**
     * Genera el contenido XML completo del sitemap para buscadores.
     *
     * @param string $baseUrl    URL base pública sin barra final.
     * @param array  $categorias Lista de categorías activas con clave 'id'.
     * @return string Documento XML compatible con el protocolo Sitemaps 0.9.
     */
    public static function generarSitemapXml(string $baseUrl, array $categorias): string
    {
        $base = rtrim($baseUrl, '/');
        $fechaHoy = date('Y-m-d');

        $urls = [
            [
                'loc' => $base . '/',
                'lastmod' => $fechaHoy,
                'changefreq' => 'daily',
                'priority' => '1.0',
            ],
        ];

        foreach ($categorias as $cat) {
            $catId = (int) ($cat['id'] ?? 0);
            if ($catId <= 0) {
                continue;
            }
            $urls[] = [
                'loc' => $base . '/tienda?cat=' . $catId,
                'lastmod' => $fechaHoy,
                'changefreq' => 'weekly',
                'priority' => '0.8',
            ];
        }

        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $u) {
            $loc = htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lines[] = '  <url>';
            $lines[] = "    <loc>{$loc}</loc>";
            $lines[] = "    <lastmod>{$u['lastmod']}</lastmod>";
            $lines[] = "    <changefreq>{$u['changefreq']}</changefreq>";
            $lines[] = "    <priority>{$u['priority']}</priority>";
            $lines[] = '  </url>';
        }

        $lines[] = '</urlset>';
        return implode("\n", $lines) . "\n";
    }

    /**
     * Construye el grafo JSON-LD (Store, WebSite e ItemList de productos activos).
     *
     * @param string $base          URL raíz del sitio.
     * @param string $canonical     URL canónica actual.
     * @param string $nombreTitle   Nombre comercial capitalizado.
     * @param string $nombreEmpresa Nombre original de empresa.
     * @param string $aliasCompacto Alias sin espacios (ej. 'yeralinshop').
     * @param string $description   Descripción SEO de la página.
     * @param string $ogImage       Imagen principal compartida.
     * @param string $logoUrl       Logo del negocio.
     * @param array  $empresa       Datos de empresa.
     * @param array  $sucursales    Lista de sucursales.
     * @param array  $productos     Lista de productos visibles.
     * @return array<string, mixed> Estructura JSON-LD lista para codificar.
     */
    private static function construirJsonLd(
        string $base,
        string $canonical,
        string $nombreTitle,
        string $nombreEmpresa,
        string $aliasCompacto,
        string $description,
        string $ogImage,
        string $logoUrl,
        array $empresa,
        array $sucursales,
        array $productos
    ): array {
        $store = [
            '@type' => 'Store',
            '@id' => $base . '/#store',
            'name' => $nombreTitle,
            'alternateName' => array_values(array_unique([$aliasCompacto, $nombreEmpresa, "{$nombreTitle} Beauty & Accessories"])),
            'description' => $description,
            'url' => $base . '/',
            'image' => $ogImage,
            'logo' => $logoUrl,
            'priceRange' => '$$',
        ];

        if (!empty($empresa['telefono'])) {
            $store['telephone'] = (string) $empresa['telefono'];
        }
        if (!empty($empresa['email'])) {
            $store['email'] = (string) $empresa['email'];
        }

        $direccion = trim((string) ($empresa['direccion'] ?? ($sucursales[0]['direccion'] ?? '')));
        if ($direccion !== '') {
            $store['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => $direccion,
                'addressCountry' => 'CO',
            ];
        }

        $website = [
            '@type' => 'WebSite',
            '@id' => $base . '/#website',
            'name' => $nombreTitle,
            'alternateName' => $aliasCompacto,
            'url' => $base . '/',
            'inLanguage' => 'es-CO',
            'publisher' => ['@id' => $base . '/#store'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => $base . '/tienda?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ];

        $graph = [$store, $website];

        $items = [];
        $limite = 0;
        foreach ($productos as $p) {
            if ($limite >= 24) {
                break;
            }
            $nombreProd = trim((string) ($p['nombre'] ?? ''));
            if ($nombreProd === '') {
                continue;
            }
            $limite++;
            $stock = (int) ($p['stock_total'] ?? 0);
            $imgProd = !empty($p['imagen'])
                ? $base . '/' . ltrim((string) $p['imagen'], '/')
                : $ogImage;

            $items[] = [
                '@type' => 'ListItem',
                'position' => $limite,
                'item' => [
                    '@type' => 'Product',
                    'name' => $nombreProd,
                    'description' => trim((string) ($p['descripcion'] ?? $nombreProd)) ?: $nombreProd,
                    'category' => (string) ($p['categoria_nombre'] ?? 'Beauty & Accesorios'),
                    'image' => $imgProd,
                    'offers' => [
                        '@type' => 'Offer',
                        'url' => $canonical,
                        'priceCurrency' => 'COP',
                        'price' => number_format((float) ($p['precio_venta'] ?? 0), 0, '.', ''),
                        'availability' => $stock > 0
                            ? 'https://schema.org/InStock'
                            : 'https://schema.org/OutOfStock',
                    ],
                ],
            ];
        }

        if (!empty($items)) {
            $graph[] = [
                '@type' => 'ItemList',
                'name' => "Catálogo de productos en {$nombreTitle}",
                'numberOfItems' => count($items),
                'itemListElement' => $items,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ];
    }

    /**
     * Resuelve una ruta relativa existente dentro de public/ para el logo de la tienda,
     * aplicando respaldo automático si la ruta guardada en BD ya no existe en disco.
     *
     * @param array       $empresa   Datos de la empresa con clave opcional 'logo'.
     * @param string|null $publicDir Ruta física al directorio public/.
     * @return string Ruta relativa válida respecto a public/.
     */
    public static function resolverLogoPublico(array $empresa, ?string $publicDir = null): string
    {
        $dir = rtrim(str_replace('\\', '/', $publicDir ?? (dirname(__DIR__, 2) . '/public')), '/');
        $logoRel = !empty($empresa['logo']) ? ltrim(str_replace('\\', '/', (string) $empresa['logo']), '/') : '';

        if ($logoRel !== '') {
            if (is_file($dir . '/' . $logoRel)) {
                return $logoRel;
            }
            $baseName = basename($logoRel);
            if ($baseName !== '' && is_file($dir . '/uploads/logos/' . $baseName)) {
                return 'uploads/logos/' . $baseName;
            }
            if ($baseName !== '' && is_file($dir . '/img/' . $baseName)) {
                return 'img/' . $baseName;
            }
        }

        if (is_file($dir . '/img/logo_1790041711.jpeg')) {
            return 'img/logo_1790041711.jpeg';
        }
        return 'favicon.png';
    }
}
