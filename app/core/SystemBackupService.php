<?php
/**
 * Servicio para exportar e importar respaldos completos del sistema
 * (todas las tablas de negocio/configuración e imágenes cargadas).
 */
class SystemBackupService
{
    /**
     * Orden topológico de tablas respetando llaves foráneas para inserción.
     */
    private const ORDEN_TABLAS = [
        'empresa',
        'sucursales',
        'usuarios',
        'categorias',
        'proveedores',
        'clientes',
        'productos',
        'producto_variantes',
        'producto_imagenes',
        'inventario_sucursales',
        'combos',
        'combo_items',
        'caja_sesiones',
        'compras',
        'compra_detalles',
        'ventas',
        'venta_detalles',
        'preventas',
        'preventa_detalles',
        'kardex',
        'gastos',
    ];

    private const EXTENSIONES_IMAGEN_SEGURAS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    private PDO $conn;
    private string $publicDir;
    private string $driver;

    /**
     * Inicializa el servicio de respaldo con conexión PDO y ruta pública opcionales.
     *
     * @param PDO|null    $conn      Conexión PDO activa; si es null usa Database::getConnection().
     * @param string|null $publicDir Ruta absoluta al directorio public/; si es null resuelve la del proyecto.
     */
    public function __construct(?PDO $conn = null, ?string $publicDir = null)
    {
        if ($conn === null) {
            if (!class_exists('Database')) {
                require_once __DIR__ . '/Database.php';
            }
            $conn = (new Database())->getConnection();
        }
        $this->conn = $conn;
        $this->driver = (string) $this->conn->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->publicDir = rtrim(str_replace('\\', '/', $publicDir ?? (dirname(__DIR__, 2) . '/public')), '/');
    }

    /**
     * Genera un archivo ZIP con el volcado JSON completo de la base de datos y las imágenes subidas.
     *
     * @param string $rutaDestinoZip Ruta física donde se escribirá el archivo ZIP resultante.
     * @return array{tablas: int, registros: int, archivos: int, generado_en: string} Resumen del respaldo generado.
     * @throws RuntimeException Si ZipArchive falla al crear el archivo o al serializar JSON.
     */
    public function crearArchivoRespaldo(string $rutaDestinoZip): array
    {
        $payload = $this->construirPayloadBackup();
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new RuntimeException('No se pudo serializar el respaldo de datos a JSON.');
        }

        $zip = new ZipArchive();
        if ($zip->open($rutaDestinoZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo ZIP de respaldo.');
        }

        $zip->addFromString('backup.json', $json);

        $archivos = $this->recolectarArchivosMultimedia($payload['tables'] ?? []);
        foreach ($archivos as $relPath => $absPath) {
            $zip->addFile($absPath, 'files/' . $relPath);
        }

        $zip->close();

        $totalRegistros = 0;
        foreach (($payload['tables'] ?? []) as $rows) {
            $totalRegistros += count($rows);
        }

        return [
            'tablas' => count($payload['tables'] ?? []),
            'registros' => $totalRegistros,
            'archivos' => count($archivos),
            'generado_en' => $payload['generated_at'],
        ];
    }

    /**
     * Restaura la base de datos e imágenes a partir de un archivo de respaldo (.zip o .json).
     *
     * @param string $rutaArchivo Ruta al archivo .zip o .json subido por el administrador.
     * @return array{tablas: int, registros: int, archivos: int} Resumen de elementos restaurados.
     * @throws RuntimeException Si el archivo es inválido, está corrupto o falla la restauración.
     */
    public function restaurarDesdeArchivo(string $rutaArchivo): array
    {
        if (!is_file($rutaArchivo)) {
            throw new RuntimeException('El archivo de respaldo no existe o no pudo leerse.');
        }

        $esZip = $this->esArchivoZip($rutaArchivo);
        $payload = $esZip
            ? $this->leerPayloadDesdeZip($rutaArchivo)
            : $this->decodificarYValidarJson((string) file_get_contents($rutaArchivo));

        $resumenBd = $this->restaurarTablas($payload['tables']);
        $archivosRestaurados = $esZip ? $this->restaurarArchivosDesdeZip($rutaArchivo) : 0;

        return [
            'tablas' => $resumenBd['tablas'],
            'registros' => $resumenBd['registros'],
            'archivos' => $archivosRestaurados,
        ];
    }

    /**
     * Recopila todas las tablas existentes en orden de dependencias y construye el payload del respaldo.
     *
     * @return array<string, mixed> Estructura lista para serializar en backup.json.
     */
    private function construirPayloadBackup(): array
    {
        $tablas = $this->obtenerTablasOrdenadas();
        $datosTablas = [];

        foreach ($tablas as $tabla) {
            $ident = $this->escaparIdentificador($tabla);
            $stmt = $this->conn->query("SELECT * FROM {$ident}");
            $datosTablas[$tabla] = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        }

        return [
            'app' => 'sistema_moda',
            'version' => 1,
            'generated_at' => date('c'),
            'tables' => $datosTablas,
        ];
    }

