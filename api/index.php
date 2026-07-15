<?php
/**
 * LA GÓTICA - Front Controller API
 * Punto de entrada único para todas las peticiones API
 */

// Configuración CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token');
header('Content-Type: application/json; charset=utf-8');

// Manejar preflight CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Cargar variables de entorno (.env)
require_once __DIR__ . '/helpers/Env.php';

// Cargar configuración
require_once dirname(__DIR__) . '/config/database.php';

// Cargar helpers
require_once __DIR__ . '/helpers/Response.php';
require_once __DIR__ . '/helpers/Security.php';
require_once __DIR__ . '/helpers/Validator.php';

// Cargar middleware
require_once __DIR__ . '/middleware/auth.php';

// Obtener ruta
$requestUri = $_SERVER['REQUEST_URI'];
$basePath = '/misproyectos/gotagota/api';
$path = str_replace($basePath, '', parse_url($requestUri, PHP_URL_PATH));
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'];

// Router simple
$routes = [
    // Auth
    'POST /auth/login'    => 'auth@login',
    'POST /auth/logout'   => 'auth@logout',
    'GET /auth/me'        => 'auth@me',
    
    // Collectors
    'GET /collectors'          => 'collectors@index',
    'POST /collectors'         => 'collectors@store',
    'GET /collectors/{id}'     => 'collectors@show',
    'PUT /collectors/{id}'     => 'collectors@update',
    'DELETE /collectors/{id}'  => 'collectors@destroy',
    
    // Clients
    'GET /clients'                 => 'clients@index',
    'POST /clients'                => 'clients@store',
    'GET /clients/{id}'            => 'clients@show',
    'PUT /clients/{id}'            => 'clients@update',
    'DELETE /clients/{id}'         => 'clients@destroy',
    'GET /clients/by-collector/{collectorId}' => 'clients@byCollector',
    
    // Loan Cards
    'GET /loan-cards'              => 'loancards@index',
    'POST /loan-cards'             => 'loancards@store',
    'GET /loan-cards/{id}'         => 'loancards@show',
    'PUT /loan-cards/{id}'         => 'loancards@update',
    'PUT /loan-cards/{id}/deactivate' => 'loancards@deactivate',
    
    // Payments
    'GET /payments/{cardId}'       => 'payments@index',
    'POST /payments'               => 'payments@store',
    'POST /payments/sync'          => 'payments@sync',
    
    // Cuotas (individual installments)
    'GET /loan-cards/{id}/cuotas'  => 'loancards@cuotas',
    'POST /payments/pay-cuota'     => 'payments@payCuota',
    'POST /payments/pay-atrasadas' => 'payments@payAtrasadas',
    
    // Sync
    'POST /sync/push'              => 'sync@push',
    'GET /sync/pull'               => 'sync@pull',
    
    // Reports
    'GET /reports/dashboard'       => 'reports@dashboard',
    'GET /reports/collector/{id}'  => 'reports@byCollector',
    'GET /reports/client/{id}'     => 'reports@byClient',
    'GET /reports/general'         => 'reports@general',
    'GET /reports/export'          => 'reports@export',
];

// Buscar ruta
$routeKey = "$method $path";
$handler = $routes[$routeKey] ?? null;

// Si no hay match exacto, buscar rutas con parámetros
if (!$handler) {
    foreach ($routes as $key => $h) {
        $pattern = preg_replace('/\{[^}]+\}/', '([^/]+)', $key);
        $pattern = str_replace('/', '\/', $pattern);
        
        if (preg_match('/^' . $pattern . '$/', "$method $path", $matches)) {
            $handler = $h;
            array_shift($matches); // Quitar el match completo
            $GLOBALS['route_params'] = $matches;
            break;
        }
    }
}

if (!$handler) {
    Response::error('Ruta no encontrada', 404);
}

// Ejecutar handler
[$controller, $action] = explode('@', $handler);
$controllerFile = __DIR__ . '/controllers/' . ucfirst($controller) . 'Controller.php';

if (!file_exists($controllerFile)) {
    // Temporal: responder con placeholder
    Response::success([], "Endpoint $controller/$action - En construcción");
}

require_once $controllerFile;
$className = ucfirst($controller) . 'Controller';
$instance = new $className();
$instance->$action(...($GLOBALS['route_params'] ?? []));
