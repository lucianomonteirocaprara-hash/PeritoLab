<?php
declare(strict_types=1);

// Erros fora da tela em produção, em qualquer hospedagem (InfinityFree,
// Apache, Docker). Só aparecem com APP_ENV=dev, para desenvolvimento local.
if (getenv('APP_ENV') !== 'dev') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('VIEWS_PATH', APP_PATH . '/Views');
define('TMP_PATH', BASE_PATH . '/tmp');

// Teto de upload da aplicação (alinhado ao upload_max_filesize do start.sh).
define('MAX_UPLOAD_BYTES', 50 * 1024 * 1024);

// Cabeçalhos de segurança. A CSP libera os CDNs que as views já usam
// (Bootstrap/ícones via jsDelivr e Google Fonts) e o CSS/JS inline atual.
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net 'unsafe-inline'; style-src 'self' https://cdn.jsdelivr.net https://fonts.googleapis.com 'unsafe-inline'; font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com data:; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

require_once BASE_PATH . '/core/Router.php';
require_once BASE_PATH . '/core/Controller.php';

spl_autoload_register(function (string $class): void {
    $file = APP_PATH . '/Controllers/' . $class . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

$router = new Router();

$router->get('/',           'HomeController',      'index');
$router->get('/hash',       'HashController',      'index');
$router->post('/hash',      'HashController',      'process');
$router->get('/integrity',  'IntegrityController', 'index');
$router->post('/integrity', 'IntegrityController', 'process');
$router->get('/custody',    'CustodyController',   'index');
$router->post('/custody',   'CustodyController',   'process');
$router->get('/metadata',   'MetadataController',  'index');
$router->post('/metadata',  'MetadataController',  'process');

$router->dispatch();
