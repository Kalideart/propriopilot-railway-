<?php
// ============================================================
//  ProprioPilot — Locataires Controller
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$method  = $GLOBALS['request_method'];
$params  = $GLOBALS['route_params'];
$body    = getJsonBody();
$id      = isset($params['id']) ? (int)$params['id'] : null;

function getLocataireOrDie(PDO $pdo, int $id, int $uid): array {
    $s = $pdo->prepare('SELECT * FROM locataires WHERE id=? AND user_id=?');
    $s->execute([$id, $uid]);
    $r = $s->fetch();
    if (!$r) jsonError('Locataire introuvable', 404);
    return $r;
}

if ($method === 'GET' && !$id) {
    $stmt = $pdo->prepare('
        SELECT l.*,
               ba.loyer_hc, ba.charges, ba.statut AS bail_statut,
               bi.nom AS bien_nom, bi.adresse AS bien_adresse
        FROM locataires l
        LEFT JOIN baux ba ON ba.locataire_id = l.id AND ba.statut = "actif"
        LEFT JOIN biens bi ON bi.id = ba.bien_id
        WHERE l.user_id = ?
        ORDER BY l.nom, l.prenom
    ');
    $stmt->execute([$uid]);
    jsonSuccess($stmt->fetchAll());
}

if ($method === 'GET' && $id) {
    $loc = getLocataireOrDie($pdo, $id, $uid);
    $s = $pdo->prepare('
        SELECT p.*, bi.nom AS bien_nom
        FROM paiements p
        JOIN baux ba ON ba.id = p.bail_id
        JOIN biens bi ON bi.id = ba.bien_id
        WHERE p.user_id = ? AND ba.locataire_id = ?
        ORDER BY p.annee DESC, p.mois DESC
        LIMIT 24
    ');
    $s->execute([$uid, $id]);
    $loc['historique_paiements'] = $s->fetchAll();
    jsonSuccess($loc);
}

if ($method === 'POST') {
    if (empty($body['nom']) || empty($body['prenom'])) jsonError('Nom et prénom requis');
    $stmt = $pdo->prepare('
        INSERT INTO locataires (user_id,nom,prenom,email,telephone,adresse_precedente,date_naissance,profession,revenus_mensuels,garant_nom,garant_telephone,notes)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
    ');
    $stmt->execute([
        $uid, clean($body['nom']), clean($body['prenom']),
        clean($body['email'] ?? ''), clean($body['telephone'] ?? ''),
        clean($body['adresse_precedente'] ?? ''), $body['date_naissance'] ?? null,
        clean($body['profession'] ?? ''), $body['revenus_mensuels'] ?? null,
        clean($body['garant_nom'] ?? ''), clean($body['garant_telephone'] ?? ''),
        clean($body['notes'] ?? ''),
    ]);
    jsonSuccess(['id' => $pdo->lastInsertId()], 'Locataire créé');
}

if ($method === 'PUT' && $id) {
    getLocataireOrDie($pdo, $id, $uid);
    $fields = ['nom','prenom','email','telephone','adresse_precedente','date_naissance','profession','revenus_mensuels','garant_nom','garant_telephone','notes'];
    $set = []; $vals = [];
    foreach ($fields as $f) {
        if (array_key_exists($f, $body)) {
            $set[] = "`$f` = ?";
            $vals[] = in_array($f, ['nom','prenom','email','telephone','adresse_precedente','profession','garant_nom','garant_telephone','notes']) ? clean($body[$f]) : $body[$f];
        }
    }
    if (!empty($set)) {
        $vals[] = $id;
        $pdo->prepare('UPDATE locataires SET ' . implode(',', $set) . ' WHERE id=?')->execute($vals);
    }
    jsonSuccess(null, 'Locataire mis à jour');
}

if ($method === 'DELETE' && $id) {
    getLocataireOrDie($pdo, $id, $uid);
    $pdo->prepare('DELETE FROM locataires WHERE id=? AND user_id=?')->execute([$id, $uid]);
    jsonSuccess(null, 'Locataire supprimé');
}

jsonError('Action non reconnue', 405);
