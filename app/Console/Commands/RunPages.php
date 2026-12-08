<?php

namespace App\Console\Commands;

use App\Terrain\Growth\Pages;
use App\Terrain\RealScores;
use Illuminate\Console\Command;

/** php artisan frikip:pages — les pages officielles publient les vrais scores, programmes et classements. */
class RunPages extends Command
{
    protected $signature = 'frikip:pages {--creer : crée d’abord les pages de départ manquantes}';

    protected $description = 'Publications automatiques des pages FootProWorld (scores, programme, classements)';

    public function handle(RealScores $scores): int
    {
        if ($this->option('creer')) {
            $this->info(Pages::seed().' page(s) créée(s).');
        }
        $r = Pages::run($scores);
        if ($r['skipped']) {
            $this->warn($r['skipped']);
        }
        $this->info("{$r['posted']} publication(s) automatique(s).");
        $d = \App\Terrain\Growth\Drafts::tick();
        $this->info("Brouillons IA : {$d['made']} préparé(s), {$d['published']} publié(s).".($d['error'] ? ' Erreur : '.$d['error'] : ''));

        return self::SUCCESS;
    }
}
