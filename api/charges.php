<?php
// ============================================================
//  ProprioPilot — Charges Controller
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$method  = $GLOBALS['request_method'];
$params  = $GLOBALS['route_params'];
$body    = getJsonBody();
$id      = isset($params['id']) ? (int)$params['id'] : null;

if ($method === 'GET') {
    $annee = $_GET['annee'] ?? date('Y');
    $stmt  = $pdo->prepare('
        SELECT c.*, bi.nom AS bien_nom
        FROM charges c
        LEFT JOIN biens bi ON bi.id = c.bien_id
        WHERE c.user_id = ? AND YEAR(c.date_charge) = ?
        ORDER BY c.date_charge DESC
    ');
    $stmt->execute([$uid, $annee]);
    jsonSuccess($stmt->fetchAll());
}

if ($method === 'POST') {
    if (empty($body['libelle']) || !isset($body['montant']) || empty($body['date_charge']) || empty($body['categorie'])) {
        jsonError('Champs requis : libelle, montant, date_charge, categorie');
    }
    $stmt = $pdo->prepare('
        INSERT INTO charges (user_id,bien_id,categorie,libelle,montant,date_charge,deductible,fournisseur,facture_ref,notes)
        VALUES (?,?,?,?,?,?,?,?,?,?)
    ');
    $stmt->execute([
        $uid,
        $body['bien_id'] ? (int)$body['bien_id'] : null,
        $body['categorie'],
        clean($body['libelle']),
        (float)$body['montant'],
        $body['date_charge'],
        (int)($body['deductible'] ?? 1),
        clean($body['fournisseur'] ?? ''),
        clean($body['facture_ref'] ?? ''),
        clean($body['notes'] ?? ''),
    ]);
    jsonSuccess(['id' => $pdo->lastInsertId()], 'Charge enregistrée');
}

if ($method === 'PUT' && $id) {
    $s = $pdo->prepare('SELECT id FROM charges WHERE id=? AND user_id=?');
    $s->execute([$id, $uid]);
    if (!$s->fetch()) jsonError('Charge introuvable', 404);
    $fields = ['categorie','libelle','montant','date_charge','deductible','fournisseur','facture_ref','notes','bien_id'];
    $set = []; $vals = [];
    foreach ($fields as $f) {
        if (array_key_exists($f, $body)) {
            $set[]  = "`$f` = ?";
            $vals[] = in_array($f, ['libelle','fournisseur','facture_ref','notes']) ? clean($body[$f]) : $body[$f];
        }
    }
    if (!empty($set)) { $vals[] = $id; $pdo->prepare('UPDATE charges SET '.implode(',', $set).' WHERE id=?')->execute($vals); }
    jsonSuccess(null, 'Charge mise à jour');
}

if ($method === 'DELETE' && $id) {
    $pdo->prepare('DELETE FROM charges WHERE id=? AND user_id=?')->execute([$id, $uid]);
    jsonSuccess(null, 'Charge supprimée');
}

jsonError('Action non reconnue', 405);
