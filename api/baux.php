<?php
// ============================================================
//  ProprioPilot — Baux Controller
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$method  = $GLOBALS['request_method'];
$params  = $GLOBALS['route_params'];
$body    = getJsonBody();
$id      = isset($params['id']) ? (int)$params['id'] : null;

function getBailOrDie(PDO $pdo, int $id, int $uid): array {
    $s = $pdo->prepare('SELECT * FROM baux WHERE id=? AND user_id=?');
    $s->execute([$id, $uid]);
    $r = $s->fetch();
    if (!$r) jsonError('Bail introuvable', 404);
    return $r;
}

if ($method === 'GET' && !$id) {
    $statut = $_GET['statut'] ?? null;
    $sql = '
        SELECT ba.*, bi.nom AS bien_nom, bi.adresse AS bien_adresse, bi.ville AS bien_ville,
               l.nom AS locataire_nom, l.prenom AS locataire_prenom, l.email AS locataire_email, l.telephone AS locataire_tel
        FROM baux ba
        JOIN biens bi ON bi.id = ba.bien_id
        JOIN locataires l ON l.id = ba.locataire_id
        WHERE ba.user_id = ?
    ';
    $vals = [$uid];
    if ($statut) { $sql .= ' AND ba.statut = ?'; $vals[] = $statut; }
    $sql .= ' ORDER BY ba.date_debut DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($vals);
    jsonSuccess($stmt->fetchAll());
}

if ($method === 'GET' && $id) {
    $bail = getBailOrDie($pdo, $id, $uid);
    // Paiements associés (12 derniers mois)
    $s = $pdo->prepare('SELECT * FROM paiements WHERE bail_id=? ORDER BY annee DESC, mois DESC LIMIT 24');
    $s->execute([$id]);
    $bail['paiements'] = $s->fetchAll();
    jsonSuccess($bail);
}

if ($method === 'POST') {
    $required = ['bien_id','locataire_id','date_debut','loyer_hc','charges','depot_garantie'];
    foreach ($required as $f) if (!isset($body[$f])) jsonError("Champ requis : $f");

    // Vérifier que le bien appartient à l'user
    $sb = $pdo->prepare('SELECT id FROM biens WHERE id=? AND user_id=?');
    $sb->execute([$body['bien_id'], $uid]);
    if (!$sb->fetch()) jsonError('Bien introuvable', 404);

    $stmt = $pdo->prepare('
        INSERT INTO baux (bien_id,locataire_id,user_id,date_debut,date_fin,type_bail,loyer_hc,charges,depot_garantie,jour_echeance,indexation_irl,indice_irl_base,trimestre_irl,statut,notes)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ');
    $stmt->execute([
        (int)$body['bien_id'], (int)$body['locataire_id'], $uid,
        $body['date_debut'], $body['date_fin'] ?? null,
        $body['type_bail'] ?? 'vide',
        (float)$body['loyer_hc'], (float)$body['charges'], (float)$body['depot_garantie'],
        (int)($body['jour_echeance'] ?? 1),
        (int)($body['indexation_irl'] ?? 1),
        $body['indice_irl_base'] ?? null,
        $body['trimestre_irl'] ?? null,
        $body['statut'] ?? 'actif',
        clean($body['notes'] ?? ''),
    ]);
    $newId = $pdo->lastInsertId();

    // Mettre à jour le statut du bien
    $pdo->prepare('UPDATE biens SET statut="loue" WHERE id=?')->execute([$body['bien_id']]);

    // Générer les paiements des 3 prochains mois
    $mois = (int)date('m'); $annee = (int)date('Y');
    for ($i = 0; $i < 3; $i++) {
        $m = $mois + $i; $a = $annee;
        if ($m > 12) { $m -= 12; $a++; }
        $total = (float)$body['loyer_hc'] + (float)$body['charges'];
        $pdo->prepare('INSERT IGNORE INTO paiements (bail_id,user_id,mois,annee,montant_loyer,montant_charges,montant_total,statut) VALUES (?,?,?,?,?,?,?,"en_attente")')
            ->execute([$newId, $uid, $m, $a, (float)$body['loyer_hc'], (float)$body['charges'], $total]);
    }

    jsonSuccess(['id' => $newId], 'Bail créé');
}

if ($method === 'PUT' && $id) {
    getBailOrDie($pdo, $id, $uid);
    $fields = ['date_fin','loyer_hc','charges','depot_garantie','jour_echeance','indexation_irl','indice_irl_base','trimestre_irl','statut','preavis_date','preavis_motif','notes'];
    $set = []; $vals = [];
    foreach ($fields as $f) {
        if (array_key_exists($f, $body)) {
            $set[] = "`$f` = ?";
            $vals[] = in_array($f, ['preavis_motif','notes']) ? clean($body[$f]) : $body[$f];
        }
    }
    if (!empty($set)) {
        $vals[] = $id;
        $pdo->prepare('UPDATE baux SET ' . implode(',', $set) . ' WHERE id=?')->execute($vals);
    }
    // Si statut résilié, libérer le bien
    if (($body['statut'] ?? '') === 'resilie') {
        $bail = getBailOrDie($pdo, $id, $uid);
        $pdo->prepare('UPDATE biens SET statut="vacant" WHERE id=?')->execute([$bail['bien_id']]);
    }
    jsonSuccess(null, 'Bail mis à jour');
}

if ($method === 'DELETE' && $id) {
    getBailOrDie($pdo, $id, $uid);
    $pdo->prepare('DELETE FROM baux WHERE id=? AND user_id=?')->execute([$id, $uid]);
    jsonSuccess(null, 'Bail supprimé');
}

jsonError('Action non reconnue', 405);
