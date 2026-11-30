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
    $shared='/home/sc1leja3715/public_html/lepotager.org/paiement/includes/';
    require_once $shared.'checkout-policy.php';
    $provider=(string)($_POST['payment_provider']??(lpw_stancer_new_checkout_allowed()?'stancer':'paypal'));
    if($provider==='stancer'&&!lpw_stancer_new_checkout_allowed())throw new DomainException('Les nouveaux règlements Stancer sont suspendus. Utilisez PayPal.');
    if(!in_array($provider,['stancer','paypal'],true))throw new InvalidArgumentException('Moyen de paiement inconnu.');
    $shared='/home/sc1leja3715/public_html/lepotager.org/paiement/includes/';
    require_once $shared.'stancer-tracker.php';
    require_once $shared.'product-paypal.php';
    if($provider==='paypal'&&!lpw_product_paypal_enabled('vevak'))throw new DomainException('PayPal indisponible pour le moment.');
    // One active contribution per browser while the two-provider choice is enabled.
    // Unknown states never release a previous attempt or create a replacement.
    $open=$_SESSION['contribution_open']??null;
    if(is_string($open)&&preg_match('/^[a-f0-9]{48}$/D',$open)){
        $previous=lpw_stancer_tracker()->get('vevak',$open);
        if(!is_array($previous))throw new RuntimeException('Vérification de la contribution précédente nécessaire.');
        $finished=false;
        if(($previous['provider']??'stancer')==='paypal'){
            $v=lpw_product_paypal()->receipt('vevak',$open,(int)$previous['amount_cents']);
            $finished=($v['paid']??false)===true||($v['status']??'')==='VOIDED';
        }elseif(!empty($previous['payment_intent_id'])){
            $v=contribution_request('GET','/payment_intents/'.rawurlencode((string)$previous['payment_intent_id']));
            if(($v['id']??null)===$previous['payment_intent_id']&&($v['order_id']??null)===$previous['order_id']
                &&(int)($v['amount']??0)===(int)$previous['amount_cents']&&strtolower((string)($v['currency']??''))==='eur'){
                $remote=null;
                if(preg_match('/^paym_[A-Za-z0-9]{24}$/D',(string)($v['payment']??''))){
                    $remote=contribution_request('GET','/payments/'.rawurlencode($v['payment']));
                    if(($remote['id']??null)!==$v['payment']||($remote['payment_intent']??null)!==$v['id']||(int)($remote['amount']??0)!==(int)$previous['amount_cents'])throw new RuntimeException('Contribution mismatch');
                }
                $status=strtolower((string)($remote['status']??$v['status']??''));
                $finished=in_array($status,['captured','paid','canceled','cancelled','refused','failed','expired'],true);
            }
        }
        if(!$finished){
            session_write_close();
            header('Location: /soutenir/retour.php?state='.rawurlencode($open),true,303);exit;
        }
        unset($_SESSION['contribution_open']);
    }
    $state = bin2hex(random_bytes(24));
    $returnUrl = CONTRIBUTION_RETURN_URL . '?state=' . rawurlencode($state);
    require_once '/home/sc1leja3715/public_html/lepotager.org/paiement/includes/stancer-tracker.php';
    $orderRef='VEVAK-' . gmdate('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $tracking=['order_id'=>$orderRef,'amount_cents'=>$cents,'created_at'=>time(),'lang'=>$lang,
        'provider'=>$provider,'environment'=>$provider==='paypal'?'live':(str_starts_with(contribution_config()['key'],'stest_')?'sandbox':'live'),'payment_intent_id'=>null];
    lpw_stancer_tracker()->save('vevak',$state,$tracking);
    if(lpw_product_paypal_enabled('vevak'))$_SESSION['contribution_open']=$state;
    session_write_close();
    if($provider==='paypal'){
        $order=lpw_product_paypal()->start('vevak',$state,$cents,$returnUrl);
        header('Location: '.$order['approval_url'],true,303);exit;
    }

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
