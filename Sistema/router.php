<?php
// Router de seguridad para el servidor integrado (php -S), ya que php -S ignora .htaccess
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');

// Bloquear acceso directo a carpetas internas, archivos sensibles y ejecutables/scripts
$blockedPrefixes = ['/config/', '/models/', '/vendor/', '/database/', '/tmp/', '/php/'];
foreach ($blockedPrefixes as $prefix) {
    if (stripos($uri, $prefix) === 0) {
        http_response_code(403);
        echo '403 Forbidden';
        exit;
    }
}

$blockedPattern = '/(\/\.env|\/\.htaccess|\/\.git|\/composer\.(json|lock)$|\.(sqlite|sqlite3|db|sql|bat|ps1|txt|log)$)/i';
if (preg_match($blockedPattern, $uri)) {
    http_response_code(403);
    echo '403 Forbidden';
    exit;
}

// Dejar que php -S sirva archivos existentes (PHP, CSS, JS, imagenes) normalmente
return false;
