# Cloudnest – site vitrine

Site de pré-lancement de Cloudnest (dermo-cosmétique bébé) : https://cloudnestbabycare.fr

## Contenu
- `index.html`, `css/style.css`, `js/main.js` : la page
- `img/` : logo, visuels produits, favicons, image d'aperçu (`preview.jpg`)
- `inscription.php` : reçoit le formulaire de liste d'attente, vérifie le reCAPTCHA et enregistre les e-mails dans `inscriptions/inscriptions.csv` (dossier bloqué par `.htaccess`)
- `config.php` : clé secrète reCAPTCHA et adresse de notification

## Mise en ligne
Copier tout le contenu du dossier dans `public_html` chez l'hébergeur (PHP requis).

⚠️ Renseigner la clé secrète reCAPTCHA dans `config.php` **directement sur le serveur**, pas dans ce dépôt.
