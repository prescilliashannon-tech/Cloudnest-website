<?php
// Inscription à la liste d'attente Cloudnest, avec double confirmation :
// 1. vérifie l'adresse, la case de consentement, la protection invisible et le reCAPTCHA ;
// 2. enregistre l'adresse « en attente » dans inscriptions/inscriptions.csv (dossier protégé) ;
// 3. envoie un e-mail avec un lien de confirmation (confirmation.php).

define('CLOUDNEST', true);
require __DIR__ . '/lib-inscriptions.php';

$config = cloudnest_config();
$wantsJson = isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false;

function repondre(bool $ok, string $message, bool $wantsJson, int $code = 200, string $etat = ''): void
{
    if ($wantsJson) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        $etat = $etat !== '' ? $etat : ($ok ? 'ok' : 'erreur');
        header('Location: index.html?inscription=' . $etat . '#cta', true, 303);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: index.html', true, 303);
    exit;
}

$email = trim((string)($_POST['email'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    repondre(false, "Merci d'indiquer une adresse e-mail valide.", $wantsJson, 422);
}
if (($_POST['consent'] ?? '') !== '1') {
    repondre(false, "Merci de cocher la case pour accepter de recevoir nos e-mails.", $wantsJson, 422);
}

// Protection anti-robots invisible : champ piège rempli, ou formulaire envoyé en moins de 2 secondes.
// On fait comme si tout allait bien, sans rien enregistrer ni envoyer.
$piege = trim((string)($_POST['site_web'] ?? ''));
$t0 = (int)($_POST['t0'] ?? 0);
if ($piege !== '' || ($t0 > 0 && time() - $t0 < 2)) {
    repondre(true, "Merci ! Un e-mail de confirmation vient de vous être envoyé. Cliquez sur le lien qu’il contient pour valider votre inscription (pensez à regarder vos spams). ☁", $wantsJson, 200, 'envoye');
}

// Vérification reCAPTCHA à l'inscription (si la clé secrète est renseignée dans config.php).
// Le lien de confirmation reçu par e-mail, lui, ne demande rien.
$secret = $config['recaptcha_secret'];
if ($secret !== '') {
    $token = (string)($_POST['g-recaptcha-response'] ?? '');
    if ($token === '') {
        repondre(false, "Merci de cocher la case « Je ne suis pas un robot ».", $wantsJson, 422);
    }
    $context = stream_context_create(['http' => [
        'method'  => 'POST',
        'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
        'content' => http_build_query([
            'secret'   => $secret,
            'response' => $token,
            'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ]),
        'timeout' => 10,
    ]]);
    $raw = @file_get_contents('https://www.google.com/recaptcha/api/siteverify', false, $context);
    $check = $raw ? json_decode($raw, true) : null;
    if (empty($check['success'])) {
        repondre(false, "La vérification anti-robot a échoué. Merci de réessayer.", $wantsJson, 422);
    }
}

$messageEnvoye = "Merci ! Un e-mail de confirmation vient de vous être envoyé. Cliquez sur le lien qu’il contient pour valider votre inscription (pensez à regarder vos spams). ☁";

[$fh, $lignes] = inscriptions_ouvrir();
if (!$fh) {
    repondre(false, "L'inscription n'a pas pu être enregistrée. Merci de réessayer.", $wantsJson, 500);
}

$index = null;
foreach ($lignes as $i => $l) {
    if (strcasecmp($l['email'], $email) === 0) {
        $index = $i;
        break;
    }
}

// Déjà confirmée : on ne renvoie rien, même message (on ne révèle pas qui est inscrit).
if ($index !== null && $lignes[$index]['statut'] === 'confirmé') {
    inscriptions_fermer($fh);
    repondre(true, $messageEnvoye, $wantsJson, 200, 'envoye');
}

$jeton = bin2hex(random_bytes(16));
$maintenant = date('Y-m-d H:i:s');

if ($index === null) {
    $lignes[] = [
        'date_inscription'  => $maintenant,
        'email'             => $email,
        'consentement'      => 'oui (case cochée + confirmation e-mail)',
        'statut'            => 'en attente',
        'date_confirmation' => '',
        'jeton'             => $jeton,
        'date_jeton'        => $maintenant,
    ];
} else {
    // Toujours en attente : nouveau lien (l'ancien ne marche plus).
    $lignes[$index]['jeton'] = $jeton;
    $lignes[$index]['date_jeton'] = $maintenant;
}

inscriptions_enregistrer($fh, $lignes);
inscriptions_fermer($fh);

if (!envoyer_email_confirmation($config, $email, $jeton)) {
    repondre(false, "L'e-mail de confirmation n'a pas pu être envoyé. Merci de réessayer dans un instant.", $wantsJson, 500);
}

repondre(true, $messageEnvoye, $wantsJson, 200, 'envoye');
