<?php
declare(strict_types=1);

define('CONTRIBUTION_SESSION_NAME', 'vevak_contribution');
define('CONTRIBUTION_SITE_ID', 'VeVak');
define('CONTRIBUTION_SITE_LABEL', 'VeVak');
define('CONTRIBUTION_SITE_HOST', 'vevak.lepotager.org');
define('CONTRIBUTION_RETURN_URL', 'https://vevak.lepotager.org/soutenir/retour.php');
require __DIR__ . '/stancer-contribution.php';

contribution_start_session();
contribution_headers();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Méthode non autorisée.');
}

$lang = (($_POST['lang'] ?? '') === 'en') ? 'en' : 'fr';
try {
    if (!contribution_same_origin()) throw new InvalidArgumentException('Origine du formulaire invalide.');
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        header('Location: ' . ($lang === 'en' ? '/en/support/' : '/soutenir/'), true, 303);
        exit;
    }
    $last = (int)($_SESSION['contribution_last_attempt'] ?? 0);
    if ($last > 0 && time() - $last < 8) throw new InvalidArgumentException('Patiente quelques secondes avant de réessayer.');
    $_SESSION['contribution_last_attempt'] = time();

    $rawAmount = isset($_POST['amount']) && $_POST['amount'] !== '' ? $_POST['amount'] : ($_POST['custom_amount'] ?? '');
    $cents = contribution_amount_to_cents($rawAmount);
    $state = bin2hex(random_bytes(24));
    $returnUrl = CONTRIBUTION_RETURN_URL . '?state=' . rawurlencode($state);
    require_once '/home/sc1leja3715/public_html/lepotager.org/paiement/includes/stancer-tracker.php';
    $orderRef='VEVAK-' . gmdate('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $tracking=['order_id'=>$orderRef,'amount_cents'=>$cents,'created_at'=>time(),'lang'=>$lang,
        'environment'=>str_starts_with(contribution_config()['key'],'stest_')?'sandbox':'live','payment_intent_id'=>null];
    lpw_stancer_tracker()->save('vevak',$state,$tracking);
    session_write_close();

    $intent = contribution_request('POST', '/payment_intents/', [
        'amount' => $cents,
        'currency' => 'eur',
        'description' => 'Contribution libre VeVak — Le Potager du Web',
        'order_id' => $orderRef,
        'methods_allowed' => ['card'],
        'threeds' => 'required',
        'capture' => true,
        'return_url' => $returnUrl,
    ]);
    $id = (string)($intent['id'] ?? '');
    $url = (string)($intent['url'] ?? '');
    if (!preg_match('/^pi_[A-Za-z0-9]{24}$/', $id)
        || !filter_var($url, FILTER_VALIDATE_URL)
        || parse_url($url, PHP_URL_SCHEME) !== 'https'
        || parse_url($url, PHP_URL_HOST) !== 'payment.stancer.com') {
        throw new RuntimeException('Réponse de paiement invalide.');
    }

    $tracking['payment_intent_id']=$id;$tracking['payment_url']=$url;
    lpw_stancer_tracker()->save('vevak',$state,$tracking);
    contribution_start_session();
    foreach (($_SESSION['contribution_records'] ?? []) as $key => $record) {
        if ((int)($record['created_at'] ?? 0) < time() - 86400) unset($_SESSION['contribution_records'][$key]);
    }
    $_SESSION['contribution_records'][$state] = [
        'payment_intent_id' => $id,
        'order_id' => $orderRef,
        'amount_cents' => $cents,
        'created_at' => time(),
        'lang' => $lang,
    ];
    session_write_close();
    header('Location: ' . $url, true, 303);
    exit;
} catch (Throwable $e) {
    error_log('[VeVak contribution] ' . $e->getMessage());
    contribution_start_session();
    $_SESSION['contribution_error'] = ['lang'=>$lang, 'message'=>$lang === 'en' ? 'The contribution could not be confirmed. Please check before trying again.' : 'La contribution n’a pas pu être confirmée. Vérifie avant de réessayer.'];
    session_write_close();
    header('Location: /soutenir/retour.php?error=1', true, 303);
    exit;
}
