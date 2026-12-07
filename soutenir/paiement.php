<?php
declare(strict_types=1);
// Ancien formulaire : aucune nouvelle commande ; les retours historiques restent disponibles.
define('CONTRIBUTION_SESSION_NAME', 'vevak_contribution');
define('CONTRIBUTION_SITE_ID', 'VeVak');
define('CONTRIBUTION_SITE_LABEL', 'VeVak');
define('CONTRIBUTION_SITE_HOST', 'vevak.lepotager.org');
define('CONTRIBUTION_RETURN_URL', 'https://vevak.lepotager.org/soutenir/retour.php');
require __DIR__ . '/stancer-contribution.php';
contribution_start_session();
contribution_headers();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Méthode non autorisée.');
}
if (!contribution_same_origin()) { http_response_code(403); exit('Origine du formulaire invalide.'); }
$open = $_SESSION['contribution_open'] ?? null;
$destination = ($_POST['lang'] ?? '') === 'en' ? '/en/support/' : '/soutenir/';
if (is_string($open) && preg_match('/^[a-f0-9]{48}$/D', $open)) {
    $destination = '/soutenir/retour.php?state=' . rawurlencode($open);
}
session_write_close();
header('Location: ' . $destination, true, 303);
exit;
