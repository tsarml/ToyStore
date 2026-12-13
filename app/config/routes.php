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
use App\Utils\DatabaseFactory;
use flight\net\Router;
use App\Controller\ClientAdminController;
use App\Controller\JouetController;
use App\Controller\ClientController;
use App\Controller\CategorieController;

use App\Middleware\SecurityHeadersMiddleware;

use App\Controller\PanierController;

use App\Controller\CommandeController;
use App\Controller\DashboardController;


$router->group('', function (Router $router) use ($config) {
    $router->get('/', [HomeController::class, 'index']);

    // Posts demo requires SimplePdo (PostController). Skip when DB is disabled.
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


        // Gestion du panier
        $router->get('/panier', [PanierController::class, 'index']);
        $router->post('/panier/ajouter', [PanierController::class, 'ajouter']);
        $router->post('/panier/modifier', [PanierController::class, 'modifier']);
        $router->post('/panier/retirer', [PanierController::class, 'retirer']);

        // Gestion des commandes
        $router->get('/commandes/paiement', [CommandeController::class, 'paiement']);
        $router->post('/commandes', [CommandeController::class, 'creer']);
        $router->get('/commandes', [CommandeController::class, 'historique']);
        $router->get('/commandes/@id:[0-9]+', [CommandeController::class, 'detail']);
        $router->post('/commandes/@id:[0-9]+/annuler', [CommandeController::class, 'annuler']);
        $router->post('/commandes/@id:[0-9]+/livrer', [CommandeController::class, 'livrer']);
        $router->post('/commandes/@id:[0-9]+/payer', [CommandeController::class, 'payer']);
        $router->post('/commandes/@id:[0-9]+/lignes/@ligne:[0-9]+', [CommandeController::class, 'modifierLigne']);

        // Tableau de bord (administrateur)
        $router->get('/tableau-de-bord', [DashboardController::class, 'index']);

        // Catalogue des catégories
        $router->get('/categories', [CategorieController::class, 'index']);

        // Administration des catégories
        $router->get('/categories/corbeille', [CategorieController::class, 'corbeille']);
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
        $router->get('/compte', [ClientController::class, 'compte']);

        // Profil et paramètres (toujours sur le compte connecté : aucun identifiant dans l'adresse)
        $router->post('/compte/profil', [ClientController::class, 'modifierProfil']);
        $router->post('/compte/mot-de-passe', [ClientController::class, 'changerMotDePasse']);

        // Administration des clients
        $router->get('/clients/corbeille', [ClientAdminController::class, 'corbeille']);
        $router->post('/clients/@id:[0-9]+/supprimer-definitivement', [ClientAdminController::class, 'supprimerDefinitivement']);
        $router->post('/clients/@id:[0-9]+/restaurer', [ClientAdminController::class, 'restaurer']);
        $router->get('/clients', [ClientAdminController::class, 'index']);
        $router->get('/clients/nouveau', [ClientAdminController::class, 'nouveau']);
        $router->post('/clients', [ClientAdminController::class, 'creer']);

        $router->get('/clients/@id:[0-9]+', [ClientAdminController::class, 'show']);
        $router->get('/clients/@id:[0-9]+/modifier', [ClientAdminController::class, 'modifierForm']);
        $router->post('/clients/@id:[0-9]+/modifier', [ClientAdminController::class, 'modifier']);

        $router->get('/clients/@id:[0-9]+/supprimer', [ClientAdminController::class, 'supprimerForm']);
        $router->post('/clients/@id:[0-9]+/supprimer', [ClientAdminController::class, 'supprimer']);

        // API
        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });
    }
}, [SecurityHeadersMiddleware::class]);
