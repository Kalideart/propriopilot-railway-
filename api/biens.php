<?php
// ============================================================
//  ProprioPilot — Biens Controller
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$method  = $GLOBALS['request_method'];
$params  = $GLOBALS['route_params'];
$body    = getJsonBody();
$id      = isset($params['id']) ? (int)$params['id'] : null;

// Helper : vérifier appartenance
function getBienOrDie(PDO $pdo, int $id, int $uid): array {
    $s = $pdo->prepare('SELECT * FROM biens WHERE id=? AND user_id=?');
    $s->execute([$id, $uid]);
    $b = $s->fetch();
    if (!$b) jsonError('Bien introuvable', 404);
    return $b;
}

// GET /biens — liste
if ($method === 'GET' && !$id) {
    $stmt = $pdo->prepare('
        SELECT b.*,
               COUNT(DISTINCT ba.id) AS nb_baux_actifs,
               SUM(CASE WHEN ba.statut="actif" THEN ba.loyer_hc + ba.charges ELSE 0 END) AS loyer_total
        FROM biens b
        LEFT JOIN baux ba ON ba.bien_id = b.id AND ba.statut = "actif"
        WHERE b.user_id = ?
        GROUP BY b.id
        ORDER BY b.created_at DESC
    ');
    $stmt->execute([$uid]);
    jsonSuccess($stmt->fetchAll());
}

// GET /biens/{id}
if ($method === 'GET' && $id) {
    $bien = getBienOrDie($pdo, $id, $uid);
    // Bail actif
    $s = $pdo->prepare('
        SELECT ba.*, l.nom, l.prenom, l.email, l.telephone
        FROM baux ba
        JOIN locataires l ON l.id = ba.locataire_id
        WHERE ba.bien_id = ? AND ba.statut = "actif"
        LIMIT 1
    ');
    $s->execute([$id]);
    $bien['bail_actif'] = $s->fetch() ?: null;
    jsonSuccess($bien);
}

// POST /biens — créer
if ($method === 'POST') {
    if (empty($body['nom']) || empty($body['adresse']) || empty($body['cp']) || empty($body['ville'])) {
        jsonError('Champs requis : nom, adresse, cp, ville');
    }
    $stmt = $pdo->prepare('
        INSERT INTO biens (user_id,nom,type,adresse,cp,ville,surface,nb_pieces,etage,dpe,description,statut,valeur_achat,date_achat)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ');
    $stmt->execute([
        $uid,
        clean($body['nom']),
        $body['type'] ?? 'appartement',
        clean($body['adresse']),
        clean($body['cp']),
        clean($body['ville']),
        $body['surface']      ?? null,
        $body['nb_pieces']    ?? null,
        $body['etage']        ?? null,
        $body['dpe']          ?? null,
        clean($body['description'] ?? ''),
        $body['statut']       ?? 'vacant',
        $body['valeur_achat'] ?? null,
        $body['date_achat']   ?? null,
    ]);
    $newId = $pdo->lastInsertId();
    jsonSuccess(['id' => $newId], 'Bien créé');
}

// PUT /biens/{id}
if ($method === 'PUT' && $id) {
    getBienOrDie($pdo, $id, $uid);
    $fields = ['nom','type','adresse','cp','ville','surface','nb_pieces','etage','dpe','description','statut','valeur_achat','date_achat'];
    $set = []; $vals = [];
    foreach ($fields as $f) {
        if (array_key_exists($f, $body)) {
            $set[]  = "`$f` = ?";
            $vals[] = in_array($f, ['nom','adresse','cp','ville','description']) ? clean($body[$f]) : $body[$f];
        }
    }
    if (empty($set)) jsonError('Aucune donnée à mettre à jour');
    $vals[] = $id;
    $pdo->prepare('UPDATE biens SET ' . implode(',', $set) . ' WHERE id = ?')->execute($vals);
    jsonSuccess(null, 'Bien mis à jour');
}

// DELETE /biens/{id}
if ($method === 'DELETE' && $id) {
    getBienOrDie($pdo, $id, $uid);
    $pdo->prepare('DELETE FROM biens WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
    jsonSuccess(null, 'Bien supprimé');
}

jsonError('Action non reconnue', 405);