    /**
     * Lista las tablas reales de la base de datos ordenadas por dependencias foráneas.
     *
     * @return string[] Nombres de tablas ordenadas.
     */
    private function obtenerTablasOrdenadas(): array
    {
        if ($this->driver === 'sqlite') {
            $stmt = $this->conn->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
            $existentes = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        } else {
            $stmt = $this->conn->query('SHOW TABLES');
            $existentes = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
        }

        $existentes = array_values(array_filter(array_map('strval', $existentes)));
        $ordenadas = [];

        foreach (self::ORDEN_TABLAS as $t) {
            if (in_array($t, $existentes, true)) {
                $ordenadas[] = $t;
            }
        }
        foreach ($existentes as $t) {
            if (!in_array($t, $ordenadas, true)) {
                $ordenadas[] = $t;
            }
        }

        return $ordenadas;
    }

    /**
     * Obtiene las columnas disponibles de una tabla específica en la base de datos destino.
     *
     * @param string $tabla Nombre de la tabla.
     * @return string[] Lista de nombres de columna válidos.
     */
    private function obtenerColumnasTabla(string $tabla): array
    {
        $ident = $this->escaparIdentificador($tabla);
        if ($this->driver === 'sqlite') {
            $stmt = $this->conn->query("PRAGMA table_info({$ident})");
            $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            return array_values(array_map(static fn($c) => (string) $c['name'], $cols));
        }

        $stmt = $this->conn->query("SHOW COLUMNS FROM {$ident}");
        $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        return array_values(array_map(static fn($c) => (string) $c['Field'], $cols));
    }

    /**
     * Recolecta archivos multimedia en uploads/ y rutas de imágenes referenciadas en BD.
     *
     * @param array<string, array<int, array<string, mixed>>> $tables Datos volcados por tabla.
     * @return array<string, string> Mapa rutaRelativa => rutaAbsolutaEnDisco.
     */
    private function recolectarArchivosMultimedia(array $tables): array
    {
        $archivos = [];
        $subcarpetas = ['uploads/productos', 'uploads/combos', 'uploads/logos'];

        foreach ($subcarpetas as $sub) {
            $dirAbs = $this->publicDir . '/' . $sub;
            if (!is_dir($dirAbs)) {
                continue;
            }
            foreach (scandir($dirAbs) ?: [] as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $abs = $dirAbs . '/' . $item;
                if (is_file($abs) && $this->esExtensionImagenSegura($item)) {
                    $archivos[$sub . '/' . $item] = $abs;
                }
            }
        }

        $rutasBd = [];
        foreach (['empresa' => 'logo', 'productos' => 'imagen', 'producto_imagenes' => 'ruta_imagen', 'combos' => 'imagen'] as $tabla => $col) {
            foreach ($tables[$tabla] ?? [] as $row) {
                if (!empty($row[$col])) {
                    $rutasBd[] = ltrim(str_replace('\\', '/', (string) $row[$col]), '/');
                }
            }
        }

        foreach ($rutasBd as $rel) {
            $relLimpia = $this->normalizarRutaArchivoSeguro($rel);
            if ($relLimpia === null) {
                continue;
            }
            $abs = $this->publicDir . '/' . $relLimpia;
            if (is_file($abs)) {
                $archivos[$relLimpia] = $abs;
            }
        }

        return $archivos;
    }

    /**
     * Lee y valida backup.json desde un paquete ZIP.
     *
     * @param string $rutaZip Ruta física al archivo ZIP.
     * @return array<string, mixed> Payload decodificado y validado.
     * @throws RuntimeException Si el ZIP no puede abrirse o no contiene backup.json válido.
     */
    private function leerPayloadDesdeZip(string $rutaZip): array
    {
        $zip = new ZipArchive();
        if ($zip->open($rutaZip) !== true) {
            throw new RuntimeException('No se pudo abrir el archivo ZIP de respaldo.');
        }

        $raw = $zip->getFromName('backup.json');
        $zip->close();

        if ($raw === false) {
            throw new RuntimeException('El archivo ZIP no contiene backup.json.');
        }

        return $this->decodificarYValidarJson($raw);
    }

