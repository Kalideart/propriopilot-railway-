<?php
// ============================================================
//  ProprioPilot — API Router
//  Fichier : backend/index.php
// ============================================================
require_once __DIR__ . '/lib/helpers.php';

setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Retirer le préfixe /api si présent
$uri = preg_replace('#^/api#', '', $uri);
$uri = rtrim($uri, '/') ?: '/';

// Routes
$routes = [
    'POST /auth/login'         => 'auth',
    'POST /auth/register'      => 'auth',
    'GET  /auth/me'            => 'auth',

    'GET    /biens'            => 'biens',
    'POST   /biens'            => 'biens',
    'GET    /biens/{id}'       => 'biens',
    'PUT    /biens/{id}'       => 'biens',
    'DELETE /biens/{id}'       => 'biens',

    'GET    /locataires'       => 'locataires',
    'POST   /locataires'       => 'locataires',
    'GET    /locataires/{id}'  => 'locataires',
    'PUT    /locataires/{id}'  => 'locataires',
    'DELETE /locataires/{id}'  => 'locataires',

    'GET    /baux'             => 'baux',
    'POST   /baux'             => 'baux',
    'GET    /baux/{id}'        => 'baux',
    'PUT    /baux/{id}'        => 'baux',
    'DELETE /baux/{id}'        => 'baux',

    'GET    /paiements'        => 'paiements',
    'POST   /paiements'        => 'paiements',
    'PUT    /paiements/{id}'   => 'paiements',
    'DELETE /paiements/{id}'   => 'paiements',

    'GET    /charges'          => 'charges',
    'POST   /charges'          => 'charges',
    'PUT    /charges/{id}'     => 'charges',
    'DELETE /charges/{id}'     => 'charges',

    'GET    /documents'        => 'documents',
    'POST   /documents/upload' => 'documents',
    'DELETE /documents/{id}'   => 'documents',

    'GET    /alertes'          => 'alertes',
    'PUT    /alertes/{id}/lue' => 'alertes',

    'GET    /dashboard'        => 'dashboard',
    'GET    /finances/stats'   => 'finances',

    'GET    /quittances/{id}'  => 'quittances',
    'POST   /quittances/generate' => 'quittances',
];

// Résolution de route
$matchedController = null;
$params = [];

foreach ($routes as $pattern => $controller) {
    [$routeMethod, $routePath] = explode(' ', $pattern, 2);
    if ($routeMethod !== $method) continue;

    $regex = preg_replace('#\{[^}]+\}#', '([^/]+)', $routePath);
    $regex = '#^' . $regex . '$#';

    if (preg_match($regex, $uri, $m)) {
        $matchedController = $controller;
        // Extraire les noms de paramètres
        preg_match_all('#\{([^}]+)\}#', $routePath, $paramNames);
        foreach ($paramNames[1] as $i => $name) {
            $params[$name] = $m[$i + 1] ?? null;
        }
        break;
    }
}

if (!$matchedController) {
    jsonError('Route non trouvée', 404);
}

// Charger le contrôleur
$controllerFile = __DIR__ . "/api/{$matchedController}.php";
if (!file_exists($controllerFile)) {
    jsonError('Contrôleur introuvable', 500);
}

// Rendre les paramètres accessibles
$GLOBALS['route_params'] = $params;
$GLOBALS['request_method'] = $method;

require $controllerFile;
