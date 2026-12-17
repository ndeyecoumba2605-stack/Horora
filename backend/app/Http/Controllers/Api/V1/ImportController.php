<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Import\Importeur;
use App\Support\Import\Lecteur;
use App\Support\Import\Registre;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Importation de données depuis un fichier xlsx ou csv (administrateur). */
class ImportController extends Controller
{
    /** GET /imports/types */
    public function types(Request $request)
    {
        $this->administrateur($request);

        return response()->json(['data' => array_map(fn ($classe) => [
            'type' => $classe::cle(),
            'libelle' => $classe::libelle(),
            'description' => $classe::description(),
            'colonnes' => $classe::colonnes(),
        ], Registre::TYPES)]);
    }

    /** GET /imports/{type}/modele?format=xlsx|csv */
    public function modele(Request $request, string $type)
    {
        $this->administrateur($request);
        $classe = $this->classe($type);
        $format = $request->query('format', 'xlsx') === 'csv' ? 'csv' : 'xlsx';
        $colonnes = $classe::colonnes();

        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet()->setTitle('Données');
        $feuille->fromArray([array_column($colonnes, 'nom'), array_column($colonnes, 'exemple')], null, 'A1', true);
        // Les exemples restent du texte (matricules, dates), jamais des formules.
        foreach (range(1, count($colonnes)) as $i) {
            $feuille->getCell([$i, 2])->setValueExplicit((string) $colonnes[$i - 1]['exemple'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        if ($format === 'xlsx') {
            $aide = $classeur->createSheet()->setTitle('Aide');
            $aide->fromArray(array_merge([['Colonne', 'Obligatoire', 'Description']],
                array_map(fn ($c) => [$c['nom'], $c['requis'] ? 'oui' : 'non', $c['description']], $colonnes)), null, 'A1', true);
            $classeur->setActiveSheetIndex(0);
        }

        $ecrivain = $format === 'csv' ? (new Csv($classeur))->setDelimiter(';')->setUseBOM(true) : new Xlsx($classeur);

        return response()->streamDownload(fn () => $ecrivain->save('php://output'), "modele_import_{$type}.{$format}");
    }

    /** POST /imports/{type} (multipart : fichier, simulation = 1 par défaut) */
    public function importer(Request $request, string $type)
    {
        $this->administrateur($request);
        $classe = $this->classe($type);
        $request->validate([
            'fichier' => ['required', 'file', 'max:5120', 'mimes:xlsx,csv,txt', 'extensions:xlsx,csv'],
            'simulation' => ['sometimes', 'boolean'],
        ]);
        $simulation = $request->boolean('simulation', true);

        try {
            $lu = Lecteur::lire($request->file('fichier'));
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['fichier' => [$e instanceof \RuntimeException ? $e->getMessage() : 'Fichier illisible : utilisez le modèle fourni.']]);
        }
        $manquantes = $classe::colonnesManquantes($lu['entetes']);
        if ($manquantes !== []) {
            throw ValidationException::withMessages(['fichier' => ['Colonnes obligatoires absentes : '.implode(', ', $manquantes).'.']]);
        }
        if ($lu['lignes'] === []) {
            throw ValidationException::withMessages(['fichier' => ['Le fichier ne contient aucune ligne de données.']]);
        }

        /** @var Importeur $importeur */
        $importeur = new $classe($request->user());
        try {
            $rapport = $importeur->executer($lu['lignes'], ! $simulation);
        } catch (\Illuminate\Database\QueryException $e) {
            // Règle de la base refusée : rien n'est enregistré.
            return response()->json([
                'message' => 'Import annulé : '.$this->messageBase($e).' Aucune donnée n’a été enregistrée.',
                'code' => 'IMPORT_REFUSE',
            ], 422);
        }
        $rapport = ['type' => $type, 'simulation' => $simulation] + $rapport + ['valide' => $rapport['erreurs'] === []];

        if (! $simulation && $rapport['erreurs'] !== []) {
            return response()->json(['message' => 'Import refusé : corrigez les lignes en erreur. Rien n’a été enregistré.', 'code' => 'IMPORT_REFUSE'] + $rapport, 422);
        }

        return response()->json($rapport);
    }

    private function messageBase(\Illuminate\Database\QueryException $e): string
    {
        return preg_match('/ERROR:\s*(.+?)(\n|\(Connection|CONTEXT|$)/s', $e->getMessage(), $m) ? trim($m[1]).'.' : 'une règle de la base a été refusée.';
    }

    private function classe(string $type): string
    {
        return Registre::classe($type) ?? abort(404, 'Type d’import inconnu.');
    }

    private function administrateur(Request $request): void
    {
        abort_unless($request->user()->role === 'ADMINISTRATEUR', 403, 'Réservé à l’administrateur.');
    }
}