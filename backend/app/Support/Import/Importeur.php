<?php

namespace App\Support\Import;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

abstract class Importeur
{
    /** Identifiants générés pour les comptes sans mot de passe (affichés une seule fois). */
    public array $identifiants = [];

    private array $memo = [];

    public function __construct(protected User $admin) {}

    abstract public static function cle(): string;

    abstract public static function libelle(): string;

    abstract public static function description(): string;

    /** @return array<int, array{nom: string, requis: bool, description: string, exemple: string}> */
    abstract public static function colonnes(): array;

    /**
     * Examine une ligne. Retourne ['erreur' => ?string, 'ignore' => ?string, 'apercu' => array, 'ecrire' => callable].
     */
    abstract protected function analyser(array $ligne, int $numero): array;

    protected static function col(string $nom, bool $requis, string $description, string $exemple = ''): array
    {
        return ['nom' => $nom, 'requis' => $requis, 'description' => $description, 'exemple' => $exemple];
    }

    public static function nomsColonnes(): array
    {
        return array_column(static::colonnes(), 'nom');
    }

    /** Colonnes obligatoires absentes de l'en-tête du fichier. */
    public static function colonnesManquantes(array $entetes): array
    {
        $requises = array_column(array_filter(static::colonnes(), fn ($c) => $c['requis']), 'nom');

        return array_values(array_diff($requises, $entetes));
    }

    public function executer(array $lignes, bool $ecrire): array
    {
        $rapport = ['total' => count($lignes), 'a_creer' => 0, 'ignorees' => [], 'erreurs' => [], 'apercu' => [], 'importe' => false];
        $actions = [];

        foreach ($lignes as $numero => $ligne) {
            $r = $this->analyser($ligne, $numero);
            if (! empty($r['erreur'])) {
                $rapport['erreurs'][] = ['ligne' => $numero, 'message' => $r['erreur']];
            } elseif (! empty($r['ignore'])) {
                $rapport['ignorees'][] = ['ligne' => $numero, 'message' => $r['ignore']];
            } else {
                $rapport['a_creer']++;
                if (count($rapport['apercu']) < 5) {
                    $rapport['apercu'][] = ['ligne' => $numero] + ($r['apercu'] ?? []);
                }
                $actions[] = $r['ecrire'];
            }
        }

        // Tout ou rien : une seule erreur et rien n'est enregistré.
        if ($ecrire && $rapport['erreurs'] === []) {
            DB::transaction(function () use ($actions) {
                foreach ($actions as $action) {
                    $action();
                }
            });
            $rapport['importe'] = true;
            if ($this->identifiants !== []) {
                $rapport['identifiants'] = $this->identifiants;
            }
        }

        return $rapport;
    }

    // ----- Lecture des valeurs -----

    protected function texte(array $l, string $cle): ?string
    {
        $v = $l[$cle] ?? null;
        if (is_float($v) && floor($v) === $v) {
            $v = (int) $v; // 12345.0 saisi dans Excel
        }
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }

    protected function entier(array $l, string $cle): int|false|null
    {
        $v = $this->texte($l, $cle);

        return $v === null ? null : (preg_match('/^-?\d+$/', $v) ? (int) $v : false);
    }

    protected function booleen(array $l, string $cle, bool $defaut): bool|null
    {
        $v = $this->texte($l, $cle);
        if ($v === null) {
            return $defaut;
        }

        return match (mb_strtolower($v)) {
            'oui', 'o', 'yes', 'y', '1', 'vrai', 'true' => true,
            'non', 'n', 'no', '0', 'faux', 'false' => false,
            default => null,
        };
    }

    /** Date au format AAAA-MM-JJ, JJ/MM/AAAA, ou numéro de série Excel. */
    protected function date(array $l, string $cle): string|false|null
    {
        $v = $this->texte($l, $cle);
        if ($v === null) {
            return null;
        }
        try {
            if (preg_match('/^\d{5}$/', $v)) {
                return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) {
                return Carbon::createFromFormat('Y-m-d', substr($v, 0, 10))->toDateString();
            }
            if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $v, $m)) {
                return Carbon::createSafe((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
            }
        } catch (\Throwable) {
        }

        return false;
    }

    /** Heure au format HH:MM, 8h30, 08:30:00, ou fraction de jour d'Excel (0.354166...). */
    protected function heure(array $l, string $cle): string|false|null
    {
        $v = $this->texte($l, $cle);
        if ($v === null) {
            return null;
        }
        if (preg_match('/^0?\.\d+$|^0$/', $v)) {
            $minutes = (int) round(((float) $v) * 1440);

            return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }
        if (preg_match('/^(\d{1,2})\s*[:hH]\s*(\d{2})?(?::\d{2})?$/', $v, $m) && (int) $m[1] < 24 && (int) ($m[2] ?? 0) < 60) {
            return sprintf('%02d:%02d', (int) $m[1], (int) ($m[2] ?? 0));
        }

        return false;
    }

    protected function liste(array $l, string $cle): array
    {
        $v = $this->texte($l, $cle);

        return $v === null ? [] : array_values(array_filter(array_map('trim', preg_split('/[;|,]/', $v))));
    }

    protected function erreur(string $message): array
    {
        return ['erreur' => $message];
    }

    // ----- Références (avec mémoire pour éviter les requêtes répétées) -----

    protected function filiere(?string $code): ?object
    {
        if ($code === null) {
            return null;
        }

        $cle = 'f'.mb_strtolower($code);
        if (! array_key_exists($cle, $this->memo)) {
            $this->memo[$cle] = DB::table('filiere')->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->first();
        }

        return $this->memo[$cle];
    }

    /** @return array{0: ?int, 1: ?string} identifiant de promotion, ou message d'erreur */
    protected function promotion(?string $filiereCode, ?string $nom, ?string $annee = null): array
    {
        if ($filiereCode === null || $nom === null) {
            return [null, 'Indiquez la filière (filiere_code) et la promotion.'];
        }
        $filiere = $this->filiere($filiereCode);
        if (! $filiere) {
            return [null, "Filière inconnue : $filiereCode."];
        }
        $trouvees = $this->memo["p{$filiere->id}|".mb_strtolower($nom)] ??= DB::table('promotion')
            ->where('filiere_id', $filiere->id)->whereRaw('LOWER(nom) = ?', [mb_strtolower($nom)])->get(['id', 'annee']);
        if ($annee !== null) {
            $trouvees = $trouvees->where('annee', $annee);
        }
        if ($trouvees->isEmpty()) {
            return [null, "Promotion introuvable : $filiereCode / $nom".($annee ? " ($annee)" : '').'.'];
        }
        if ($trouvees->count() > 1) {
            return [null, "Plusieurs promotions « $nom » : précisez l'année."];
        }

        return [(int) $trouvees->first()->id, null];
    }

    protected function utilisateurParEmail(?string $email, ?string $role = null): ?object
    {
        if ($email === null) {
            return null;
        }
        $cle = 'u'.mb_strtolower($email);
        if (! array_key_exists($cle, $this->memo)) {
            $this->memo[$cle] = DB::table('utilisateur')->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();
        }
        $u = $this->memo[$cle];

        return $u && ($role === null || $u->role === $role) ? $u : null;
    }
}