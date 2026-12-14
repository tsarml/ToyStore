<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ClientService;
use App\Utils\CommandeService;
use App\Utils\Config;
use App\Utils\JouetService;
use flight\Engine;
use flight\Session;

class DashboardController
{
    private const MAX_JOURS = 366;

    private $app;
    private $config;
    private $session;
    private $commandes;
    private $clients;
    private $jouets;

    public function __construct(
        Engine $app,
        Config $config,
        Session $session,
        CommandeService $commandes,
        ClientService $clients,
        JouetService $jouets
    ) {
        $this->app = $app;
        $this->config = $config;
        $this->session = $session;
        $this->commandes = $commandes;
        $this->clients = $clients;
        $this->jouets = $jouets;
    }

    public function index(): void
    {
        if (!$this->exigerAdmin()) {
            return;
        }

        [$periode, $debut, $fin] = $this->periode();
        $stats = $this->commandes->statistiques($debut, $fin);

        $this->app->render('dashboard/index', [
            'periode' => $periode,
            'debut' => $debut,
            'fin' => $fin,
            'aujourdhui_date' => date('Y-m-d'),
            'stats' => $stats,
            'graphique' => $this->graphique($stats['par_jour'], $debut, $fin),
            'donut' => $this->donut($stats['par_statut']),
            'barres_jouets' => $this->barres($stats['top_jouets'], 'nom', 'quantite'),
            'barres_categories' => $this->barres($stats['par_categorie'], 'nom', 'ca'),
            'alertes' => $this->alertes(),
            'is_admin' => true,
        ]);
    }

    /**
     * Alertes du tableau de bord : les comptages sont faits par la base de données.
     * Chaque alerte a une icône, un texte et un lien vers la liste filtrée.
     *
     * @return array<int,array<string,mixed>>
     */
    private function alertes(): array
    {
        $alertes = [];

        $nbStock = $this->jouets->compterStockBas();
        if ($nbStock > 0) {
            $alertes[] = [
                'texte' => $nbStock . ' jouet' . ($nbStock > 1 ? 's' : '') . ' en stock bas (' . JouetService::SEUIL_STOCK_BAS . ' ou moins)',
                'lien' => 'jouets?' . http_build_query(['stock_max' => JouetService::SEUIL_STOCK_BAS]),
            ];
        }

        $nbRetard = $this->commandes->compterEnRetard();
        if ($nbRetard > 0) {
            $alertes[] = [
                'texte' => $nbRetard . ' commande' . ($nbRetard > 1 ? 's' : '') . ' en retard (validée' . ($nbRetard > 1 ? 's' : '') . ' depuis plus de ' . CommandeService::DELAI_RETARD_JOURS . ' jours, non livrée' . ($nbRetard > 1 ? 's' : '') . ')',
                'lien' => 'commandes?' . http_build_query(['retard' => 1]),
            ];
        }

        return $alertes;
    }

    /**
     * Période choisie dans l'adresse : jour, 7j, 30j (défaut), mois ou perso (date_debut / date_fin).
     *
     * @return array{0: string, 1: string, 2: string} [clé, début, fin] au format AAAA-MM-JJ
     */
    private function periode(): array
    {
        $query = $this->app->request()->query;
        $cle = (string) ($query['periode'] ?? '30j');
        $aujourdhui = new \DateTimeImmutable('today');
        $fin = $aujourdhui;

        switch ($cle) {
            case 'jour':
                $debut = $aujourdhui;
                break;
            case '7j':
                $debut = $aujourdhui->modify('-6 days');
                break;
            case 'mois':
                $debut = $aujourdhui->modify('first day of this month');
                break;
            case 'perso':
                $d = $this->date($query['date_debut'] ?? '');
                $f = $this->date($query['date_fin'] ?? '');
                if ($d === null || $f === null) {
                    $cle = '30j';
                    $debut = $aujourdhui->modify('-29 days');
                    break;
                }
                if ($d > $f) {
                    [$d, $f] = [$f, $d];
                }
                // Au plus un an, pour que le graphique reste lisible
                if ($d->diff($f)->days >= self::MAX_JOURS) {
                    $d = $f->modify('-' . (self::MAX_JOURS - 1) . ' days');
                }
                $debut = $d;
                $fin = $f;
                break;
            default:
                $cle = '30j';
                $debut = $aujourdhui->modify('-29 days');
        }

        return [$cle, $debut->format('Y-m-d'), $fin->format('Y-m-d')];
    }

    private function date($valeur): ?\DateTimeImmutable
    {
        $valeur = (string) $valeur;
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);

