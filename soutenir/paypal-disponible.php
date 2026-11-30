<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
$available=false;$stancer=false;
try{require_once '/home/sc1leja3715/public_html/lepotager.org/paiement/includes/product-paypal.php';require_once '/home/sc1leja3715/public_html/lepotager.org/paiement/includes/checkout-policy.php';$available=lpw_product_paypal_enabled('vevak');$stancer=lpw_stancer_new_checkout_allowed();}catch(Throwable $e){}
echo json_encode(['paypal'=>$available,'stancer'=>$stancer]);
