<?php
/**
 * Script para verificar automáticamente los checkouts
 * Este script debe ejecutarse diariamente (por ejemplo, a las 12:00 del mediodía)
 * 
 * Puedes ejecutarlo:
 * 1. Manualmente desde el navegador: http://localhost/SistemaHotel/cron_checkout.php
 * 2. Con cron (Linux/Mac): 0 12 * * * php /path/to/cron_checkout.php
 * 3. Con Programador de tareas (Windows)
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/models/RegistroOcupacion.php';

// Si se ejecuta desde navegador, exigir sesión de administrador
if (php_sapi_name() !== 'cli') {
    requireAuth(true);
}

$registroModel = new RegistroOcupacion();

echo "=== Verificando checkouts automáticos ===\n";
echo "Fecha/Hora: " . date('Y-m-d H:i:s') . "\n\n";

$ocupaciones_finalizadas = $registroModel->verificarSalidasAutomaticas();

echo "Ocupaciones finalizadas: $ocupaciones_finalizadas\n";
echo "Habitaciones cambiadas a estado 'limpieza'\n";
echo "\n=== Proceso completado ===\n";

// Log del proceso
error_log("Cron checkout ejecutado: $ocupaciones_finalizadas ocupaciones finalizadas");
?>
