<?php
// ============================================================
//  ProprioPilot — Alertes Controller
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$method  = $GLOBALS['request_method'];
$params  = $GLOBALS['route_params'];
$id      = isset($params['id']) ? (int)$params['id'] : null;

if ($method === 'GET') {
    $stmt = $pdo->prepare('SELECT * FROM alertes WHERE user_id=? ORDER BY lue ASC, date_echeance ASC');
    $stmt->execute([$uid]);
    jsonSuccess($stmt->fetchAll());
}

if ($method === 'PUT' && $id) {
    $pdo->prepare('UPDATE alertes SET lue=1 WHERE id=? AND user_id=?')->execute([$id, $uid]);
    jsonSuccess(null, 'Alerte marquée comme lue');
}

jsonError('Action alertes inconnue', 405);
