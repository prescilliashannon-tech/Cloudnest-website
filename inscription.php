<?php
// Inscription à la liste d'attente Cloudnest.
// Vérifie le reCAPTCHA, puis enregistre l'e-mail dans inscriptions/inscriptions.csv
// (dossier protégé : il n'est pas accessible depuis le navigateur).

$config = require __DIR__ . '/config.php';

$wantsJson = isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false;

function repondre(bool $ok, string $message, bool $wantsJson, int $code = 200): void
{
    if ($wantsJson) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: index.html?inscription=' . ($ok ? 'ok' : 'erreur') . '#cta', true, 303);
    }
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: index.html', true, 303);
    exit;
}

$email = trim((string)($_POST['email'] ?? ''));
$consent = ($_POST['consent'] ?? '') === '1';

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    repondre(false, "Merci d'indiquer une adresse e-mail valide.", $wantsJson, 422);
}
if (!$consent) {
    repondre(false, "Merci de cocher la case de consentement.", $wantsJson, 422);
}

// Vérification reCAPTCHA (si la clé secrète est renseignée dans config.php)
$secret = $config['recaptcha_secret'] ?? '';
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

// Enregistrement
$dir = __DIR__ . '/inscriptions';
if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
    repondre(false, "L'inscription n'a pas pu être enregistrée. Merci de réessayer.", $wantsJson, 500);
}
$file = $dir . '/inscriptions.csv';
$isNew = !file_exists($file);

$fh = fopen($file, 'a+');
if (!$fh || !flock($fh, LOCK_EX)) {
    repondre(false, "L'inscription n'a pas pu être enregistrée. Merci de réessayer.", $wantsJson, 500);
}

// Évite les doublons
rewind($fh);
$deja = false;
while (($row = fgetcsv($fh, 0, ';', '"', '')) !== false) {
    if (isset($row[1]) && strcasecmp($row[1], $email) === 0) {
        $deja = true;
        break;
    }
}

if (!$deja) {
    fseek($fh, 0, SEEK_END);
    if ($isNew) {
        fputcsv($fh, ['date', 'email', 'consentement'], ';', '"', '');
    }
    fputcsv($fh, [date('Y-m-d H:i:s'), $email, 'oui'], ';', '"', '');
}
flock($fh, LOCK_UN);
fclose($fh);

// Notification par e-mail (facultative)
$notify = $config['notify_email'] ?? '';
if (!$deja && $notify !== '') {
    @mail($notify, 'Nouvelle inscription Cloudnest', "Nouvelle inscription à la liste d'attente : $email");
}

repondre(true, "Merci, votre inscription est bien prise en compte. 💛", $wantsJson);
