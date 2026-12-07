<?php
declare(strict_types=1);
// Compatibilité avec les anciennes pages en cache : pas de nouveau paiement intégré.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
echo json_encode(['paypal'=>false,'stancer'=>false]);