        return ($d !== false && $d->format('Y-m-d') === $valeur) ? $d : null;
    }

    /**
     * Courbe du chiffre d'affaires par jour : coordonnées prêtes pour un SVG.
     * Les jours sans vente valent 0, sinon la courbe sauterait des dates.
     *
     * @param array<string,array{nb:int,ca:float}> $parJour
     * @return array<string,mixed>|null null s'il n'y a aucune vente
     */
    private function graphique(array $parJour, string $debut, string $fin): ?array
    {
        if ($parJour === []) {
            return null;
        }

        $largeur = 720;
        $hauteur = 260;
        $gauche = 70;
        $droite = 20;
        $haut = 20;
        $bas = 40;
        $zoneL = $largeur - $gauche - $droite;
        $zoneH = $hauteur - $haut - $bas;

        $jours = [];
        for ($d = new \DateTimeImmutable($debut); $d <= new \DateTimeImmutable($fin); $d = $d->modify('+1 day')) {
            $jours[] = $d->format('Y-m-d');
        }

        $max = max(array_column($parJour, 'ca'));
        $n = count($jours);
        $points = [];
        $ligne = [];
        foreach ($jours as $i => $jour) {
            $ca = $parJour[$jour]['ca'] ?? 0.0;
            $x = $n === 1 ? $gauche + $zoneL / 2 : $gauche + $i * $zoneL / ($n - 1);
            $y = $haut + $zoneH - ($max > 0 ? $ca / $max * $zoneH : 0);
            $x = round($x, 1);
            $y = round($y, 1);
            $points[] = ['x' => $x, 'y' => $y, 'jour' => $jour, 'ca' => $ca, 'nb' => $parJour[$jour]['nb'] ?? 0];
            $ligne[] = $x . ',' . $y;
        }

        $base = $haut + $zoneH;
        $aire = $gauche . ',' . $base . ' ' . implode(' ', $ligne) . ' ' . end($points)['x'] . ',' . $base;

        return [
            'largeur' => $largeur,
            'hauteur' => $hauteur,
            'gauche' => $gauche,
            'droite' => $largeur - $droite,
            'base' => $base,
            'haut' => $haut,
            'max' => $max,
            'points' => $points,
            'ligne' => implode(' ', $ligne),
            'aire' => $aire,
            'etiquettes' => [
                ['x' => $points[0]['x'], 'texte' => $jours[0], 'ancre' => 'start'],
                ['x' => $points[intdiv($n - 1, 2)]['x'], 'texte' => $jours[intdiv($n - 1, 2)], 'ancre' => 'middle'],
                ['x' => end($points)['x'], 'texte' => end($jours), 'ancre' => 'end'],
            ],
            // Les points ne sont dessinés que si la période est courte, sinon le graphique est surchargé
            'afficher_points' => $n <= 45,
        ];
    }

    /**
     * Anneau des commandes par statut : chaque part est un cercle SVG dont la longueur
     * de trait vaut son pourcentage (le cercle est tracé pour que son tour fasse 100).
     *
     * @param array<string,int> $parStatut
     * @return array<string,mixed>|null null s'il n'y a aucune commande
     */
    private function donut(array $parStatut): ?array
    {
        $libelles = [
            'draft' => 'En cours de paiement',
            'validated' => 'Validée',
            'delivered' => 'Livrée',
            'cancelled' => 'Annulée',
        ];
        $total = array_sum($parStatut);
        if ($total <= 0) {
            return null;
        }

        $segments = [];
        $cumul = 0.0;
        foreach ($libelles as $cle => $libelle) {
            $nb = (int) ($parStatut[$cle] ?? 0);
            if ($nb === 0) {
                continue;
            }
            $pct = $nb / $total * 100;
            $segments[] = [
                'cle' => $cle,
                'libelle' => $libelle,
                'nb' => $nb,
                'pct' => round($pct, 1),
                'longueur' => round($pct, 2),
                'reste' => round(100 - $pct, 2),
                'decalage' => round(25 - $cumul, 2),
            ];
            $cumul += $pct;
        }

        return ['total' => $total, 'segments' => $segments];
    }

    /**
     * Barres horizontales : une ligne par élément, la plus longue vaut 400 unités SVG.
     *
     * @param array<int,array<string,mixed>> $lignes
     * @return array<string,mixed>|null null s'il n'y a rien à afficher
     */
    private function barres(array $lignes, string $cleLibelle, string $cleValeur): ?array
    {
        if ($lignes === []) {
            return null;
        }

        $max = (float) max(array_column($lignes, $cleValeur));
        $rangees = [];
        foreach (array_values($lignes) as $i => $l) {
            $valeur = (float) $l[$cleValeur];
            $rangees[] = [
                'libelle' => mb_strimwidth((string) $l[$cleLibelle], 0, 34, '…'),
                'complet' => (string) $l[$cleLibelle],
                'valeur' => $valeur,
                'largeur' => $max > 0 ? round($valeur / $max * 400, 1) : 0,
                'y' => $i * 44,
            ];
        }

        return ['lignes' => $rangees, 'hauteur' => count($rangees) * 44];
    }

    private function exigerAdmin(): bool
    {
        $id = $this->session->get('client_id');

        if ($id === null) {
            $this->app->redirect($this->config->baseUrl() . 'connexion');
            return false;
        }

        $client = $this->clients->trouver((int) $id);

        if ($client === null || $client['role'] !== 'admin') {
            $this->app->halt(403, 'Accès réservé aux administrateurs.');
            return false;
        }

        return true;
    }
}
