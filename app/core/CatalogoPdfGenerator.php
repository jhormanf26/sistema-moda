<?php
// app/core/CatalogoPdfGenerator.php

require_once __DIR__ . '/../../vendor/autoload.php';

/**
 * Documento FPDF personalizado con encabezado corporativo y pie de página paginado
 * para el catálogo de productos en formato WhatsApp.
 */
class CatalogoPdfDocument extends FPDF
{
    /** @var array Datos de la empresa */
    private array $empresa;

    /** @var int Cantidad total de productos activos incluidos */
    private int $totalProductos;

    /** @var string|null Ruta local temporal/normalizada del logo para FPDF */
    private ?string $logoPath;

    /**
     * Inicializa el documento PDF del catálogo.
     *
     * @param array       $empresa        Datos de la empresa (nombre, telefono, direccion, moneda).
     * @param int         $totalProductos Cantidad total de productos activos.
     * @param string|null $logoPath       Ruta física a un logo compatible con FPDF (JPG/PNG/GIF).
     */
    public function __construct(array $empresa, int $totalProductos, ?string $logoPath = null)
    {
        parent::__construct('P', 'mm', 'A4');
        $this->empresa = $empresa;
        $this->totalProductos = $totalProductos;
        $this->logoPath = $logoPath;
        $this->AliasNbPages();
    }

