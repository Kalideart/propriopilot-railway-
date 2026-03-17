<?php
// ============================================================
//  ProprioPilot — Finances Controller
// ============================================================
$payload = requireAuth();
$uid     = $payload['user_id'];
$pdo     = getPDO();
$annee   = (int)($_GET['annee'] ?? date('Y'));

// Revenus par mois sur l'année
$s = $pdo->prepare('
    SELECT mois, SUM(montant_total) AS revenus, SUM(statut="paye") AS nb_payes, COUNT(*) AS nb_total
    FROM paiements WHERE user_id=? AND annee=?
    GROUP BY mois ORDER BY mois
');
$s->execute([$uid, $annee]);
$revenus_par_mois = $s->fetchAll();

// Charges par mois
$s = $pdo->prepare('
    SELECT MONTH(date_charge) AS mois, categorie, SUM(montant) AS total
    FROM charges WHERE user_id=? AND YEAR(date_charge)=?
    GROUP BY MONTH(date_charge), categorie ORDER BY mois
');
$s->execute([$uid, $annee]);
$charges_par_mois = $s->fetchAll();

// Charges par catégorie (annuel)
$s = $pdo->prepare('
    SELECT categorie, SUM(montant) AS total, COUNT(*) AS nb
    FROM charges WHERE user_id=? AND YEAR(date_charge)=?
    GROUP BY categorie ORDER BY total DESC
');
$s->execute([$uid, $annee]);
$charges_par_categorie = $s->fetchAll();

// Total annuels
$s = $pdo->prepare('SELECT SUM(montant_total) AS total FROM paiements WHERE user_id=? AND annee=? AND statut="paye"');
$s->execute([$uid, $annee]);
$total_revenus = (float)$s->fetchColumn();

$s = $pdo->prepare('SELECT SUM(montant) AS total FROM charges WHERE user_id=? AND YEAR(date_charge)=?');
$s->execute([$uid, $annee]);
$total_charges = (float)$s->fetchColumn();

// Rendement par bien
$s = $pdo->prepare('
    SELECT bi.id, bi.nom, bi.valeur_achat, bi.surface,
           SUM(p.montant_total) AS revenus_annuels,
           SUM(c.montant) AS charges_annuelles
    FROM biens bi
    LEFT JOIN baux ba ON ba.bien_id = bi.id
    LEFT JOIN paiements p ON p.bail_id = ba.id AND p.annee = ? AND p.statut = "paye"
    LEFT JOIN charges c ON c.bien_id = bi.id AND YEAR(c.date_charge) = ?
    WHERE bi.user_id = ?
    GROUP BY bi.id
');
$s->execute([$annee, $annee, $uid]);
$rendement_biens = array_map(function($b) {
    $rev = (float)$b['revenus_annuels'];
    $val = (float)$b['valeur_achat'];
    $b['rendement_brut'] = $val > 0 ? round(($rev / $val) * 100, 2) : null;
    return $b;
}, $s->fetchAll());

// Projection IRL (indice fictif pour exemple, à brancher sur une API)
// IRL T4 2025 : 143.06 (exemple)
$irl_actuel = 143.06;

jsonSuccess([
    'annee'                 => $annee,
    'total_revenus'         => $total_revenus,
    'total_charges'         => $total_charges,
    'net_annuel'            => $total_revenus - $total_charges,
    'revenus_par_mois'      => $revenus_par_mois,
    'charges_par_mois'      => $charges_par_mois,
    'charges_par_categorie' => $charges_par_categorie,
    'rendement_biens'       => $rendement_biens,
    'irl_actuel'            => $irl_actuel,
]);
