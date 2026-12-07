<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * Modèle ActiveRecord de la table jouets.
 *
 * @property int         $id
 * @property string      $nom
 * @property string|null $reference
 * @property string|null $description
 * @property float       $prix
 * @property int         $stock
 * @property string|null $image
 * @property int         $categorie_id
 */
class Jouet extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'jouets');
    }
}
