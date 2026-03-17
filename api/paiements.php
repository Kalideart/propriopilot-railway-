<?php
// ============================================================
//  ProprioPilot — Paiements Controller
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$method  = $GLOBALS['request_method'];
$params  = $GLOBALS['route_params'];
$body    = getJsonBody();
$id      = isset($params['id']) ? (int)$params['id'] : null;

if ($method === 'GET') {
    $mois  = $_GET['mois']  ?? date('m');
    $annee = $_GET['annee'] ?? date('Y');
    $statut = $_GET['statut'] ?? null;

    $sql = '
        SELECT p.*,
               ba.loyer_hc, ba.charges,
               bi.nom AS bien_nom, bi.adresse AS bien_adresse,
               CONCAT(l.prenom," ",l.nom) AS locataire_fullname
        FROM paiements p
        JOIN baux ba ON ba.id = p.bail_id
        JOIN biens bi ON bi.id = ba.bien_id
        JOIN locataires l ON l.id = ba.locataire_id
        WHERE p.user_id = ?
    ';
    $vals = [$uid];
    if ($mois && $annee) { $sql .= ' AND p.mois=? AND p.annee=?'; $vals[] = $mois; $vals[] = $annee; }
    if ($statut) { $sql .= ' AND p.statut=?'; $vals[] = $statut; }
    $sql .= ' ORDER BY p.annee DESC, p.mois DESC, bi.nom';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($vals);
    jsonSuccess($stmt->fetchAll());
}

if ($method === 'POST') {
    $required = ['bail_id','mois','annee','montant_loyer','montant_charges'];
    foreach ($required as $f) if (!isset($body[$f])) jsonError("Champ requis : $f");

    // Vérifier bail appartenance
    $sb = $pdo->prepare('SELECT id FROM baux WHERE id=? AND user_id=?');
    $sb->execute([$body['bail_id'], $uid]);
    if (!$sb->fetch()) jsonError('Bail introuvable', 404);

    $total = (float)$body['montant_loyer'] + (float)$body['montant_charges'];
    $stmt = $pdo->prepare('
        INSERT INTO paiements (bail_id,user_id,mois,annee,montant_loyer,montant_charges,montant_total,date_paiement,mode_paiement,statut,notes)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
          date_paiement=VALUES(date_paiement),
          mode_paiement=VALUES(mode_paiement),
          statut=VALUES(statut),
          montant_total=VALUES(montant_total),
          notes=VALUES(notes)
    ');
    $stmt->execute([
        (int)$body['bail_id'], $uid,
        (int)$body['mois'], (int)$body['annee'],
        (float)$body['montant_loyer'], (float)$body['montant_charges'], $total,
        $body['date_paiement'] ?? date('Y-m-d'),
        $body['mode_paiement'] ?? 'virement',
        $body['statut'] ?? 'paye',
        clean($body['notes'] ?? ''),
    ]);
    jsonSuccess(['id' => $pdo->lastInsertId()], 'Paiement enregistré');
}

if ($method === 'PUT' && $id) {
    $s = $pdo->prepare('SELECT id FROM paiements WHERE id=? AND user_id=?');
    $s->execute([$id, $uid]);
    if (!$s->fetch()) jsonError('Paiement introuvable', 404);

    $fields = ['date_paiement','mode_paiement','statut','montant_loyer','montant_charges','notes'];
    $set = []; $vals = [];
    foreach ($fields as $f) {
        if (array_key_exists($f, $body)) {
            $set[] = "`$f` = ?";
            $vals[] = $f === 'notes' ? clean($body[$f]) : $body[$f];
        }
    }
    // Recalcul total si montants modifiés
    if (array_key_exists('montant_loyer', $body) || array_key_exists('montant_charges', $body)) {
        $s2 = $pdo->prepare('SELECT montant_loyer, montant_charges FROM paiements WHERE id=?');
        $s2->execute([$id]);
        $cur = $s2->fetch();
        $ml  = array_key_exists('montant_loyer', $body)  ? (float)$body['montant_loyer']  : (float)$cur['montant_loyer'];
        $mc  = array_key_exists('montant_charges', $body) ? (float)$body['montant_charges'] : (float)$cur['montant_charges'];
        $set[] = '`montant_total` = ?';
        $vals[] = $ml + $mc;
    }
    if (!empty($set)) {
        $vals[] = $id;
        $pdo->prepare('UPDATE paiements SET ' . implode(',', $set) . ' WHERE id=?')->execute($vals);
    }
    jsonSuccess(null, 'Paiement mis à jour');
}

if ($method === 'DELETE' && $id) {
    $pdo->prepare('DELETE FROM paiements WHERE id=? AND user_id=?')->execute([$id, $uid]);
    jsonSuccess(null, 'Paiement supprimé');
}

jsonError('Action non reconnue', 405);
