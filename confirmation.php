<?php
// Lien reçu par e-mail : confirme l'inscription correspondant au jeton,
// puis renvoie vers le site avec un message.

define('CLOUDNEST', true);
require __DIR__ . '/lib-inscriptions.php';

$config = cloudnest_config();

function retour(string $etat): void
{
    header('Location: index.html?inscription=' . $etat . '#cta', true, 303);
    exit;
}

$jeton = (string)($_GET['t'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $jeton)) {
    retour('lien-invalide');
}

[$fh, $lignes] = inscriptions_ouvrir();
if (!$fh) {
    retour('erreur');
}

$trouve = null;
foreach ($lignes as $i => $l) {
    if ($l['jeton'] !== '' && hash_equals($l['jeton'], $jeton)) {
        $trouve = $i;
        break;
    }
}

if ($trouve === null) {
    inscriptions_fermer($fh);
    retour('lien-invalide');
}

$ligne = $lignes[$trouve];

// Lien déjà utilisé : l'inscription est confirmée, on le redit simplement.
if ($ligne['statut'] === 'confirmé') {
    inscriptions_fermer($fh);
    retour('confirmee');
}

$age = time() - (int)strtotime($ligne['date_jeton']);
if ($age > JETON_VALIDITE_JOURS * 86400) {
    inscriptions_fermer($fh);
    retour('lien-expire');
}

$lignes[$trouve]['statut'] = 'confirmé';
$lignes[$trouve]['date_confirmation'] = date('Y-m-d H:i:s');
inscriptions_enregistrer($fh, $lignes);
inscriptions_fermer($fh);

// Notification facultative à la fondatrice
$notify = $config['notify_email'];
if ($notify !== '') {
    envoyer_email($config, $notify, '=?UTF-8?B?' . base64_encode('Nouvelle inscription confirmée Cloudnest') . '?=',
        '<p>Inscription confirmée à la liste d’attente&nbsp;: ' . htmlspecialchars($ligne['email'], ENT_QUOTES, 'UTF-8') . '</p>');
}

retour('confirmee');
