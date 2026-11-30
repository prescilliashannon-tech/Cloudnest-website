<?php
// Fonctions partagées par inscription.php et confirmation.php.
// Ce fichier n'affiche rien s'il est ouvert dans le navigateur.

if (!defined('CLOUDNEST')) {
    http_response_code(404);
    exit;
}

const INSCRIPTIONS_ENTETE = ['date_inscription', 'email', 'consentement', 'statut', 'date_confirmation', 'jeton', 'date_jeton'];
const JETON_VALIDITE_JOURS = 7;

function cloudnest_config(): array
{
    $config = require __DIR__ . '/config.php';
    return array_merge([
        'recaptcha_secret' => '',
        'notify_email'     => '',
        'site_url'         => 'https://cloudnestbabycare.fr',
        'from_email'       => 'contact@cloudnestbabycare.fr',
        'smtp_host'        => 'smtp.hostinger.com',
        'smtp_port'        => 465,
        'smtp_user'        => '',
        'smtp_password'    => '',
    ], is_array($config) ? $config : []);
}

function inscriptions_fichier(): string
{
    $dir = __DIR__ . '/inscriptions';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir . '/inscriptions.csv';
}

// Ouvre le fichier verrouillé et renvoie [$handle, $lignes].
// Les anciennes lignes (date;email;consentement) sont reprises comme confirmées.
function inscriptions_ouvrir(): array
{
    $fh = @fopen(inscriptions_fichier(), 'c+');
    if (!$fh || !flock($fh, LOCK_EX)) {
        return [null, []];
    }
    rewind($fh);
    $lignes = [];
    $premiere = true;
    while (($row = fgetcsv($fh, 0, ';', '"', '')) !== false) {
        if ($premiere) {
            $premiere = false;
            if (isset($row[0]) && in_array($row[0], ['date', 'date_inscription'], true)) {
                continue; // ligne d'en-tête
            }
        }
        if (count($row) < 2 || trim((string)$row[1]) === '') {
            continue;
        }
        $lignes[] = [
            'date_inscription'  => $row[0] ?? '',
            'email'             => $row[1],
            'consentement'      => $row[2] ?? 'oui',
            'statut'            => $row[3] ?? 'confirmé',
            'date_confirmation' => $row[4] ?? '',
            'jeton'             => $row[5] ?? '',
            'date_jeton'        => $row[6] ?? '',
        ];
    }
    return [$fh, $lignes];
}

function inscriptions_enregistrer($fh, array $lignes): void
{
    ftruncate($fh, 0);
    rewind($fh);
    fputcsv($fh, INSCRIPTIONS_ENTETE, ';', '"', '');
    foreach ($lignes as $l) {
        fputcsv($fh, [
            $l['date_inscription'], $l['email'], $l['consentement'], $l['statut'],
            $l['date_confirmation'], $l['jeton'], $l['date_jeton'],
        ], ';', '"', '');
    }
    fflush($fh);
}

