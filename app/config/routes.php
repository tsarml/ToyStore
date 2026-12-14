<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine<object> $app
 * @var \App\Utils\Config $config
 */

use App\Controller\HomeController;
use App\Controller\PostController;
use App\Controller\ClientAdminController;
use App\Controller\JouetController;
use App\Controller\ClientController;
use App\Controller\CategorieController;
use App\Controller\PanierController;
use App\Controller\CommandeController;
use App\Controller\DashboardController;
use App\Controller\JournalController;
use App\Controller\PasswordResetController;

use App\Utils\DatabaseFactory;

use flight\net\Router;
use App\Middleware\SecurityHeadersMiddleware;


$router->group('', function (Router $router) use ($config) {
    $router->get('/', [HomeController::class, 'index']);

    if (DatabaseFactory::isEnabled($config)) {

        $router->get('/accueil', [HomeController::class, 'accueil']);
        $router->get('/posts', [PostController::class, 'index']);
        $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);

        // Catalogue public
        $router->get('/jouets', [JouetController::class, 'index']);
        $router->get('/jouets/nouveau', [JouetController::class, 'nouveau']);
        $router->get('/jouets/@id:[0-9]+', [JouetController::class, 'show']);
        $router->get('/jouets/suggestions', [JouetController::class, 'suggestions']);

        // Administration des jouets
        $router->get('/jouets/corbeille', [JouetController::class, 'corbeille']);
        $router->post('/jouets/@id:[0-9]+/supprimer-definitivement', [JouetController::class, 'supprimerDefinitivement']);
        $router->post('/jouets/@id:[0-9]+/restaurer', [JouetController::class, 'restaurer']);
        $router->post('/jouets', [JouetController::class, 'creer']);

        $router->get('/jouets/@id:[0-9]+/modifier', [JouetController::class, 'modifierForm']);
        $router->post('/jouets/@id:[0-9]+/modifier', [JouetController::class, 'modifier']);

        $router->get('/jouets/@id:[0-9]+/supprimer', [JouetController::class, 'supprimerForm']);
        $router->post('/jouets/@id:[0-9]+/supprimer', [JouetController::class, 'supprimer']);

        // Panier
        $router->get('/panier', [PanierController::class, 'index']);
        $router->post('/panier/ajouter', [PanierController::class, 'ajouter']);
        $router->post('/panier/modifier', [PanierController::class, 'modifier']);
        $router->post('/panier/retirer', [PanierController::class, 'retirer']);

        // Commandes
        $router->get('/commandes/paiement', [CommandeController::class, 'paiement']);
        $router->post('/commandes', [CommandeController::class, 'creer']);
        $router->get('/commandes', [CommandeController::class, 'historique']);
        $router->get('/commandes/@id:[0-9]+', [CommandeController::class, 'detail']);
        $router->post('/commandes/@id:[0-9]+/annuler', [CommandeController::class, 'annuler']);
        $router->post('/commandes/@id:[0-9]+/livrer', [CommandeController::class, 'livrer']);
        $router->post('/commandes/@id:[0-9]+/payer', [CommandeController::class, 'payer']);
        $router->post('/commandes/@id:[0-9]+/lignes/@ligne:[0-9]+', [CommandeController::class, 'modifierLigne']);

        // Tableau de bord
        $router->get('/tableau-de-bord', [DashboardController::class, 'index']);

        // Journal des actions sensibles (administrateur)
        $router->get('/admin/journal', [JournalController::class, 'index']);

        // Section Admin : liste des administrateurs et création d'un compte administrateur
        $router->get('/admin/administrateurs', [ClientAdminController::class, 'administrateurs']);
        $router->get('/admin/administrateurs/nouveau', [ClientAdminController::class, 'nouvelAdmin']);
        $router->post('/admin/administrateurs', [ClientAdminController::class, 'creerAdmin']);

        // Catégories
        $router->get('/categories', [CategorieController::class, 'index']);
        $router->get('/categories/corbeille', [CategorieController::class, 'corbeille']);
        $router->post('/categories/@id:[0-9]+/restaurer', [CategorieController::class, 'restaurer']);
        $router->post('/categories/@id:[0-9]+/supprimer-definitivement', [CategorieController::class, 'supprimerDefinitivement']);
        $router->get('/categories/nouveau', [CategorieController::class, 'nouveau']);
        $router->post('/categories', [CategorieController::class, 'creer']);
        $router->get('/categories/@id:[0-9]+/modifier', [CategorieController::class, 'modifierForm']);
        $router->post('/categories/@id:[0-9]+/modifier', [CategorieController::class, 'modifier']);
        $router->get('/categories/@id:[0-9]+/supprimer', [CategorieController::class, 'supprimerForm']);
        $router->post('/categories/@id:[0-9]+/supprimer', [CategorieController::class, 'supprimer']);

        // Inscription et connexion
        $router->get('/inscription', [ClientController::class, 'inscriptionForm']);
        $router->post('/inscription', [ClientController::class, 'inscription']);
        $router->get('/connexion', [ClientController::class, 'connexionForm']);
        $router->post('/connexion', [ClientController::class, 'connexion']);
        $router->post('/deconnexion', [ClientController::class, 'deconnexion']);

        // Mot de passe oublié
        $router->get('/mot-de-passe-oublie', [PasswordResetController::class, 'demandeForm']);
        $router->post('/mot-de-passe-oublie', [PasswordResetController::class, 'demander']);
        $router->get('/reinitialiser-mot-de-passe', [PasswordResetController::class, 'reinitialisationForm']);
        $router->post('/reinitialiser-mot-de-passe', [PasswordResetController::class, 'reinitialiser']);
// Compte client
        $router->get('/compte', [ClientController::class, 'compte']);
        $router->post('/compte/profil', [ClientController::class, 'modifierProfil']);
        $router->post('/compte/mot-de-passe', [ClientController::class, 'changerMotDePasse']);
        $router->post('/compte/paiement-prefere', [ClientController::class, 'modifierPaiementPrefere']);
        $router->post('/compte/renvoyer-verification', [ClientController::class, 'renvoyerVerification']);

        // Lien de vérification reçu par e-mail
        $router->get('/verifier-email', [ClientController::class, 'verifierEmail']);

        // Administration des clients
        $router->get('/clients/corbeille', [ClientAdminController::class, 'corbeille']);
        $router->post('/clients/@id:[0-9]+/supprimer-definitivement', [ClientAdminController::class, 'supprimerDefinitivement']);
        $router->post('/clients/@id:[0-9]+/restaurer', [ClientAdminController::class, 'restaurer']);
        $router->get('/clients', [ClientAdminController::class, 'index']);
        $router->get('/clients/nouveau', [ClientAdminController::class, 'nouveau']);
        $router->post('/clients', [ClientAdminController::class, 'creer']);
        $router->get('/clients/@id:[0-9]+', [ClientAdminController::class, 'show']);
        $router->get('/clients/@id:[0-9]+/supprimer', [ClientAdminController::class, 'supprimerForm']);
        $router->post('/clients/@id:[0-9]+/supprimer', [ClientAdminController::class, 'supprimer']);

        // API
        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });
    }
}, [SecurityHeadersMiddleware::class]);