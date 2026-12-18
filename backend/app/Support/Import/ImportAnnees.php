<?php

namespace App\Support\Import;

use Illuminate\Support\Facades\DB;

class ImportAnnees extends Importeur
{
    private array $vues = [];

    public static function cle(): string { return 'annees'; }

    public static function libelle(): string { return 'Années scolaires'; }

    public static function description(): string
    {
        return 'Ouvre une année scolaire pour une promotion. Une seule année ouverte par promotion.';
    }

    public static function colonnes(): array
    {
        return [
            self::col('filiere_code', true, 'Code de la filière', 'GL'),
            self::col('promotion', true, 'Nom de la promotion', 'Licence 3'),
            self::col('annee_promotion', false, 'Année de la promotion, seulement si son nom existe plusieurs fois', '2026-2027'),
            self::col('libelle', false, 'Année AAAA-AAAA (celle de la promotion par défaut)', '2026-2027'),
            self::col('date_debut', true, 'Début des cours', '2026-10-01'),
            self::col('date_fin_estimee', true, 'Fin prévue des cours', '2027-07-31'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        [$promotionId, $erreur] = $this->promotion($this->texte($l, 'filiere_code'), $this->texte($l, 'promotion'), $this->texte($l, 'annee_promotion'));
        $debut = $this->date($l, 'date_debut');
        $fin = $this->date($l, 'date_fin_estimee');

        if ($erreur) {
            return $this->erreur($erreur);
        }
        if (! is_string($debut) || ! is_string($fin) || $fin <= $debut) {
            return $this->erreur('Dates absentes, illisibles, ou fin non postérieure au début.');
        }
        $libelle = $this->texte($l, 'libelle') ?? DB::table('promotion')->where('id', $promotionId)->value('annee');
        if (! preg_match('/^\d{4}-\d{4}$/', (string) $libelle)) {
            return $this->erreur('Le libellé doit avoir la forme 2026-2027.');
        }
        if (DB::table('annees_scolaires')->where('promotion_id', $promotionId)->where('libelle', $libelle)->exists()) {
            return ['ignore' => 'Année déjà existante pour cette promotion.'];
        }
        if (DB::table('annees_scolaires')->where('promotion_id', $promotionId)->where('statut', 'OUVERTE')->exists() || isset($this->vues[$promotionId])) {
            return $this->erreur('Cette promotion a déjà une année ouverte. Clôturez-la d’abord.');
        }
        $this->vues[$promotionId] = $numero;

        return [
            'apercu' => ['promotion_id' => $promotionId, 'libelle' => $libelle, 'debut' => $debut, 'fin' => $fin],
            'ecrire' => fn () => DB::table('annees_scolaires')->insert([
                'promotion_id' => $promotionId, 'libelle' => $libelle, 'date_debut' => $debut, 'date_fin_estimee' => $fin,
                'statut' => 'OUVERTE', 'created_at' => now(), 'updated_at' => now(),
            ]),
        ];
    }
}