function inscriptions_fermer($fh): void
{
    if ($fh) {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}

function envoyer_email_confirmation(array $config, string $email, string $jeton): bool
{
    $lien = rtrim($config['site_url'], '/') . '/confirmation.php?t=' . $jeton;
    $lienHtml = htmlspecialchars($lien, ENT_QUOTES, 'UTF-8');

    $sujet = '=?UTF-8?B?' . base64_encode('Confirmez votre inscription Cloudnest ☁') . '?=';

    $html = '<!doctype html><html lang="fr"><body style="margin:0;background:#f7f3ee;font-family:Helvetica,Arial,sans-serif;color:#2f2722">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f7f3ee;padding:32px 12px"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:24px;padding:36px 32px">'
        . '<tr><td style="font-size:22px;font-weight:bold;color:#7c6a5f;padding-bottom:16px">Plus qu’un clic ☁</td></tr>'
        . '<tr><td style="font-size:16px;line-height:1.6;color:#5c4d44;padding-bottom:24px">'
        . 'Merci de votre inscription&nbsp;! Pour être prévenu·e en premier de l’ouverture de la prévente Cloudnest, confirmez simplement votre adresse e-mail.'
        . '</td></tr>'
        . '<tr><td align="center" style="padding-bottom:24px">'
        . '<a href="' . $lienHtml . '" style="display:inline-block;background:#b49c8f;color:#ffffff;text-decoration:none;font-size:16px;font-weight:bold;padding:14px 28px;border-radius:999px">Je confirme mon inscription</a>'
        . '</td></tr>'
        . '<tr><td style="font-size:13px;line-height:1.6;color:#7c6a5f">'
        . 'Ce lien est valable ' . JETON_VALIDITE_JOURS . ' jours. Si vous n’êtes pas à l’origine de cette inscription, ignorez simplement cet e-mail&nbsp;: vous ne recevrez rien de notre part.<br><br>'
        . 'Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur&nbsp;:<br><span style="word-break:break-all;color:#b07f5a">' . $lienHtml . '</span>'
        . '</td></tr>'
        . '</table>'
        . '<p style="font-size:12px;color:#9a8b80;margin-top:16px">Cloudnest · Soins bébé bio, fabriqués en France</p>'
        . '</td></tr></table></body></html>';

    return envoyer_email($config, $email, $sujet, $html);
}

// Journal d'erreurs, dans le dossier protégé inscriptions/ (jamais l'adresse complète ni le mot de passe).
function journal_erreur(string $message): void
{
    @file_put_contents(__DIR__ . '/inscriptions/erreurs.log', date('Y-m-d H:i:s') . ' ' . $message . "\n", FILE_APPEND | LOCK_EX);
}

// Envoie un e-mail HTML : par SMTP si le mot de passe est renseigné dans config.php, sinon avec mail().
function envoyer_email(array $config, string $to, string $sujetEncode, string $html): bool
{
    $from = $config['from_email'];
    $entetes = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'From: Cloudnest <' . $from . '>',
        'Reply-To: ' . $from,
    ];
    $corps = chunk_split(base64_encode($html));

    if ($config['smtp_password'] !== '') {
        return envoyer_smtp($config, $to, $sujetEncode, $entetes, $corps);
    }

    $ok = @mail($to, $sujetEncode, $corps, implode("\r\n", $entetes), '-f' . $from);
    if (!$ok) {
        journal_erreur('mail() a échoué (aucun mot de passe SMTP dans config.php)');
    }
    return $ok;
}

function envoyer_smtp(array $config, string $to, string $sujetEncode, array $entetes, string $corps): bool
{
    $host = $config['smtp_host'];
    $port = (int)$config['smtp_port'];
    $user = $config['smtp_user'] !== '' ? $config['smtp_user'] : $config['from_email'];
    $from = $config['from_email'];

    $prefixe = $port === 465 ? 'ssl://' : 'tcp://';
    $sock = @stream_socket_client($prefixe . $host . ':' . $port, $errno, $errstr, 15);
    if (!$sock) {
        journal_erreur("SMTP : connexion impossible à $host:$port ($errstr)");
        return false;
    }
    stream_set_timeout($sock, 15);

    $lire = function () use ($sock): string {
        $reponse = '';
        while (($ligne = fgets($sock, 515)) !== false) {
            $reponse .= $ligne;
            if (strlen($ligne) < 4 || $ligne[3] === ' ') {
                break;
            }
        }
        return $reponse;
    };
    $commande = function (string $cmd, array $codes, string $etape) use ($sock, $lire): bool {
        if ($cmd !== '') {
            fwrite($sock, $cmd . "\r\n");
        }
        $rep = $lire();
        if (!in_array((int)substr($rep, 0, 3), $codes, true)) {
            journal_erreur("SMTP : étape $etape refusée (" . trim(substr($rep, 0, 120)) . ')');
            return false;
        }
        return true;
    };

    $hote = parse_url($config['site_url'], PHP_URL_HOST) ?: 'localhost';
    $ok = $commande('', [220], 'accueil')
        && $commande('EHLO ' . $hote, [250], 'EHLO');

    if ($ok && $port === 587) {
        $ok = $commande('STARTTLS', [220], 'STARTTLS')
            && @stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)
            && $commande('EHLO ' . $hote, [250], 'EHLO TLS');
    }

    $ok = $ok
        && $commande('AUTH LOGIN', [334], 'AUTH')
        && $commande(base64_encode($user), [334], 'identifiant')
        && $commande(base64_encode($config['smtp_password']), [235], 'mot de passe')
        && $commande('MAIL FROM:<' . $from . '>', [250], 'expéditeur')
        && $commande('RCPT TO:<' . $to . '>', [250, 251], 'destinataire')
        && $commande('DATA', [354], 'DATA');

    if ($ok) {
        $message = implode("\r\n", array_merge([
            'Date: ' . date('r'),
            'To: <' . $to . '>',
            'Subject: ' . $sujetEncode,
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $hote . '>',
        ], $entetes)) . "\r\n\r\n" . $corps;
        // Échappe les lignes commençant par un point (règle SMTP)
        $message = preg_replace('/^\./m', '..', $message);
        fwrite($sock, $message . "\r\n.\r\n");
        $ok = $commande('', [250], 'envoi');
    }

    fwrite($sock, "QUIT\r\n");
    fclose($sock);
    return $ok;
}