    /**
     * Convierte texto UTF-8 a Windows-1252 para compatibilidad con fuentes estándar de FPDF.
     *
     * @param string|null $text Texto de entrada en UTF-8.
     * @return string Texto codificado para FPDF.
     */
    public static function encodeText(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }
        $clean = preg_replace('/\s+/u', ' ', trim($text));
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', (string) $clean);
        if ($converted === false) {
            return utf8_decode((string) $clean);
        }
        return $converted;
    }

    /**
     * Renderiza el encabezado superior en cada página del catálogo.
     *
     * @return void
     */
    public function Header(): void
    {
        $nombre = strtoupper($this->empresa['nombre'] ?? 'CATÁLOGO DE PRODUCTOS');
        $telefono = $this->empresa['telefono'] ?? '';
        $direccion = $this->empresa['direccion'] ?? '';

        if ($this->PageNo() === 1) {
            $this->SetFillColor(15, 23, 42);
            $this->Rect(0, 0, 210, 27, 'F');

            $this->SetFillColor(194, 103, 222);
            $this->Rect(0, 27, 210, 1.8, 'F');

            $textX = 12;
            if ($this->logoPath !== null && is_file($this->logoPath)) {
                try {
                    $this->SetFillColor(255, 255, 255);
                    $this->Rect(12, 4.5, 18, 18, 'F');
                    $this->Image($this->logoPath, 13, 5.5, 16, 16);
                    $textX = 34;
                } catch (Throwable $e) {
                    $textX = 12;
                }
            }

            $this->SetXY($textX, 5.5);
            $this->SetFont('Helvetica', 'B', 15);
            $this->SetTextColor(255, 255, 255);
            $this->Cell(105, 7, self::encodeText($nombre), 0, 1, 'L');

            $this->SetX($textX);
            $this->SetFont('Helvetica', 'B', 9);
            $this->SetTextColor(216, 146, 238);
            $this->Cell(105, 5, self::encodeText('CATÁLOGO DE PRODUCTOS ACTIVOS'), 0, 1, 'L');

            $this->SetX($textX);
            $this->SetFont('Helvetica', '', 7.5);
            $this->SetTextColor(203, 213, 225);
            $this->Cell(105, 4, self::encodeText($this->totalProductos . ' producto(s) disponible(s) • Actualizado ' . date('d/m/Y')), 0, 0, 'L');

            $this->SetXY(125, 6.5);
            $this->SetFont('Helvetica', 'B', 8.5);
            $this->SetTextColor(255, 255, 255);
            if ($telefono !== '') {
                $this->Cell(73, 5, self::encodeText('WhatsApp: ' . $telefono), 0, 1, 'R');
            }
            if ($direccion !== '') {
                $this->SetX(125);
                $this->SetFont('Helvetica', '', 7.5);
                $this->SetTextColor(203, 213, 225);
                $this->Cell(73, 4.5, self::encodeText(mb_strimwidth($direccion, 0, 42, '...')), 0, 1, 'R');
            }
            $this->SetY(34);
        } else {
            $this->SetFillColor(15, 23, 42);
            $this->Rect(0, 0, 210, 14, 'F');
            $this->SetFillColor(194, 103, 222);
            $this->Rect(0, 14, 210, 1.2, 'F');

            $this->SetXY(12, 3.5);
            $this->SetFont('Helvetica', 'B', 10);
            $this->SetTextColor(255, 255, 255);
            $this->Cell(110, 7, self::encodeText($nombre . ' — Catálogo'), 0, 0, 'L');

            $this->SetFont('Helvetica', '', 8);
            $this->SetTextColor(216, 146, 238);
            $rightText = $telefono !== '' ? 'Pedidos WhatsApp: ' . $telefono : date('d/m/Y');
            $this->Cell(76, 7, self::encodeText($rightText), 0, 1, 'R');
            $this->SetY(20);
        }
    }

    /**
     * Renderiza el pie de página con contacto y numeración.
     *
     * @return void
     */
    public function Footer(): void
    {
        $this->SetY(-14);
        $this->SetDrawColor(226, 232, 240);
        $this->Line(12, $this->GetY(), 198, $this->GetY());

        $this->SetY(-12);
        $this->SetFont('Helvetica', '', 7.5);
        $this->SetTextColor(100, 116, 139);

        $telefono = $this->empresa['telefono'] ?? '';
        $left = $telefono !== ''
            ? 'Pedidos por WhatsApp: ' . $telefono . '  •  Precios en COP'
            : 'Catálogo generado el ' . date('d/m/Y');

        $this->SetX(12);
        $this->Cell(130, 6, self::encodeText($left), 0, 0, 'L');
        $this->Cell(56, 6, self::encodeText('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }
}

/**
 * Generador de Catálogo en PDF listo para descargar y compartir por WhatsApp.
 */
class CatalogoPdfGenerator
{
    /** @var string[] Rutas de archivos temporales creados durante la generación */
    private array $tempFiles = [];

    /**
     * Genera el catálogo PDF con los productos activos proporcionados.
     *
     * @param array       $productos  Lista de productos activos con imagen, descripción y precio_venta.
     * @param array       $empresa    Información corporativa de la tienda.
     * @param string      $publicDir  Ruta absoluta al directorio public/ para resolver imágenes.
     * @param string      $outputMode Modo FPDF ('D' descarga, 'I' inline, 'S' cadena binaria, 'F' archivo).
     * @param string|null $fileName   Nombre del archivo de salida (o ruta física si $outputMode === 'F').
     * @return string Contenido binario cuando $outputMode === 'S', o cadena vacía en otros modos.
     */
    public function generar(
        array $productos,
        array $empresa,
        string $publicDir,
        string $outputMode = 'D',
        ?string $fileName = null
    ): string {
        $this->tempFiles = [];
        $nombreArchivo = $fileName ?? ('Catalogo_Productos_' . date('Y-m-d') . '.pdf');

        try {
            $logoPath = !empty($empresa['logo'])
                ? $this->prepararImagenPdf($publicDir . '/' . ltrim($empresa['logo'], '/'))
                : null;

            $pdf = new CatalogoPdfDocument($empresa, count($productos), $logoPath);
            $pdf->SetMargins(12, 10, 12);
            $pdf->SetAutoPageBreak(false);
            $pdf->AddPage();

            if (empty($productos)) {
                $this->renderizarEstadoVacio($pdf);
            } else {
                $this->renderizarGridProductos($pdf, $productos, $empresa, $publicDir);
            }

            $result = $pdf->Output($outputMode, $nombreArchivo);
            return is_string($result) ? $result : '';
        } finally {
            $this->limpiarTemporales();
        }
    }

    /**
     * Renderiza el mensaje cuando no existen productos activos.
     *
     * @param CatalogoPdfDocument $pdf Instancia del documento PDF.
     * @return void
     */
    private function renderizarEstadoVacio(CatalogoPdfDocument $pdf): void
    {
        $pdf->SetXY(20, 80);
        $pdf->SetFillColor(248, 250, 252);
        $pdf->SetDrawColor(226, 232, 240);
        $pdf->Rect(20, 80, 170, 36, 'DF');

        $pdf->SetXY(20, 90);
        $pdf->SetFont('Helvetica', 'B', 12);
        $pdf->SetTextColor(51, 65, 85);
        $pdf->Cell(170, 8, CatalogoPdfDocument::encodeText('No hay productos activos para mostrar en este momento.'), 0, 1, 'C');

        $pdf->SetX(20);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(170, 6, CatalogoPdfDocument::encodeText('Activa productos en tu inventario para incluirlos en el catálogo PDF.'), 0, 1, 'C');
    }

    /**
     * Dibuja las tarjetas de productos en una cuadrícula de 2 columnas x 3 filas por página.
     *
     * @param CatalogoPdfDocument $pdf       Instancia del documento PDF.
     * @param array               $productos Lista de productos activos.
     * @param array               $empresa   Datos de la empresa (moneda).
     * @param string              $publicDir Ruta absoluta al directorio public/.
     * @return void
     */
    private function renderizarGridProductos(
        CatalogoPdfDocument $pdf,
        array $productos,
        array $empresa,
        string $publicDir
    ): void {
        $moneda = $empresa['moneda'] ?? '$';
        $cardWidth = 90;
        $cardHeight = 72;
        $gapX = 6;
        $gapY = 6;
        $startX = 12;
        $perPage = 6;

        foreach (array_values($productos) as $index => $producto) {
            $slot = $index % $perPage;
            if ($index > 0 && $slot === 0) {
                $pdf->AddPage();
            }

            $col = $slot % 2;
            $row = intdiv($slot, 2);
            $startY = ($pdf->PageNo() === 1) ? 34 : 21;

            $x = $startX + ($col * ($cardWidth + $gapX));
            $y = $startY + ($row * ($cardHeight + $gapY));

            $this->renderizarTarjetaProducto($pdf, $producto, $moneda, $publicDir, $x, $y, $cardWidth, $cardHeight);
        }
    }

    /**
     * Dibuja una tarjeta individual de producto con imagen, categoría, descripción y precio COP.
     *
     * @param CatalogoPdfDocument $pdf       Instancia del documento PDF.
     * @param array               $producto  Datos del producto.
     * @param string              $moneda    Símbolo de moneda.
     * @param string              $publicDir Directorio public/ base.
     * @param float               $x         Coordenada X de la tarjeta.
     * @param float               $y         Coordenada Y de la tarjeta.
     * @param float               $w         Ancho de la tarjeta.
     * @param float               $h         Alto de la tarjeta.
     * @return void
     */
    private function renderizarTarjetaProducto(
        CatalogoPdfDocument $pdf,
        array $producto,
        string $moneda,
        string $publicDir,
        float $x,
        float $y,
        float $w,
        float $h
    ): void {
        // Marco principal de la tarjeta
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(226, 232, 240);
        $pdf->Rect($x, $y, $w, $h, 'DF');

        // Encabezado de categoría y stock
        $categoria = strtoupper($producto['categoria_nombre'] ?? 'GENERAL');
        $pdf->SetXY($x + 3, $y + 2.5);
        $pdf->SetFont('Helvetica', 'B', 7);
        $pdf->SetTextColor(194, 103, 222);
        $pdf->Cell(55, 5, CatalogoPdfDocument::encodeText(mb_strimwidth($categoria, 0, 28, '...')), 0, 0, 'L');

        $stock = intval($producto['stock_total'] ?? 0);
        if ($stock > 0) {
            $pdf->SetTextColor(16, 185, 129);
            $stockLabel = 'Disponible (' . $stock . ' u.)';
        } else {
            $pdf->SetTextColor(225, 29, 72);
            $stockLabel = 'Agotado';
        }
        $pdf->SetXY($x + 56, $y + 2.5);
        $pdf->SetFont('Helvetica', 'B', 6.8);
        $pdf->Cell(31, 5, CatalogoPdfDocument::encodeText($stockLabel), 0, 0, 'R');

        $pdf->SetDrawColor(241, 245, 249);
        $pdf->Line($x + 3, $y + 8.5, $x + $w - 3, $y + 8.5);

        // Recuadro de imagen
        $imgBoxX = $x + 3;
        $imgBoxY = $y + 11;
        $imgBoxW = 34;
        $imgBoxH = 56;
        $pdf->SetFillColor(248, 249, 255);
        $pdf->SetDrawColor(235, 238, 245);
        $pdf->Rect($imgBoxX, $imgBoxY, $imgBoxW, $imgBoxH, 'DF');

        $candidatos = [];
        if (!empty($producto['imagen'])) {
            $candidatos[] = (string) $producto['imagen'];
        }
        if (!empty($producto['imagenes']) && is_array($producto['imagenes'])) {
            foreach ($producto['imagenes'] as $img) {
                if (!empty($img['ruta_imagen'])) {
                    $candidatos[] = (string) $img['ruta_imagen'];
                }
            }
        }

        $preparedImg = null;
        foreach (array_unique($candidatos) as $candRel) {
            $cleanRel = ltrim(trim($candRel), '/');
            if (strpos($cleanRel, 'public/') === 0) {
                $cleanRel = substr($cleanRel, 7);
            }
            if ($cleanRel === '') {
                continue;
            }
            $preparedImg = $this->prepararImagenPdf($publicDir . '/' . $cleanRel);
            if ($preparedImg !== null) {
                break;
            }
        }

        $dibujada = false;
        if ($preparedImg !== null) {
            $dibujada = $this->dibujarImagenProporcional($pdf, $preparedImg, $imgBoxX + 1.5, $imgBoxY + 1.5, $imgBoxW - 3, $imgBoxH - 3);
        }

        if (!$dibujada) {
            $pdf->SetXY($imgBoxX, $imgBoxY + ($imgBoxH / 2) - 3);
            $pdf->SetFont('Helvetica', '', 7.5);
            $pdf->SetTextColor(148, 163, 184);
            $pdf->Cell($imgBoxW, 6, CatalogoPdfDocument::encodeText('Sin imagen'), 0, 0, 'C');
        }

        // Columna derecha: Nombre, Descripción y Precio
        $textX = $x + 40;
        $textW = $w - 43;

        $nombre = mb_strimwidth((string) ($producto['nombre'] ?? 'Producto'), 0, 48, '...');
        $pdf->SetXY($textX, $y + 11.5);
        $pdf->SetFont('Helvetica', 'B', 9.5);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->MultiCell($textW, 4.4, CatalogoPdfDocument::encodeText($nombre), 0, 'L');

        $descRaw = trim((string) ($producto['descripcion'] ?? ''));
        $descripcion = $descRaw !== ''
            ? mb_strimwidth($descRaw, 0, 145, '...')
            : 'Producto seleccionado de nuestro catálogo.';
        $descY = max($pdf->GetY() + 1.5, $y + 22.5);
        if ($descY < $y + 49) {
            $pdf->SetXY($textX, $descY);
            $pdf->SetFont('Helvetica', '', 7.8);
            $pdf->SetTextColor(71, 85, 105);
            $pdf->MultiCell($textW, 3.8, CatalogoPdfDocument::encodeText($descripcion), 0, 'L');
        }

        // Bloque inferior de precio
        $pdf->SetXY($textX, $y + 52.5);
        $pdf->SetFont('Helvetica', 'B', 6.5);
        $pdf->SetTextColor(148, 163, 184);
        $pdf->Cell($textW, 3.5, CatalogoPdfDocument::encodeText('PRECIO'), 0, 1, 'L');

        $precioFormateado = $moneda . ' ' . $this->formatearCOP($producto['precio_venta'] ?? 0);
        $pdf->SetXY($textX, $y + 56.5);
        $pdf->SetFont('Helvetica', 'B', 13);
        $pdf->SetTextColor(194, 103, 222);
        $pdf->Cell($textW, 6.5, CatalogoPdfDocument::encodeText($precioFormateado), 0, 0, 'L');
    }

    /**
     * Dibuja una imagen centrada y proporcional dentro de un contenedor sin distorsionarla.
     *
     * @param CatalogoPdfDocument $pdf  Instancia PDF.
     * @param string              $path Ruta del archivo de imagen compatible con FPDF.
     * @param float               $boxX Coordenada X del contenedor.
     * @param float               $boxY Coordenada Y del contenedor.
     * @param float               $boxW Ancho máximo disponible.
     * @param float               $boxH Alto máximo disponible.
     * @return void
     */
    private function dibujarImagenProporcional(
        CatalogoPdfDocument $pdf,
        string $path,
        float $boxX,
        float $boxY,
        float $boxW,
        float $boxH
    ): bool {
        $info = @getimagesize($path);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return false;
        }

        $ratio = min($boxW / $info[0], $boxH / $info[1]);
        $drawW = $info[0] * $ratio;
        $drawH = $info[1] * $ratio;
        $drawX = $boxX + (($boxW - $drawW) / 2);
        $drawY = $boxY + (($boxH - $drawH) / 2);

        try {
            $pdf->Image($path, $drawX, $drawY, $drawW, $drawH);
            return true;
        } catch (Throwable $e) {
            // Si una imagen tiene un formato interno incompatible con FPDF, evita abortar el catálogo
            return false;
        }
    }

    /**
     * Verifica y normaliza una imagen para que FPDF pueda incrustarla sin errores (incluyendo WebP).
     *
     * @param string $path Ruta física de la imagen en disco.
     * @return string|null Ruta válida lista para FPDF o null si no es legible.
     */
    private function prepararImagenPdf(string $path): ?string
    {
        if (!is_file($path)) {
            $normalized = str_replace('\\', '/', $path);
            $base = basename($normalized);
            if (strpos($normalized, '/img/productos/') !== false) {
                $alt = dirname($normalized, 3) . '/uploads/productos/' . $base;
                if (is_file($alt)) {
                    $path = $alt;
                }
            } elseif (strpos($normalized, '/uploads/productos/') !== false) {
                $alt = dirname($normalized, 3) . '/img/productos/' . $base;
                if (is_file($alt)) {
                    $path = $alt;
                }
            } elseif (strpos($normalized, '/img/') !== false) {
                $alt = dirname($normalized, 2) . '/uploads/logos/' . $base;
                if (is_file($alt)) {
                    $path = $alt;
                }
            }
            if (!is_file($path)) {
                return null;
            }
        }

        $info = @getimagesize($path);
        if (!$info || empty($info[2])) {
            return null;
        }

        $type = $info[2];
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        // JPG estándar con extensión correcta
        if ($type === IMAGETYPE_JPEG && in_array($ext, ['jpg', 'jpeg'], true)) {
            return $path;
        }

        // PNG estándar sin alfa/entrelazado/16-bits con extensión correcta
        if ($type === IMAGETYPE_PNG && $ext === 'png' && !$this->esPngEntrelazado($path) && !$this->esPngComplejo($path)) {
            return $path;
        }

        // Convertir WebP, PNG con alfa/entrelazado o extensiones inconsistentes a JPEG temporal mediante GD
        if (!function_exists('imagecreatetruecolor')) {
            return ($type === IMAGETYPE_PNG && $ext === 'png' && !$this->esPngEntrelazado($path)) ? $path : null;
        }

        $srcImg = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG  => @imagecreatefrompng($path),
            IMAGETYPE_GIF  => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default        => false,
        };

        if (!$srcImg) {
            return null;
        }

        $w = imagesx($srcImg);
        $h = imagesy($srcImg);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $srcImg, 0, 0, 0, 0, $w, $h);

        $tmpFile = sys_get_temp_dir() . '/fpdf_img_' . uniqid('', true) . '.jpg';
        $saved = @imagejpeg($canvas, $tmpFile, 88);

        imagedestroy($canvas);
        imagedestroy($srcImg);

        if ($saved && is_file($tmpFile)) {
            $this->tempFiles[] = $tmpFile;
            return $tmpFile;
        }

        return null;
    }

    /**
     * Detecta si un archivo PNG usa entrelazado Adam7 (no soportado por FPDF).
     *
     * @param string $path Ruta del archivo PNG.
     * @return bool True si el PNG es entrelazado.
     */
    private function esPngEntrelazado(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if (!$handle) {
            return false;
        }
        $header = fread($handle, 29);
        fclose($handle);

        return strlen($header) >= 29 && ord($header[28]) === 1;
    }

    /**
     * Detecta si un PNG tiene profundidad mayor a 8 bits o canal alfa (colorType 4 o 6).
     *
     * @param string $path Ruta del archivo PNG.
     * @return bool True si requiere normalización a JPEG plano.
     */
    private function esPngComplejo(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if (!$handle) {
            return false;
        }
        $header = fread($handle, 29);
        fclose($handle);

        if (strlen($header) < 26) {
            return false;
        }
        $bitDepth = ord($header[24]);
        $colorType = ord($header[25]);

        return $bitDepth > 8 || $colorType === 4 || $colorType === 6;
    }

    /**
     * Formatea valores numéricos en pesos colombianos (COP) con separador de miles por punto.
     *
     * @param float|int|string|null $monto Monto a formatear.
     * @return string Cadena formateada sin decimales.
     */
    private function formatearCOP($monto): string
    {
        if (function_exists('formatearCOP')) {
            return formatearCOP($monto);
        }
        if ($monto === null || $monto === '') {
            return '0';
        }
        return number_format((float) $monto, 0, ',', '.');
    }

    /**
     * Limpia el buffer HTTP y envía la descarga directa del catálogo PDF al navegador.
     *
     * @param array       $productos Lista de productos activos.
     * @param array       $empresa   Datos de la empresa.
     * @param string|null $publicDir Ruta física al directorio public/.
     * @return void
     */
    public static function descargarCatalogo(array $productos, array $empresa, ?string $publicDir = null): void
    {
        if (ob_get_length()) {
            ob_end_clean();
        }
        $resolvedPublic = $publicDir ?? (realpath(__DIR__ . '/../../public') ?: '../public');
        $generator = new self();
        $generator->generar($productos, $empresa, $resolvedPublic, 'D');
    }

    /**
     * Limpia los archivos de imagen temporales generados durante el proceso.
     *
     * @return void
     */
    private function limpiarTemporales(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];
    }
}
