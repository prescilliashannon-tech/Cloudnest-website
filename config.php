<?php
// Réglages du formulaire d'inscription. Ce fichier n'affiche rien dans le navigateur.
return [
    // Clé SECRÈTE reCAPTCHA (console Google reCAPTCHA, à côté de la clé du site).
    // Tant qu'elle est vide, le reCAPTCHA n'est pas vérifié côté serveur.
    'recaptcha_secret' => '',

    // Adresse qui reçoit un e-mail à chaque nouvelle inscription (laisser vide pour ne rien recevoir).
    'notify_email' => '',

    // Adresse du site (utilisée dans le lien de confirmation envoyé par e-mail).
    'site_url' => 'https://cloudnestbabycare.fr',

    // Adresse d'envoi des e-mails de confirmation (à créer dans hPanel > E-mails).
    'from_email' => 'contact@cloudnestbabycare.fr',
];
