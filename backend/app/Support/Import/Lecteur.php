<?php

namespace App\Support\Import;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;

/** Lit un fichier xlsx ou csv : une ligne d'en-têtes, puis une ligne de données par ligne. */
class Lecteur
{
    public const MAX_LIGNES = 5000;

    /** @return array{entetes: string[], lignes: array<int, array<string, mixed>>} */
    public static function lire(UploadedFile $fichier): array
    {
        $chemin = $fichier->getRealPath();
        $extension = strtolower($fichier->getClientOriginalExtension());

        if ($extension === 'csv') {
            $lecteur = new Csv();
            $lecteur->setDelimiter(self::delimiter($chemin));
            $lecteur->setInputEncoding(Csv::GUESS_ENCODING);
        } else {
            $lecteur = IOFactory::createReader('Xlsx');
        }
        $lecteur->setReadDataOnly(true);
        $feuille = $lecteur->load($chemin)->getSheet(0);

        // Valeurs brutes : les formules ne sont jamais calculées.
        $tableau = $feuille->toArray(null, false, false, false);
        $entetes = array_map(fn ($h) => self::cle((string) $h), array_shift($tableau) ?? []);

        $lignes = [];
        foreach ($tableau as $i => $valeurs) {
            if (count(array_filter($valeurs, fn ($v) => $v !== null && trim((string) $v) !== '')) === 0) {
                continue;
            }
            if (count($lignes) >= self::MAX_LIGNES) {
                throw new \RuntimeException('Le fichier dépasse '.self::MAX_LIGNES.' lignes.');
            }
            $ligne = [];
            foreach ($entetes as $j => $cle) {
                if ($cle !== '') {
                    $ligne[$cle] = $valeurs[$j] ?? null;
                }
            }
            $lignes[$i + 2] = $ligne; // numéro de ligne tel qu'affiché dans le tableur
        }

        return ['entetes' => array_values(array_filter($entetes)), 'lignes' => $lignes];
    }

    public static function cle(string $titre): string
    {
        return trim((string) Str::of($titre)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_'), '_');
    }

    /** Excel français enregistre souvent en CSV avec des points-virgules. */
    private static function delimiter(string $chemin): string
    {
        $premiere = (string) strtok((string) file_get_contents($chemin, false, null, 0, 4096), "\n");

        return substr_count($premiere, ';') >= substr_count($premiere, ',') ? ';' : ',';
    }
}