    /**
     * Decodifica JSON y valida que contenga la estructura de respaldo esperada.
     *
     * @param string $rawJson Contenido JSON sin procesar.
     * @return array<string, mixed> Estructura validada con clave 'tables'.
     * @throws RuntimeException Si el formato JSON o las tablas requeridas son inválidos.
     */
    private function decodificarYValidarJson(string $rawJson): array
    {
        $data = json_decode($rawJson, true);
        if (!is_array($data) || !isset($data['tables']) || !is_array($data['tables'])) {
            throw new RuntimeException('El archivo de respaldo no tiene una estructura JSON válida.');
        }

        $tieneTablaClave = false;
        foreach (['empresa', 'categorias', 'productos', 'clientes'] as $clave) {
            if (isset($data['tables'][$clave]) && is_array($data['tables'][$clave])) {
                $tieneTablaClave = true;
                break;
            }
        }
        if (!$tieneTablaClave) {
            throw new RuntimeException('El archivo de respaldo no contiene tablas válidas del sistema.');
        }

        return $data;
    }

    /**
     * Reemplaza atómicamente los registros de las tablas incluidas en el respaldo.
     *
     * @param array<string, array<int, array<string, mixed>>> $backupTables Filas por tabla.
     * @return array{tablas: int, registros: int} Conteo de tablas y filas restauradas.
     * @throws RuntimeException Si ocurre un error SQL durante la restauración.
     */
    private function restaurarTablas(array $backupTables): array
    {
        $tablasOrdenadas = $this->obtenerTablasOrdenadas();
        $tablasObjetivo = array_values(array_filter(
            $tablasOrdenadas,
            static fn($t) => isset($backupTables[$t]) && is_array($backupTables[$t])
        ));

        if (empty($tablasObjetivo)) {
            throw new RuntimeException('No hay tablas compatibles para restaurar en esta base de datos.');
        }

        $licenciaActual = $this->obtenerLicenciaActual($tablasOrdenadas);

        $this->configurarForeignKeys(false);
        try {
            $this->conn->beginTransaction();

            foreach (array_reverse($tablasObjetivo) as $tabla) {
                $ident = $this->escaparIdentificador($tabla);
                $this->conn->exec("DELETE FROM {$ident}");
            }

            $totalRegistros = 0;
            foreach ($tablasObjetivo as $tabla) {
                $filas = $backupTables[$tabla];
                if ($tabla === 'empresa' && $licenciaActual !== null) {
                    $filas = $this->preservarLicenciaSiFalta($filas, $licenciaActual);
                }
                $totalRegistros += $this->insertarFilasTabla($tabla, $filas);
            }

            $this->conn->commit();
            return [
                'tablas' => count($tablasObjetivo),
                'registros' => $totalRegistros,
            ];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw new RuntimeException('Error al restaurar la base de datos: ' . $e->getMessage(), 0, $e);
        } finally {
            $this->configurarForeignKeys(true);
        }
    }

    /**
     * Inserta múltiples filas en una tabla filtrando por las columnas existentes.
     *
     * @param string                         $tabla Nombre de la tabla destino.
     * @param array<int, array<string,mixed>> $filas Registros a insertar.
     * @return int Número de filas insertadas.
     */
    private function insertarFilasTabla(string $tabla, array $filas): int
    {
        if (empty($filas)) {
            return 0;
        }

        $columnasValidas = $this->obtenerColumnasTabla($tabla);
        $identTabla = $this->escaparIdentificador($tabla);
        $insertadas = 0;

        foreach ($filas as $fila) {
            if (!is_array($fila)) {
                continue;
            }
            $colsFila = array_values(array_intersect($columnasValidas, array_keys($fila)));
            if (empty($colsFila)) {
                continue;
            }

            $colsSql = implode(', ', array_map(fn($c) => $this->escaparIdentificador($c), $colsFila));
            $placeholders = implode(', ', array_fill(0, count($colsFila), '?'));
            $stmt = $this->conn->prepare("INSERT INTO {$identTabla} ({$colsSql}) VALUES ({$placeholders})");

            $valores = [];
            foreach ($colsFila as $col) {
                $valores[] = $fila[$col];
            }
            $stmt->execute($valores);
            $insertadas++;
        }

        return $insertadas;
    }

