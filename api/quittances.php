<?php
// ============================================================
//  ProprioPilot — Quittances Controller (PDF via TCPDF)
//  TCPDF à installer dans : backend/lib/tcpdf/
//  Télécharger sur : https://tcpdf.org/
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$method  = $GLOBALS['request_method'];
$params  = $GLOBALS['route_params'];
$body    = getJsonBody();

// POST /quittances/generate
if ($method === 'POST') {
    $required = ['paiement_id'];
    foreach ($required as $f) if (!isset($body[$f])) jsonError("Champ requis : $f");

    $pid = (int)$body['paiement_id'];

    // Récupérer toutes les infos
    $s = $pdo->prepare('
        SELECT p.*,
               ba.loyer_hc, ba.charges AS bail_charges, ba.type_bail, ba.depot_garantie,
               bi.nom AS bien_nom, bi.adresse AS bien_adresse, bi.cp AS bien_cp, bi.ville AS bien_ville, bi.surface, bi.nb_pieces,
               l.nom AS loc_nom, l.prenom AS loc_prenom,
               u.nom AS bailleur_nom, u.prenom AS bailleur_prenom, u.adresse AS bailleur_adresse, u.cp AS bailleur_cp, u.ville AS bailleur_ville
        FROM paiements p
        JOIN baux ba ON ba.id = p.bail_id
        JOIN biens bi ON bi.id = ba.bien_id
        JOIN locataires l ON l.id = ba.locataire_id
        JOIN users u ON u.id = p.user_id
        WHERE p.id = ? AND p.user_id = ?
    ');
    $s->execute([$pid, $uid]);
    $data = $s->fetch();
    if (!$data) jsonError('Paiement introuvable', 404);

    // Numéro quittance
    $numero = sprintf('Q-%d-%02d-%04d', $data['annee'], $data['mois'], $pid);
    $mois_noms = ['','Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
    $mois_label = $mois_noms[(int)$data['mois']] . ' ' . $data['annee'];

    // Générer HTML pour la quittance
    $html = genererQuittanceHTML($data, $numero, $mois_label);

    // Chemin de sortie
    $uploadDir = UPLOAD_DIR . '/quittances/' . $uid;
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
    $filename  = "quittance_{$data['loc_nom']}_{$data['mois']}_{$data['annee']}.pdf";
    $filepath  = $uploadDir . '/' . $filename;
    $publicUrl = APP_URL . '/api/quittances/' . $pid;

    // Utilisation TCPDF si disponible, sinon HTML brut
    $tcpdfPath = __DIR__ . '/../lib/tcpdf/tcpdf.php';
    if (file_exists($tcpdfPath)) {
        require_once $tcpdfPath;
        genererPdfTCPDF($html, $filepath, $numero);
    } else {
        // Fallback : générer le HTML dans un fichier .html (lisible par navigateur)
        file_put_contents(str_replace('.pdf', '.html', $filepath), wrapHtml($html));
        $filename  = str_replace('.pdf', '.html', $filename);
        $publicUrl = str_replace('.pdf', '.html', $publicUrl);
    }

    // Mettre à jour le paiement
    $pdo->prepare('UPDATE paiements SET quittance_generee=1, quittance_numero=? WHERE id=?')->execute([$numero, $pid]);

    // Enregistrer en documents
    $pdo->prepare('
        INSERT INTO documents (user_id, bail_id, locataire_id, type, nom, fichier)
        SELECT user_id, bail_id, ?, "quittance", ?, ? FROM paiements WHERE id=?
    ')->execute([$data['loc_nom'] . ' ' . $data['loc_prenom'], 'Quittance ' . $mois_label, $filepath, $pid]);

    jsonSuccess([
        'numero'   => $numero,
        'filename' => $filename,
        'url'      => $publicUrl,
    ], 'Quittance générée');
}

// GET /quittances/{id} — télécharger
if ($method === 'GET' && isset($params['id'])) {
    $pid = (int)$params['id'];
    $s   = $pdo->prepare('SELECT quittance_numero FROM paiements WHERE id=? AND user_id=?');
    $s->execute([$pid, $uid]);
    $p = $s->fetch();
    if (!$p || !$p['quittance_numero']) jsonError('Quittance non trouvée', 404);

    $filepath = UPLOAD_DIR . '/quittances/' . $uid . '/quittance_' . $pid . '.pdf';
    if (!file_exists($filepath)) jsonError('Fichier introuvable', 404);

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . basename($filepath) . '"');
    readfile($filepath);
    exit;
}

// ── Génération HTML quittance ────────────────────────────────
function genererQuittanceHTML(array $d, string $numero, string $moisLabel): string {
    $total     = (float)$d['montant_loyer'] + (float)$d['montant_charges'];
    $dateEmis  = date('d/m/Y');
    $bailleur  = htmlspecialchars($d['bailleur_prenom'] . ' ' . $d['bailleur_nom']);
    $locataire = htmlspecialchars($d['loc_prenom'] . ' ' . $d['loc_nom']);
    $bien      = htmlspecialchars($d['bien_adresse'] . ', ' . $d['bien_cp'] . ' ' . $d['bien_ville']);
    $datePaie  = $d['date_paiement'] ? date('d/m/Y', strtotime($d['date_paiement'])) : '—';
    $mode      = ucfirst(str_replace('_', ' ', $d['mode_paiement'] ?? 'virement'));

    return <<<HTML
<style>
  body{font-family:Arial,sans-serif;color:#2C2C2A;margin:0;padding:0}
  .header{background:#0F6E56;color:white;padding:24px 40px;text-align:center}
  .header h1{margin:0;font-size:22px;letter-spacing:1px}
  .header p{margin:6px 0 0;font-size:13px;color:#9FE1CB}
  .num-band{background:#E1F5EE;padding:8px 40px;display:flex;justify-content:space-between;font-size:12px;color:#0F6E56;border-bottom:1px solid #5DCAA5}
  .section{display:flex;gap:20px;padding:20px 40px;border-bottom:1px solid #F1EFE8}
  .box{flex:1;background:#F1EFE8;border-radius:6px;padding:14px 16px}
  .box h3{margin:0 0 8px;font-size:10px;color:#0F6E56;text-transform:uppercase;letter-spacing:.5px}
  .box p{margin:0;font-size:12px;line-height:1.7}
  table.loyer{width:100%;border-collapse:collapse;margin:0}
  table.loyer th{background:#0F6E56;color:white;padding:8px 16px;font-size:11px;text-align:left}
  table.loyer td{padding:8px 16px;font-size:12px;border-bottom:1px solid #F1EFE8}
  table.loyer tr:nth-child(even) td{background:#E1F5EE}
  .total-row td{background:#0F6E56!important;color:white;font-weight:bold;font-size:14px}
  .mention{margin:16px 40px;padding:14px;background:#E1F5EE;border:1px solid #5DCAA5;border-radius:6px;font-size:11px;color:#0F6E56;line-height:1.7}
  .sig{padding:20px 40px;display:flex;justify-content:space-between;align-items:flex-end}
  .sig-box{border:1px solid #D3D1C7;border-radius:4px;width:200px;height:60px;display:flex;align-items:center;justify-content:center;font-size:11px;color:#888}
  .footer{background:#0F6E56;color:#9FE1CB;text-align:center;padding:8px;font-size:10px}
  .table-wrap{padding:0 40px}
</style>

<div class="header">
  <h1>QUITTANCE DE LOYER</h1>
  <p>Période : $moisLabel</p>
</div>
<div class="num-band">
  <span>N° $numero</span>
  <span>Émise le $dateEmis</span>
</div>

<div class="section">
  <div class="box">
    <h3>Bailleur</h3>
    <p><strong>$bailleur</strong><br>
       {$d['bailleur_adresse']}<br>
       {$d['bailleur_cp']} {$d['bailleur_ville']}</p>
  </div>
  <div class="box">
    <h3>Locataire(s)</h3>
    <p><strong>$locataire</strong><br>
       {$d['bien_adresse']}<br>
       {$d['bien_cp']} {$d['bien_ville']}</p>
  </div>
</div>

<div style="padding:12px 40px 0;font-size:11px;color:#5F5E5A">
  <strong>Bien loué :</strong> $bien — {$d['bien_surface']} m² — {$d['nb_pieces']} pièces
</div>

<div class="table-wrap" style="margin-top:16px">
<table class="loyer">
  <thead><tr><th>Désignation</th><th>Période</th><th>Montant</th><th>Payé le</th><th>Mode</th></tr></thead>
  <tbody>
    <tr><td>Loyer hors charges</td><td>01/{$d['mois']}/{$d['annee']} – {$data['dernier_jour']}/{$d['mois']}/{$d['annee']}</td><td>{$d['montant_loyer']} €</td><td>$datePaie</td><td>$mode</td></tr>
    <tr><td>Charges récupérables</td><td></td><td>{$d['montant_charges']} €</td><td></td><td></td></tr>
    <tr class="total-row"><td colspan="2"><strong>Total encaissé</strong></td><td colspan="3"><strong>$total €</strong></td></tr>
  </tbody>
</table>
</div>

<div class="mention">
  Je soussigné(e), <strong>$bailleur</strong>, bailleur du logement désigné ci-dessus, déclare avoir reçu de
  <strong>$locataire</strong> la somme de <strong>$total €</strong> au titre du loyer et des charges
  du mois de <strong>$moisLabel</strong>, et lui en donne quittance, sous réserve de tous mes droits.
</div>

<div class="sig">
  <div><p style="font-size:11px;color:#5F5E5A;margin:0 0 6px">Fait à {$d['bailleur_ville']}, le $dateEmis</p>
       <p style="font-size:12px;font-weight:bold;margin:0">$bailleur</p></div>
  <div class="sig-box">Signature du bailleur</div>
</div>
<div class="footer">ProprioPilot — Quittance conforme loi ALUR n°2014-366</div>
HTML;
}

function wrapHtml(string $body): string {
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Quittance</title></head><body>' . $body . '</body></html>';
}

function genererPdfTCPDF(string $html, string $filepath, string $titre): void {
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
    $pdf->SetCreator('ProprioPilot');
    $pdf->SetTitle($titre);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(0, 0, 0);
    $pdf->AddPage();
    $pdf->writeHTML($html, true, false, true, false, '');
    $pdf->Output($filepath, 'F');
}

jsonError('Action quittance inconnue', 404);
