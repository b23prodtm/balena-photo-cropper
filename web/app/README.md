# Balena Photo Cropper — documentation

Balena Photo Cropper découpe automatiquement les photos argentiques numérisées : un scan contenant une ou plusieurs photos est analysé par le service de découpage (Python/OpenCV), chaque photo détectée est extraite en fichier séparé, et le résultat est listé dans l'application. L'ensemble tourne sur Raspberry Pi via balenaCloud, ou en local via Docker Compose.

## Utilisation

### Single : une photo

- Ouvrir [Découper un scan](/uploads/add), choisir une image JPG, PNG ou BMP contenant une photo, sélectionner le mode Single, puis lancer le découpage : le premier découpage détecté est conservé.
- Pour recadrer à la main, ouvrir l'[interface CropperJS](/cropper) : charger l'image, ajuster le cadre, exporter le crop.

### Multi batch : plusieurs photos par page

- Ouvrir [Découper un scan](/uploads/add), choisir le scan, laisser le mode Multi batch (par défaut), puis lancer le découpage.
- Toutes les photos détectées sur la page sont extraites, une par fichier, dans l'ordre de lecture.
- Un PDF ou un TIFF multipage est traité page par page : toutes les photos de toutes les pages sont extraites.

### Résultats et erreurs

- Après un envoi réussi, le nombre de photos extraites s'affiche et [Mes uploads](/uploads) montre l'historique de ce navigateur si la catégorie « Historique fonctionnel » a été acceptée ; sans cet accord, aucun historique n'est conservé.
- En cas d'échec, le détail s'affiche : type de fichier refusé avec la liste des types acceptés, taille limite dépassée, ou statut et message du service de découpage. Aucune erreur générique sans cause.

## Formats acceptés

- Images : JPG, PNG, BMP.
- Documents multipages : PDF, TIFF.
- L'interface CropperJS manuelle accepte les images JPG, PNG et BMP.

## Plan du site

- [Accueil](/) : cette documentation et les accès rapides.
- [Découper un scan](/uploads/add) : envoi d'un scan, modes Single et Multi batch.
- [Interface CropperJS](/cropper) : recadrage manuel d'une image.
- [Mes uploads](/uploads) : historique des uploads de ce navigateur seulement, après consentement fonctionnel ; pas de liste serveur de tous les fichiers.
- [Santé du service de découpage](/health) : état du service Python de découpage.
- [Santé nginx](/nginx-health) : sonde locale du reverse-proxy.
- Code source et déploiement : [dépôt GitHub balena-photo-cropper](https://github.com/b23prodtm/balena-photo-cropper).

## Routes réelles

- GET / : page d'accueil et documentation.
- GET et POST /uploads/add : formulaire d'envoi et traitement Single ou Multi batch.
- GET /cropper : interface manuelle CropperJS.
- GET /uploads : historique local consenti de ce navigateur (localStorage), aucun listage serveur.
- POST /uploads/upload : envoi d'image de l'interface CropperJS, réponse JSON.
- POST /uploads/save-crop : sauvegarde du crop manuel, réponse JSON.
- POST /uploads/crop : proxy de recadrage vers le service Python.
- GET /health : santé du service de découpage, via nginx.
- GET /nginx-health : sonde nginx locale.
- Ancienne adresse /cropper.php : redirigée en permanence vers /cropper, et /cropper.php suivi d'un chemin vers ce chemin canonique, par exemple l'ancien formulaire vers /uploads/add.

## Cookies

- Le bandeau CookieConsent propose Tout refuser, Personnaliser et Tout accepter au même niveau, et le lien Gérer mes cookies en bas de page permet de changer d'avis à tout moment.
- La bibliothèque CropperJS chargée depuis un CDN reste bloquée tant que la catégorie Contenu externe n'est pas acceptée ; le découpage Single et Multi batch fonctionne sans elle.
- L'historique de vos uploads n'est conservé en stockage local (localStorage) que si la catégorie Historique fonctionnel est acceptée : rien avant choix ni en cas de refus, purge immédiate à la révocation, aucun compte serveur ni partage entre navigateurs. Les fichiers déjà envoyés restent sur le serveur ; les anciens scans publics ne sont pas purgés par cette fonction.

## Changelog des correctifs récents

- 1.3.1 : liens et action de formulaire canoniques sans préfixe index.php, redirection propre de l'ancienne adresse cropper.php, jeton CSRF transmis par l'interface CropperJS, documentation d'accueil photo-cropper remplaçant celle du squelette CakePHP, test d'intégration suivant les liens de la page d'accueil avec envoi réel d'un scan synthétique, historique par navigateur après consentement fonctionnel (purge à la révocation, plus de listage serveur de tous les uploads).
- 1.3.0 : bandeau CookieConsent 3.3.1 auto-hébergé avec refus et personnalisation, connecteur cloudflared pour le tunnel Cloudflare, déploiement validé sur la fleet ACrop-ARMHF et domaine public en HTTPS.
- 1.2.1 : erreurs d'envoi détaillées, découpage Multi batch de plusieurs photos par page et des PDF/TIFF multipages, modes Single et Multi batch sur la page d'accueil.
- Correctifs de déploiement balena : secrets en variables du tableau de bord balenaCloud, compose racine lisible tel quel par le bouton de déploiement, DEBUG désactivé en production, DebugKit optionnel.