    /**
     * Extrae de forma segura las imágenes almacenadas bajo files/ dentro del ZIP hacia public/.
     *
     * @param string $rutaZip Ruta física al paquete ZIP.
     * @return int Cantidad de archivos restaurados en disco.
     */
    private function restaurarArchivosDesdeZip(string $rutaZip): int
    {
        $zip = new ZipArchive();
        if ($zip->open($rutaZip) !== true) {
            return 0;
        }

        $restaurados = 0;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if (strpos($entryName, 'files/') !== 0 || substr($entryName, -1) === '/') {
                    continue;
                }

                $relPath = $this->normalizarRutaArchivoSeguro(substr($entryName, 6));
                if ($relPath === null) {
                    continue;
                }

                $contenido = $zip->getFromIndex($i);
                if ($contenido === false) {
                    continue;
                }

                $destino = $this->publicDir . '/' . $relPath;
                $dirDestino = dirname($destino);
                if (!is_dir($dirDestino)) {
                    @mkdir($dirDestino, 0775, true);
                }
                if (file_put_contents($destino, $contenido) !== false) {
                    $restaurados++;
                }
            }
        } finally {
            $zip->close();
        }

        return $restaurados;
    }

    /**
     * Activa o desactiva la validación de llaves foráneas según el motor PDO.
     *
     * @param bool $habilitar True para habilitar restricciones FK; false para desactivarlas.
     * @return void
     */
    private function configurarForeignKeys(bool $habilitar): void
    {
        if ($this->driver === 'sqlite') {
            $this->conn->exec('PRAGMA foreign_keys = ' . ($habilitar ? 'ON' : 'OFF') . ';');
            return;
        }
        $this->conn->exec('SET FOREIGN_KEY_CHECKS = ' . ($habilitar ? '1' : '0'));
    }

    /**
     * Consulta el token de licencia actual si la tabla empresa existe.
     *
     * @param string[] $tablasExistentes Tablas disponibles en BD.
     * @return string|null Token de licencia activo o null si no existe.
     */
    private function obtenerLicenciaActual(array $tablasExistentes): ?string
    {
        if (!in_array('empresa', $tablasExistentes, true)) {
            return null;
        }
        $cols = $this->obtenerColumnasTabla('empresa');
        if (!in_array('licencia_token', $cols, true)) {
            return null;
        }
        $val = $this->conn->query("SELECT licencia_token FROM empresa WHERE id = 1")->fetchColumn();
        return ($val !== false && trim((string) $val) !== '') ? (string) $val : null;
    }

    /**
     * Conserva el token de licencia vigente si el respaldo antiguo no traía uno.
     *
     * @param array<int, array<string, mixed>> $filasEmpresa Filas de la tabla empresa del respaldo.
     * @param string                           $licenciaActual Token vigente antes de restaurar.
     * @return array<int, array<string, mixed>> Filas ajustadas.
     */
    private function preservarLicenciaSiFalta(array $filasEmpresa, string $licenciaActual): array
    {
        foreach ($filasEmpresa as $idx => $fila) {
            if (empty($fila['licencia_token'])) {
                $filasEmpresa[$idx]['licencia_token'] = $licenciaActual;
            }
        }
        return $filasEmpresa;
    }

    /**
     * Determina si el archivo proporcionado tiene firma binaria PK (ZIP).
     *
     * @param string $rutaArchivo Ruta al archivo a inspeccionar.
     * @return bool True si inicia con firma ZIP.
     */
    private function esArchivoZip(string $rutaArchivo): bool
    {
        $fh = @fopen($rutaArchivo, 'rb');
        if ($fh === false) {
            return false;
        }
        $magic = fread($fh, 2);
        fclose($fh);
        return $magic === 'PK';
    }

    /**
     * Valida y normaliza rutas relativas de imagen evitando directory traversal.
     *
     * @param string $rel Ruta relativa candidata dentro de public/.
     * @return string|null Ruta limpia permitida o null si es insegura.
     */
    private function normalizarRutaArchivoSeguro(string $rel): ?string
    {
        $limpia = ltrim(str_replace('\\', '/', trim($rel)), '/');
        if ($limpia === '' || strpos($limpia, '..') !== false || strpos($limpia, "\0") !== false) {
            return null;
        }
        if (strpos($limpia, 'uploads/') !== 0 && strpos($limpia, 'img/') !== 0) {
            return null;
        }
        if (!$this->esExtensionImagenSegura($limpia)) {
            return null;
        }
        return $limpia;
    }

    /**
     * Comprueba si el nombre de archivo tiene una extensión de imagen permitida.
     *
     * @param string $nombre Nombre o ruta de archivo.
     * @return bool True si la extensión es una imagen permitida.
     */
    private function esExtensionImagenSegura(string $nombre): bool
    {
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        return in_array($ext, self::EXTENSIONES_IMAGEN_SEGURAS, true);
    }

    /**
     * Valida y envuelve entre acentos graves un identificador SQL (tabla o columna).
     *
     * @param string $identificador Nombre de tabla o columna.
     * @return string Identificador seguro entre acentos graves.
     * @throws RuntimeException Si el identificador contiene caracteres no permitidos.
     */
    private function escaparIdentificador(string $identificador): string
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $identificador)) {
            throw new RuntimeException('Identificador SQL inválido en el respaldo: ' . $identificador);
        }
        return '`' . $identificador . '`';
    }
}
