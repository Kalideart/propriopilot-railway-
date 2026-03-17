<?php
// ============================================================
//  ProprioPilot — Documents Controller
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$method  = $GLOBALS['request_method'];
$params  = $GLOBALS['route_params'];
$id      = isset($params['id']) ? (int)$params['id'] : null;

if ($method === 'GET') {
    $stmt = $pdo->prepare('
        SELECT d.*, bi.nom AS bien_nom, CONCAT(l.prenom," ",l.nom) AS locataire_nom
        FROM documents d
        LEFT JOIN biens bi ON bi.id = d.bien_id
        LEFT JOIN locataires l ON l.id = d.locataire_id
        WHERE d.user_id = ?
        ORDER BY d.created_at DESC
    ');
    $stmt->execute([$uid]);
    jsonSuccess($stmt->fetchAll());
}

if ($method === 'POST') {
    if (empty($_FILES['fichier'])) jsonError('Aucun fichier envoyé');
    $file   = $_FILES['fichier'];
    $maxMb  = UPLOAD_MAX_MB * 1024 * 1024;
    if ($file['size'] > $maxMb) jsonError('Fichier trop volumineux (' . UPLOAD_MAX_MB . ' Mo max)');

    $allowed = ['application/pdf','image/jpeg','image/png','image/gif'];
    $mime    = mime_content_type($file['tmp_name']);
    if (!in_array($mime, $allowed)) jsonError('Format non autorisé (PDF, JPEG, PNG uniquement)');

    $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
    $saveName = uniqid('doc_', true) . '.' . $ext;
    $dir      = UPLOAD_DIR . '/' . $uid;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $dest = $dir . '/' . $saveName;

    if (!move_uploaded_file($file['tmp_name'], $dest)) jsonError('Erreur lors de la sauvegarde');

    $stmt = $pdo->prepare('
        INSERT INTO documents (user_id, bien_id, bail_id, locataire_id, type, nom, fichier, taille, mime_type, notes)
        VALUES (?,?,?,?,?,?,?,?,?,?)
    ');
    $stmt->execute([
        $uid,
        $_POST['bien_id']      ?? null,
        $_POST['bail_id']      ?? null,
        $_POST['locataire_id'] ?? null,
        $_POST['type']         ?? 'autre',
        clean($file['name']),
        $dest,
        $file['size'],
        $mime,
        clean($_POST['notes'] ?? ''),
    ]);
    jsonSuccess(['id' => $pdo->lastInsertId(), 'nom' => $file['name']], 'Document uploadé');
}

if ($method === 'DELETE' && $id) {
    $s = $pdo->prepare('SELECT fichier FROM documents WHERE id=? AND user_id=?');
    $s->execute([$id, $uid]);
    $doc = $s->fetch();
    if (!$doc) jsonError('Document introuvable', 404);
    if (file_exists($doc['fichier'])) unlink($doc['fichier']);
    $pdo->prepare('DELETE FROM documents WHERE id=? AND user_id=?')->execute([$id, $uid]);
    jsonSuccess(null, 'Document supprimé');
}

jsonError('Action documents inconnue', 405);
