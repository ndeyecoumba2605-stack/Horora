<?php

namespace App\Support\Import;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportUtilisateurs extends Importeur
{
    private const ROLES = ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT', 'ETUDIANT', 'SCOLARITE'];

    private array $emails = [];

    private array $matricules = [];

    public static function cle(): string { return 'utilisateurs'; }

    public static function libelle(): string { return 'Utilisateurs'; }

    public static function description(): string
    {
        return 'Crée les comptes. Sans mot de passe, un mot de passe temporaire est généré. Les étudiants exigent une promotion existante : importez d’abord filières et promotions.';
    }

    public static function colonnes(): array
    {
        return [
            self::col('nom', true, 'Nom de famille', 'Ndiaye'),
            self::col('prenom', false, 'Prénom', 'Moussa'),
            self::col('email', true, 'Adresse e-mail, unique', 'moussa.ndiaye@uam.edu.sn'),
            self::col('role', true, 'ADMINISTRATEUR, RESPONSABLE, ENSEIGNANT, ETUDIANT ou SCOLARITE', 'ENSEIGNANT'),
            self::col('mot_de_passe', false, '8 caractères au moins ; généré si vide', ''),
            self::col('matricule', false, 'Étudiants seulement, unique', 'POLY-2026-001'),
            self::col('filiere_code', false, 'Étudiants : code de la filière', 'GL'),
            self::col('promotion', false, 'Étudiants : nom de la promotion', 'Licence 3'),
            self::col('annee', false, 'Étudiants : année, si le nom de la promotion existe plusieurs fois', '2026-2027'),
            self::col('actif', false, 'oui (défaut) ou non', 'oui'),
            self::col('chef_departement', false, 'Responsables seulement : oui ou non', 'non'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        $nom = $this->texte($l, 'nom');
        $email = $this->texte($l, 'email');
        $role = $this->texte($l, 'role');
        $role = $role === null ? null : strtoupper((string) Str::ascii($role));
        $matricule = $this->texte($l, 'matricule');
        $motDePasse = $this->texte($l, 'mot_de_passe');
        $actif = $this->booleen($l, 'actif', true);
        $chef = $this->booleen($l, 'chef_departement', false);

        if ($nom === null || mb_strlen($nom) > 150) {
            return $this->erreur('Le nom est obligatoire (150 caractères au plus).');
        }
        if ($email === null || ! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            return $this->erreur('Adresse e-mail absente ou invalide.');
        }
        $email = mb_strtolower($email);
        if (! in_array($role, self::ROLES, true)) {
            return $this->erreur('Rôle invalide. Valeurs possibles : '.implode(', ', self::ROLES).'.');
        }
        if ($actif === null || $chef === null) {
            return $this->erreur('Les colonnes actif et chef_departement acceptent oui ou non.');
        }
        if ($this->utilisateurParEmail($email)) {
            return ['ignore' => 'Compte déjà existant.'];
        }
        if (isset($this->emails[$email])) {
            return $this->erreur("L'adresse $email apparaît déjà à la ligne {$this->emails[$email]}.");
        }
        if ($motDePasse !== null && mb_strlen($motDePasse) < 8) {
            return $this->erreur('Le mot de passe doit comporter au moins 8 caractères.');
        }
        if ($chef && $role !== 'RESPONSABLE') {
            return $this->erreur('Seul un responsable peut être chef de département.');
        }

        $promotionId = null;
        if ($role === 'ETUDIANT') {
            [$promotionId, $erreur] = $this->promotion($this->texte($l, 'filiere_code'), $this->texte($l, 'promotion'), $this->texte($l, 'annee'));
            if ($erreur) {
                return $this->erreur($erreur);
            }
            if ($matricule !== null) {
                if (mb_strlen($matricule) > 30) {
                    return $this->erreur('Matricule trop long (30 caractères au plus).');
                }
                if (isset($this->matricules[$matricule]) || DB::table('utilisateur')->where('matricule', $matricule)->exists()) {
                    return $this->erreur("Le matricule $matricule est déjà utilisé.");
                }
            }
        } elseif ($matricule !== null || $this->texte($l, 'promotion') !== null) {
            return $this->erreur('Seuls les étudiants ont un matricule et une promotion.');
        }

        $this->emails[$email] = $numero;
        if ($matricule !== null) {
            $this->matricules[$matricule] = $numero;
        }

        return [
            'apercu' => ['nom' => $nom, 'email' => $email, 'role' => $role, 'mot_de_passe_genere' => $motDePasse === null],
            'ecrire' => function () use ($l, $nom, $email, $role, $matricule, $promotionId, $motDePasse, $actif, $chef) {
                $genere = $motDePasse === null;
                $mdp = $genere ? Str::password(12, symbols: false) : $motDePasse;
                User::create([
                    'nom' => $nom, 'prenom' => $this->texte($l, 'prenom'), 'email' => $email, 'role' => $role,
                    'mot_de_passe' => $mdp, 'actif' => $actif, 'est_chef_departement' => $chef,
                    'matricule' => $role === 'ETUDIANT' ? $matricule : null, 'promotion_id' => $promotionId,
                ]);
                if ($genere) {
                    $this->identifiants[] = ['nom' => $nom, 'email' => $email, 'mot_de_passe_temporaire' => $mdp];
                }
            },
        ];
    }
}