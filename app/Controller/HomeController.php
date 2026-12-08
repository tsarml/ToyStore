<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Config;
use App\Utils\JouetService;
use flight\Engine;

/**
 * Page d'accueil publique de ToyStore : visible sans connexion.
 * Les liens "Se connecter" / "Créer un compte" mènent aux pages dédiées.
 */
class HomeController
{
    /** @var Engine<object> */
    private $app;

    /** @var Config */
    private $config;

    /** @var JouetService|null */
    private $jouets;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, Config $config, ?JouetService $jouets = null)
    {
        $this->app = $app;
        $this->config = $config;
        $this->jouets = $jouets;
    }

    public function index(): void
    {
        $this->app->render('welcome', [
            'message' => 'Bienvenue chez ToyStore',
            'env' => $this->config->env(),
            'debug' => $this->config->isDebug(),
        ]);
    }

    public function accueil(): void
    {
        $this->app->render('accueil', [
            'jouets' => $this->jouets !== null ? $this->jouets->populaires(4) : [],
            'categories' => $this->jouets !== null ? $this->jouets->categories() : [],
        ]);
    }
}
