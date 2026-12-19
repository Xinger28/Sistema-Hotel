<?php
// Cargar variables de entorno desde .env
function loadEnv($path) {
    if (!file_exists($path)) {
        die("Error: Archivo .env no encontrado. Copia .env.example como .env y configúralo.");
    }
    
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        // Ignorar comentarios
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        
        // Parsear línea
        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        
        // Definir constante si no existe
        if (!defined($name)) {
            define($name, $value);
        }
    }
}

// Cargar configuración desde .env
loadEnv(__DIR__ . '/../.env');

// Configuración general del sistema
define('SITE_NAME', 'Sistema Hotel - Sistema de Gestión');
define('TIMEZONE', 'America/La_Paz');

// Detectar entorno y configurar rutas
$isProduction = (defined('ENVIRONMENT') && constant('ENVIRONMENT') === 'production');

if (!defined('BASE_PATH')) {
    if ($isProduction) {
        define('BASE_PATH', '');
    } else {
        define('BASE_PATH', '/SistemaHotel');
    }
}

// Detectar protocolo real (incluye proxies inversos como Cloudflare Tunnel / ngrok)
$forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower($forwardedProto) === 'https';
$protocol = $isHttps ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('BASE_URL', $protocol . '://' . $host . BASE_PATH);

// Establecer zona horaria
date_default_timezone_set(TIMEZONE);

// Conexión a la base de datos (SQLite)
function getConnection() {
    static $conn = null;
    
    if ($conn === null) {
        try {
            $dbPath = defined('DB_PATH') && constant('DB_PATH') !== ''
                ? constant('DB_PATH')
                : __DIR__ . '/../database/sistema_hotel.sqlite';

            // Si es ruta relativa, resolver respecto a la raíz del proyecto
            if (!preg_match('/^([a-zA-Z]:\\\\|\/)/', $dbPath)) {
                $dbPath = __DIR__ . '/../' . $dbPath;
            }

            $dbDir = dirname($dbPath);
            if (!is_dir($dbDir)) {
                mkdir($dbDir, 0755, true);
            }

            $conn = new PDO(
                "sqlite:" . $dbPath,
                null,
                null,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
            // Activar integridad referencial, modo WAL (concurrencia segura) y espera ante bloqueos
            $conn->exec("PRAGMA foreign_keys = ON;");
            $conn->exec("PRAGMA journal_mode = WAL;");
            $conn->exec("PRAGMA busy_timeout = 5000;");
        } catch (PDOException $e) {
            error_log("Error de conexión SQLite: " . $e->getMessage());
            if (defined('ENVIRONMENT') && constant('ENVIRONMENT') === 'production') {
                die("Error de conexión con la base de datos. Contacte al administrador.");
            }
            die("Error de conexión SQLite: " . $e->getMessage());
        }
    }
    
    return $conn;
}

// Función para limpiar datos de entrada
function clean_input($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

// Función para formatear fechas
function formatDate($date) {
    if (empty($date)) return '';
    return date('d/m/Y', strtotime($date));
}

// Función para formatear montos
function formatMoney($amount) {
    return number_format($amount, 2, '.', ',');
}

// Funciones de roles (administrador, recepcionista, limpieza)
function esAdmin() {
    return isset($_SESSION['rol']) && $_SESSION['rol'] === 'administrador';
}

function esRecepcionista() {
    return isset($_SESSION['rol']) && $_SESSION['rol'] === 'recepcionista';
}

function esLimpieza() {
    return isset($_SESSION['rol']) && $_SESSION['rol'] === 'limpieza';
}

function puedeOperar() {
    return esAdmin() || esRecepcionista();
}

// Exigir sesión autenticada (opcionalmente rol administrador) antes de procesar POST o vistas
function requireAuth($soloAdmin = false) {
    $timeout = 14400; // 4 horas, igual que header.php
    if (!isset($_SESSION['usuario_id']) || (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time'] > $timeout))) {
        if (isset($_SESSION['usuario_id'])) {
            session_unset();
            session_destroy();
        }
        header('Location: ' . BASE_PATH . '/login.php' . (isset($_SESSION['login_time']) ? '?error=timeout' : ''));
        exit;
    }
    if ($soloAdmin && !esAdmin()) {
        header('Location: ' . BASE_PATH . '/index.php');
        exit;
    }
}

// Exigir sesión y uno de los roles permitidos
function requireRoles(array $rolesPermitidos) {
    requireAuth(false);
    $rolActual = $_SESSION['rol'] ?? '';
    if (!in_array($rolActual, $rolesPermitidos, true)) {
        header('Location: ' . BASE_PATH . '/index.php');
        exit;
    }
}

// Exigir sesión autenticada en endpoints JSON
function requireAuthJson() {
    $timeout = 14400;
    if (!isset($_SESSION['usuario_id']) || (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time'] > $timeout))) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'No autorizado']);
        exit;
    }
}

// Helpers CSRF
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf() {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('Token de seguridad inválido o expirado. Recargue la página e intente nuevamente.');
    }
}

// Iniciar sesión siempre en la carpeta portable /tmp (ruta absoluta resuelta en tiempo de ejecución)
if (session_status() === PHP_SESSION_NONE) {
    $sessionDir = __DIR__ . '/../tmp';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0755, true);
    }
    session_save_path(realpath($sessionDir) ?: $sessionDir);
    session_start();
}
?>
