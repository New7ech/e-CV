<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
# e-CV

## Export PDF des mémoires

Le PDF d'un mémoire est son fichier Word converti par **LibreOffice** sur le serveur : les deux fichiers ont donc les mêmes pages. Avant la conversion, LibreOffice remplit le sommaire, la table des matières, les listes des tableaux et des figures et les numéros des légendes.

Sans LibreOffice, tout le reste fonctionne : le bouton PDF affiche seulement « L'export PDF n'est pas encore installé sur ce serveur », et le Word reste téléchargeable.

### Linux (Debian, Ubuntu)

```bash
sudo apt install libreoffice-writer python3-uno fonts-liberation
```

`fonts-liberation` donne une police aux mesures identiques à Times New Roman. Pour avoir la vraie Times New Roman, installez aussi `ttf-mscorefonts-installer`.

Les réglages par défaut conviennent (`soffice` et `python3`). L'utilisateur du serveur web (souvent `www-data`) doit pouvoir écrire dans `storage/app/libreoffice`.

### Windows (WAMP, Laragon, XAMPP)

1. Installez LibreOffice depuis libreoffice.org.
2. Dans le fichier `.env`, indiquez ses deux programmes, en gardant les guillemets :

```dotenv
LIBREOFFICE_BINARY="C:\Program Files\LibreOffice\program\soffice.exe"
LIBREOFFICE_PYTHON="C:\Program Files\LibreOffice\program\python.exe"
```

Le Python livré avec LibreOffice est nécessaire : c'est lui qui connaît le module `uno`.

### Réglages

| Variable | Rôle | Par défaut |
| --- | --- | --- |
| `LIBREOFFICE_BINARY` | Programme LibreOffice | `soffice` |
| `LIBREOFFICE_PYTHON` | Python avec le module `uno` | `python3` |
| `LIBREOFFICE_TIMEOUT` | Durée maximale d'une conversion, en secondes | `180` |

Après un changement du `.env`, lancez `php artisan config:clear`.

### Vérifier

```bash
python3 -c "import uno; print('uno ok')"
php artisan test --filter=libreoffice
```

Le test fait une vraie conversion et vérifie que les listes et le sommaire ont leurs numéros de page. Il est sauté si LibreOffice n'est pas installé.

## Paiement

Les prix se règlent dans **Administrateur › Tarifs** (vide = à fixer, 0 = gratuit). Avant paiement, le client voit un aperçu marqué « non payé ».

- **Au comptoir** : sur la page de la demande, « Encaisser au comptoir ».
- **En ligne** (Orange Money, Moov Money) : le service est choisi par `PAIEMENT_PILOTE` dans `.env`. La valeur `test` (par défaut) ne fait circuler aucun argent : le client choisit « réussi » ou « échoué » sur une page de test. Elle est coupée en production (`APP_ENV=production`).

### LigdiCash

Le pilote `ligdicash` envoie le client sur la page de paiement de LigdiCash, où il paie par Orange Money ou Moov Money. Dans `.env` :

```
PAIEMENT_PILOTE=ligdicash
LIGDICASH_API_KEY=...      # « Apikey » du projet API LigdiCash
LIGDICASH_API_TOKEN=...    # « API_TOKEN » du même projet
LIGDICASH_BOUTIQUE="Techné · e-CV"
APP_URL=https://<votre-domaine>
```

Sans les deux clés, le paiement en ligne reste fermé et le client paie au comptoir. LigdiCash n'a pas d'environnement de test séparé : il fournit un compte temporaire avec de vraies clés pour l'intégration.

- **Retour du client** : `https://<votre-domaine>/paiements/<n°>/retour` (envoyée par e-CV à chaque paiement).
- **Avis de paiement (callback)** : `https://<votre-domaine>/paiements/notification/ligdicash`. Il doit être joignable depuis Internet. e-CV ne croit jamais l'avis tel quel : il redemande l'état du paiement à LigdiCash.
- **Rattrapage** : `php artisan paiements:actualiser` redemande l'état des paiements en attente des 48 dernières heures. Il tourne toutes les 5 minutes si le planificateur de Laravel est lancé (`* * * * * php artisan schedule:run`, ou `php artisan schedule:work` en local). C'est ce qui confirme les paiements tant que le serveur n'est pas joignable depuis Internet.

Pour brancher un autre service : écrire une classe qui respecte `App\Paiement\PiloteDePaiement`, l'ajouter dans `config/paiement.php` et mettre son nom dans `PAIEMENT_PILOTE`. L'adresse à donner au service pour ses avis de paiement est `https://<votre-domaine>/paiements/notification/<nom-du-pilote>`.

## E-mails de suivi

Le secrétariat reçoit un e-mail à chaque nouvelle demande d'un client ; le client en reçoit un quand son document est à relire, terminé ou livré. Un e-mail qui ne part pas ne bloque jamais la page (l'erreur va dans `storage/logs`).

En local, `MAIL_MAILER=log` écrit les e-mails dans `storage/logs/laravel.log`. Pour de vrais envois, renseigner dans `.env` le serveur de courrier (`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`) et l'expéditeur (`MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`). `MAIL_FROM_ADDRESS` est aussi l'adresse de contact affichée sur la page « Données personnelles ».

## Données personnelles

La page `/donnees-personnelles` dit ce qu'e-CV garde et pourquoi. Le client supprime son compte dans **Mon compte** : ses documents, sa fiche et leur historique sont effacés ; les paiements restent pour la comptabilité, sans nom ni numéro de téléphone.
