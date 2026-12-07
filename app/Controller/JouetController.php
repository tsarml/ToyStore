<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Jouet;
use flight\database\SimplePdo;
use flight\Engine;

/**
 * Catalogue des jouets : liste et fiche détail.
 * Lancez d'abord `php runway migrate` pour créer les tables.
 */
class JouetController
{
    /** @var Engine<object> */
    private $app;

    /** @var SimplePdo */
    private $db;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->db = $db;
    }

    public function index(): void
    {
        $jouets = $this->db->fetchAll(
            'SELECT j.id, j.nom, j.prix, j.stock, c.nom AS categorie
             FROM jouets j
             LEFT JOIN categories c ON c.id = j.categorie_id
             ORDER BY j.nom'
        );

        $this->app->render('jouets/index', [
            'jouets' => $jouets,
        ]);
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $jouet = new Jouet($this->db);
        $jouet->find((int) $id);

        if (!$jouet->isHydrated()) {
            $this->app->halt(404, 'Jouet introuvable');
            return;
        }

        $categorie = $this->db->fetchField(
            'SELECT nom FROM categories WHERE id = ?',
            [$jouet->categorie_id]
        );

        $this->app->render('jouets/show', [
            'jouet' => $jouet,
            'categorie' => $categorie,
        ]);
    }
}
