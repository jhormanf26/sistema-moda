<?php
require_once '../app/models/Empresa.php';
require_once '../app/core/SystemBackupService.php';

class ConfigController
{

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE)
            session_start();
        // Solo Admin puede tocar esto
        if (!isset($_SESSION['user_rol']) || $_SESSION['user_rol'] != 'admin') {
            header('Location: ' . BASE_URL . '/ventas');
            exit;
        }
    }

    public function index()
    {
        $empresaModel = new Empresa();
        $datos = $empresaModel->obtener();
        $backupFlash = $_SESSION['backup_flash'] ?? null;
        unset($_SESSION['backup_flash']);
        require_once '../app/views/config/index.php';
    }

    public function guardar()
    {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $empresaModel = new Empresa();

            $datos = [
                'nombre' => $_POST['nombre'],
                'ruc' => $_POST['ruc'],
                'direccion' => $_POST['direccion'],
                'telefono' => $_POST['telefono'],
                'email' => $_POST['email'],
                'mensaje' => $_POST['mensaje'],
                'moneda' => $_POST['moneda'] ?? 'S/'
            ];

            // Manejo de la subida del logo
            if (isset($_FILES['logo']) && $_FILES['logo']['error'] == 0) {
                $permitidos = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
                $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
                $extPermitidas = ['jpg', 'jpeg', 'png', 'webp'];
                if (in_array(strtolower($_FILES['logo']['type']), $permitidos) || in_array($ext, $extPermitidas)) {
                    $dest_dir = '../public/uploads/logos/';
                    if (!file_exists($dest_dir)) {
                        @mkdir($dest_dir, 0775, true);
                    }
                    $nombre_logo = 'logo_' . time() . '.' . $ext;
                    $ruta_destino = $dest_dir . $nombre_logo;

                    if (move_uploaded_file($_FILES['logo']['tmp_name'], $ruta_destino)) {
                        $datos['logo'] = 'uploads/logos/' . $nombre_logo;
                    }
                }
            }

            if ($empresaModel->actualizar($datos)) {
                header('Location: ' . BASE_URL . '/config/index?msg=success');
            } else {
                echo "Error al guardar configuración";
            }
        }
    }

    /**
     * Genera y descarga un paquete ZIP con todos los datos e imágenes del sistema.
     *
     * @return void
     */
    public function exportarBackup(): void
    {
        $tmpZip = tempnam(sys_get_temp_dir(), 'sm_bk_');
        if ($tmpZip === false) {
            $_SESSION['backup_flash'] = 'No se pudo preparar el archivo temporal de respaldo.';
            header('Location: ' . BASE_URL . '/config/index?msg=backup_error');
            return;
        }

        try {
            $service = new SystemBackupService();
            $service->crearArchivoRespaldo($tmpZip);

            $nombreArchivo = 'respaldo_sistema_moda_' . date('Ymd_His') . '.zip';
            if (ob_get_level() > 0) { ob_clean(); }

            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
            header('Content-Length: ' . filesize($tmpZip));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            readfile($tmpZip);
        } catch (Throwable $e) {
            error_log('[ConfigController::exportarBackup] ' . $e->getMessage());
            $_SESSION['backup_flash'] = 'Error al generar el respaldo: ' . $e->getMessage();
            header('Location: ' . BASE_URL . '/config/index?msg=backup_error');
        } finally {
            @unlink($tmpZip);
        }
    }

    /**
     * Restaura la configuración, catálogo, clientes, movimientos e imágenes desde un archivo de respaldo.
     *
     * @return void
     */
    public function importarBackup(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/config/index');
            return;
        }

        if (empty($_FILES['archivo_backup']) || (int) ($_FILES['archivo_backup']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $_SESSION['backup_flash'] = 'Selecciona un archivo .zip o .json válido antes de restaurar.';
            header('Location: ' . BASE_URL . '/config/index?msg=backup_error');
            return;
        }

        $nombreOriginal = (string) ($_FILES['archivo_backup']['name'] ?? '');
        $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        if (!in_array($ext, ['zip', 'json'], true)) {
            $_SESSION['backup_flash'] = 'Formato no admitido. Sube únicamente un archivo .zip o .json generado por el sistema.';
            header('Location: ' . BASE_URL . '/config/index?msg=backup_error');
            return;
        }

        try {
            $service = new SystemBackupService();
            $resumen = $service->restaurarDesdeArchivo((string) $_FILES['archivo_backup']['tmp_name']);
            $_SESSION['backup_flash'] = sprintf(
                'Respaldo restaurado correctamente: %d tabla(s), %d registro(s) y %d imagen(es) recuperadas.',
                $resumen['tablas'],
                $resumen['registros'],
                $resumen['archivos']
            );
            header('Location: ' . BASE_URL . '/config/index?msg=backup_restored');
        } catch (Throwable $e) {
            error_log('[ConfigController::importarBackup] ' . $e->getMessage());
            $_SESSION['backup_flash'] = $e->getMessage();
            header('Location: ' . BASE_URL . '/config/index?msg=backup_error');
        }
    }
}