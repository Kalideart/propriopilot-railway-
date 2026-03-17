<?php
// ============================================================
//  ProprioPilot — Dashboard Controller
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$mois    = (int)date('m');
$annee   = (int)date('Y');

// 1. Biens
$s = $pdo->prepare('SELECT COUNT(*) AS total, SUM(statut="loue") AS loues, SUM(statut="vacant") AS vacants FROM biens WHERE user_id=?');
$s->execute([$uid]);
$biens = $s->fetch();

// 2. Loyers du mois
$s = $pdo->prepare('SELECT SUM(montant_total) AS encaisse, COUNT(*) AS nb, SUM(statut="en_attente") AS en_attente, SUM(statut="impaye") AS impayes FROM paiements WHERE user_id=? AND mois=? AND annee=?');
$s->execute([$uid, $mois, $annee]);
$paiements_mois = $s->fetch();

// 3. Charges du mois
$s = $pdo->prepare('SELECT SUM(montant) AS total FROM charges WHERE user_id=? AND MONTH(date_charge)=? AND YEAR(date_charge)=?');
$s->execute([$uid, $mois, $annee]);
$charges_mois = $s->fetch();

// 4. Loyers encaissés 12 derniers mois (courbe)
$s = $pdo->prepare('
    SELECT mois, annee, SUM(montant_total) AS total, SUM(statut="paye") AS payes, COUNT(*) AS nb
    FROM paiements
    WHERE user_id=? AND (annee=? OR (annee=? AND mois<=?))
    GROUP BY annee, mois
    ORDER BY annee, mois
    LIMIT 12
');
$s->execute([$uid, $annee, $annee - 1, $mois]);
$evolution = $s->fetchAll();

// 5. Alertes actives
$s = $pdo->prepare('SELECT * FROM alertes WHERE user_id=? AND lue=0 ORDER BY date_echeance ASC LIMIT 10');
$s->execute([$uid]);
$alertes = $s->fetchAll();

// 6. Génération automatique d'alertes intelligentes
$alertes_auto = [];

// Baux avec préavis
$s = $pdo->prepare("SELECT ba.id, ba.preavis_date, bi.nom AS bien_nom, CONCAT(l.prenom,' ',l.nom) AS locataire FROM baux ba JOIN biens bi ON bi.id=ba.bien_id JOIN locataires l ON l.id=ba.locataire_id WHERE ba.user_id=? AND ba.preavis_date IS NOT NULL AND ba.statut='actif'");
$s->execute([$uid]);
foreach ($s->fetchAll() as $b) {
    $alertes_auto[] = ['type' => 'fin_bail', 'titre' => "Préavis — {$b['locataire']}", 'message' => "Départ prévu : {$b['preavis_date']}", 'date_echeance' => $b['preavis_date'], 'urgence' => 'haute'];
}

// Loyers en attente
$s = $pdo->prepare("SELECT p.id, bi.nom AS bien_nom, CONCAT(l.prenom,' ',l.nom) AS locataire, p.montant_total FROM paiements p JOIN baux ba ON ba.id=p.bail_id JOIN biens bi ON bi.id=ba.bien_id JOIN locataires l ON l.id=ba.locataire_id WHERE p.user_id=? AND p.statut='en_attente' AND p.mois=? AND p.annee=?");
$s->execute([$uid, $mois, $annee]);
foreach ($s->fetchAll() as $p) {
    $alertes_auto[] = ['type' => 'loyer_impaye', 'titre' => "Loyer en attente — {$p['locataire']}", 'message' => "{$p['bien_nom']} · {$p['montant_total']} €", 'date_echeance' => date('Y-m-d'), 'urgence' => 'normale'];
}

// 7. Taux d'occupation
$taux_occupation = $biens['total'] > 0 ? round(($biens['loues'] / $biens['total']) * 100) : 0;

// 8. Net du mois
$revenus = (float)($paiements_mois['encaisse'] ?? 0);
$depenses = (float)($charges_mois['total'] ?? 0);

jsonSuccess([
    'biens'           => $biens,
    'paiements_mois'  => $paiements_mois,
    'charges_mois'    => $charges_mois,
    'evolution'       => $evolution,
    'alertes'         => array_merge($alertes, $alertes_auto),
    'taux_occupation' => $taux_occupation,
    'net_mois'        => $revenus - $depenses,
    'revenus_mois'    => $revenus,
    'depenses_mois'   => $depenses,
    'mois_courant'    => ['mois' => $mois, 'annee' => $annee],
]);
