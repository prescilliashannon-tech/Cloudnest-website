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

    $from = $config['from_email'];
    $entetes = implode("\r\n", [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'From: Cloudnest <' . $from . '>',
        'Reply-To: ' . $from,
    ]);

    return @mail($email, $sujet, $html, $entetes, '-f' . $from);
}
