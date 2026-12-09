<?php
/**
 * Prueba de seguridad de buffer de salida en exportaciones Excel y PDF.
 * Verifica que ningún controlador llame a ob_clean() sin comprobar si existe un buffer activo,
 * evitando "Notice: ob_clean(): Failed to delete buffer" y errores de "headers already sent".
 */

$controllers = glob(__DIR__ . '/../app/controllers/*.php') ?: [];

foreach ($controllers as $file) {
    $content = file_get_contents($file);
    $lines = explode("\n", $content);
    foreach ($lines as $idx => $line) {
        if (strpos($line, 'ob_clean()') !== false && strpos($line, 'ob_get_level') === false && strpos($line, 'ob_get_length') === false) {
            $name = basename($file);
            $lineNum = $idx + 1;
            echo "FAIL: $name:$lineNum llama a ob_clean() sin verificar ob_get_level()/ob_get_length().\n";
            exit(1);
        }
    }
}

echo "SUCCESS: Todas las exportaciones limpian el buffer de salida de forma segura.\n";
exit(0);
