<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Base neuve : schema.sql contient déjà ces évolutions.
        if (Schema::hasTable('module_groupe_volume')) {
            return;
        }

        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Cette migration métier doit être exécutée sur PostgreSQL.');
        }

        $incoherentGroups = DB::selectOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1
                  FROM groupe g
                  JOIN promotion p ON p.id = g.promotion_id
                  JOIN module m ON m.id = g.module_id
                 WHERE g.module_id IS NOT NULL
                   AND m.filiere_id <> p.filiere_id
            ) AS invalid
        SQL);
        if ($incoherentGroups->invalid) {
            throw new RuntimeException('Migration interrompue : des groupes spécifiques référencent un module d’une autre filière.');
        }

        $incoherentGroupModes = DB::selectOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1
                  FROM groupe g
                  JOIN promotion p ON p.id = g.promotion_id
                 WHERE (p.groupes_tp_fixes AND g.module_id IS NOT NULL)
                    OR (NOT p.groupes_tp_fixes AND g.module_id IS NULL)
            ) AS invalid
        SQL);
        if ($incoherentGroupModes->invalid) {
            throw new RuntimeException('Migration interrompue : la configuration groupes_tp_fixes ne correspond pas aux groupes existants.');
        }

        $incoherentSessions = DB::selectOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1
                  FROM occupation o
                  JOIN emploi_du_temps e ON e.id = o.edt_id
                  JOIN promotion p ON p.id = o.promotion_id
                  JOIN module m ON m.id = o.module_id
                 WHERE o.type = 'SEANCE'
                   AND (e.filiere_id <> p.filiere_id OR m.filiere_id <> p.filiere_id)
            ) AS invalid
        SQL);
        if ($incoherentSessions->invalid) {
            throw new RuntimeException('Migration interrompue : des séances ont un module, une promotion et un emploi du temps incohérents.');
        }

        $invalidRooms = DB::selectOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1
                  FROM occupation o
                  JOIN salle s ON s.id = o.salle_id
                 WHERE o.type = 'SEANCE'
                   AND o.salle_id IS NOT NULL
                   AND ((o.type_seance = 'TP' AND s.type <> 'LABO')
                     OR (o.type_seance IN ('CM', 'TD') AND s.type NOT IN ('SALLE', 'AMPHI', 'LABO')))
            ) AS invalid
        SQL);
        if ($invalidRooms->invalid) {
            throw new RuntimeException('Migration interrompue : des séances existantes utilisent un type de salle incompatible.');
        }

        $invalidCapacityOrLabAccess = DB::selectOne(<<<'SQL'
            SELECT EXISTS (
                SELECT 1
                  FROM occupation o
                  JOIN salle s ON s.id = o.salle_id
                  JOIN promotion p ON p.id = o.promotion_id
                 WHERE o.type = 'SEANCE'
                   AND o.statut IN ('EN_ATTENTE', 'CONFIRMEE')
                   AND (
                       NOT s.actif
                       OR s.capacite < CASE
                           WHEN EXISTS (SELECT 1 FROM seance_groupe sg WHERE sg.occupation_id = o.id)
                           THEN (
                               SELECT COUNT(DISTINCT eg.utilisateur_id)
                                 FROM seance_groupe sg
                                 JOIN etudiant_groupe eg ON eg.groupe_id = sg.groupe_id
                                WHERE sg.occupation_id = o.id
                           )
                           ELSE p.effectif
                       END
                       OR (s.type = 'LABO' AND NOT EXISTS (
                           SELECT 1 FROM acces_labo a
                            WHERE a.filiere_id = (
                                SELECT e.filiere_id FROM emploi_du_temps e WHERE e.id = o.edt_id
                            )
                              AND a.salle_id = s.id
                       ))
                   )
            ) AS invalid
        SQL);
        if ($invalidCapacityOrLabAccess->invalid) {
            throw new RuntimeException('Migration interrompue : une séance existante dépasse la capacité de sa salle, utilise une salle inactive ou un laboratoire non autorisé.');
        }

        Schema::create('module_groupe_volume', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('module_id')->constrained('module')->cascadeOnDelete();
            $table->foreignId('groupe_id')->constrained('groupe')->cascadeOnDelete();
            $table->unsignedInteger('volume_cm');
            $table->unsignedInteger('volume_td');
            $table->unsignedInteger('volume_tp');
            $table->timestampsTz();
            $table->unique(['module_id', 'groupe_id'], 'module_groupe_volume_unique');
        });
        DB::statement('ALTER TABLE module_groupe_volume ADD CONSTRAINT module_groupe_volume_non_negative_ck CHECK (volume_cm >= 0 AND volume_td >= 0 AND volume_tp >= 0)');

        Schema::create('serie_seance_groupe', function (Blueprint $table) {
            $table->foreignId('serie_id')->constrained('serie_seances')->cascadeOnDelete();
            $table->foreignId('groupe_id')->constrained('groupe')->restrictOnDelete();
            $table->primary(['serie_id', 'groupe_id']);
        });

        DB::statement(<<<'SQL'
            INSERT INTO module_groupe_volume (module_id, groupe_id, volume_cm, volume_td, volume_tp, created_at, updated_at)
            SELECT m.id, g.id, m.volume_cm, m.volume_td, m.volume_tp, now(), now()
              FROM module m
              JOIN promotion p ON p.filiere_id = m.filiere_id
              JOIN groupe g ON g.promotion_id = p.id
             WHERE (p.groupes_tp_fixes AND g.module_id IS NULL)
                OR (NOT p.groupes_tp_fixes AND g.module_id = m.id)
            ON CONFLICT (module_id, groupe_id) DO NOTHING
        SQL);

        DB::statement(<<<'SQL'
            INSERT INTO serie_seance_groupe (serie_id, groupe_id)
            SELECT id, groupe_id FROM serie_seances WHERE groupe_id IS NOT NULL
            ON CONFLICT (serie_id, groupe_id) DO NOTHING
        SQL);

        DB::statement('ALTER TABLE occupation DROP CONSTRAINT IF EXISTS occupation_tp_presentiel_ck');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION initialiser_volumes_groupes_module() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                INSERT INTO module_groupe_volume (module_id, groupe_id, volume_cm, volume_td, volume_tp)
                SELECT NEW.id, g.id, NEW.volume_cm, NEW.volume_td, NEW.volume_tp
                  FROM groupe g
                  JOIN promotion p ON p.id = g.promotion_id
                 WHERE p.filiere_id = NEW.filiere_id
                   AND ((p.groupes_tp_fixes AND g.module_id IS NULL)
                     OR (NOT p.groupes_tp_fixes AND g.module_id = NEW.id))
                ON CONFLICT (module_id, groupe_id) DO NOTHING;
                RETURN NEW;
            END $$;
            CREATE TRIGGER module_volumes_groupes_init AFTER INSERT ON module
                FOR EACH ROW EXECUTE FUNCTION initialiser_volumes_groupes_module();

            CREATE OR REPLACE FUNCTION initialiser_volumes_groupe_modules() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                INSERT INTO module_groupe_volume (module_id, groupe_id, volume_cm, volume_td, volume_tp)
                SELECT m.id, NEW.id, m.volume_cm, m.volume_td, m.volume_tp
                  FROM module m
                  JOIN promotion p ON p.filiere_id = m.filiere_id
                 WHERE p.id = NEW.promotion_id
                   AND ((p.groupes_tp_fixes AND NEW.module_id IS NULL)
                     OR (NOT p.groupes_tp_fixes AND NEW.module_id = m.id))
                ON CONFLICT (module_id, groupe_id) DO NOTHING;
                RETURN NEW;
            END $$;
            CREATE TRIGGER groupe_volumes_modules_init AFTER INSERT ON groupe
                FOR EACH ROW EXECUTE FUNCTION initialiser_volumes_groupe_modules();

            CREATE OR REPLACE FUNCTION heures_programmees_module_groupe(
                p_module_id BIGINT,
                p_promotion_id BIGINT,
                p_groupe_id BIGINT,
                p_type_seance VARCHAR
            ) RETURNS NUMERIC LANGUAGE sql STABLE AS $$
                SELECT COALESCE(SUM(EXTRACT(EPOCH FROM (o.fin - o.debut)) / 3600.0), 0)
                  FROM occupation o
                 WHERE o.type = 'SEANCE'
                   AND o.statut IN ('EN_ATTENTE','CONFIRMEE')
                   AND o.module_id = p_module_id
                   AND o.promotion_id = p_promotion_id
                   AND o.type_seance = p_type_seance
                   AND (
                       NOT EXISTS (SELECT 1 FROM seance_groupe sg WHERE sg.occupation_id = o.id)
                       OR EXISTS (
                           SELECT 1 FROM seance_groupe sg
                            WHERE sg.occupation_id = o.id AND sg.groupe_id = p_groupe_id
                       )
                   )
            $$;

            CREATE OR REPLACE FUNCTION verifier_module_groupe_volume() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                m module%ROWTYPE;
                g groupe%ROWTYPE;
                p promotion%ROWTYPE;
            BEGIN
                SELECT * INTO m FROM module WHERE id = NEW.module_id;
                SELECT * INTO g FROM groupe WHERE id = NEW.groupe_id;
                SELECT * INTO p FROM promotion WHERE id = g.promotion_id;
                IF p.filiere_id IS DISTINCT FROM m.filiere_id
                   OR (p.groupes_tp_fixes AND g.module_id IS NOT NULL)
                   OR (NOT p.groupes_tp_fixes AND g.module_id IS DISTINCT FROM m.id) THEN
                    RAISE EXCEPTION 'Le groupe et le module ne sont pas compatibles' USING ERRCODE = '23514';
                END IF;
                IF NEW.volume_cm > m.volume_cm OR NEW.volume_td > m.volume_td OR NEW.volume_tp > m.volume_tp THEN
                    RAISE EXCEPTION 'Un volume de groupe ne peut pas dépasser le volume de référence du module' USING ERRCODE = '23514';
                END IF;
                IF heures_programmees_module_groupe(m.id, p.id, g.id, 'CM') > NEW.volume_cm
                   OR heures_programmees_module_groupe(m.id, p.id, g.id, 'TD') > NEW.volume_td
                   OR heures_programmees_module_groupe(m.id, p.id, g.id, 'TP') > NEW.volume_tp THEN
                    RAISE EXCEPTION 'Le volume de groupe ne peut pas être inférieur aux heures déjà programmées' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER module_groupe_volume_ck BEFORE INSERT OR UPDATE ON module_groupe_volume
                FOR EACH ROW EXECUTE FUNCTION verifier_module_groupe_volume();
            CREATE TRIGGER module_groupe_volume_updated_at BEFORE UPDATE ON module_groupe_volume
                FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

            CREATE OR REPLACE FUNCTION verifier_volume_reference_module() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM module_groupe_volume v
                     WHERE v.module_id = NEW.id
                       AND (v.volume_cm > NEW.volume_cm OR v.volume_td > NEW.volume_td OR v.volume_tp > NEW.volume_tp)
                ) THEN
                    RAISE EXCEPTION 'Les volumes de référence ne peuvent pas être inférieurs aux quotas attribués aux groupes'
                        USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER module_volume_reference_ck BEFORE UPDATE OF volume_cm, volume_td, volume_tp ON module
                FOR EACH ROW EXECUTE FUNCTION verifier_volume_reference_module();

            CREATE OR REPLACE FUNCTION verifier_salle_seance() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                s salle%ROWTYPE;
                filiere BIGINT;
            BEGIN
                IF NEW.type = 'SEANCE' AND NEW.salle_id IS NOT NULL THEN
                    SELECT * INTO s FROM salle WHERE id = NEW.salle_id;
                    IF (NEW.type_seance = 'TP' AND s.type <> 'LABO')
                       OR (NEW.type_seance IN ('CM','TD') AND s.type NOT IN ('SALLE','AMPHI','LABO')) THEN
                        RAISE EXCEPTION 'Type de salle (%) incompatible avec la séance %', s.type, NEW.type_seance USING ERRCODE = '23514';
                    END IF;
                    IF NEW.statut IN ('EN_ATTENTE','CONFIRMEE') AND NOT s.actif THEN
                        RAISE EXCEPTION 'Une séance ne peut pas réserver une salle inactive' USING ERRCODE = '23514';
                    END IF;
                    IF s.type = 'LABO' AND NEW.statut IN ('EN_ATTENTE','CONFIRMEE') THEN
                        SELECT e.filiere_id INTO filiere FROM emploi_du_temps e WHERE e.id = NEW.edt_id;
                        IF NOT EXISTS (
                            SELECT 1 FROM acces_labo a WHERE a.filiere_id = filiere AND a.salle_id = s.id
                        ) THEN
                            RAISE EXCEPTION 'Cette filière ne possède pas l’accès à ce laboratoire' USING ERRCODE = '23514';
                        END IF;
                    END IF;
                END IF;
                RETURN NEW;
            END $$;
            CREATE OR REPLACE FUNCTION verifier_seance_groupe() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                o occupation%ROWTYPE;
                g groupe%ROWTYPE;
                p promotion%ROWTYPE;
            BEGIN
                SELECT * INTO o FROM occupation WHERE id = NEW.occupation_id;
                SELECT * INTO g FROM groupe WHERE id = NEW.groupe_id;
                SELECT * INTO p FROM promotion WHERE id = o.promotion_id;
                IF o.type <> 'SEANCE' OR o.type_seance NOT IN ('CM','TD','TP') THEN
                    RAISE EXCEPTION 'Seules les séances peuvent cibler des groupes' USING ERRCODE = '23514';
                END IF;
                IF g.promotion_id IS DISTINCT FROM o.promotion_id
                   OR (p.groupes_tp_fixes AND g.module_id IS NOT NULL)
                   OR (NOT p.groupes_tp_fixes AND g.module_id IS DISTINCT FROM o.module_id) THEN
                    RAISE EXCEPTION 'Groupe incompatible avec la promotion ou le module de la séance' USING ERRCODE = '23514';
                END IF;
                IF NOT EXISTS (
                    SELECT 1 FROM module_groupe_volume v WHERE v.module_id = o.module_id AND v.groupe_id = g.id
                ) THEN
                    RAISE EXCEPTION 'Aucun volume horaire n’est défini pour ce module et ce groupe' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END $$;

            CREATE OR REPLACE FUNCTION verifier_serie_seance_groupe() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                s serie_seances%ROWTYPE;
                g groupe%ROWTYPE;
                p promotion%ROWTYPE;
            BEGIN
                SELECT * INTO s FROM serie_seances WHERE id = NEW.serie_id;
                SELECT * INTO g FROM groupe WHERE id = NEW.groupe_id;
                SELECT * INTO p FROM promotion WHERE id = s.promotion_id;
                IF g.promotion_id IS DISTINCT FROM s.promotion_id
                   OR (p.groupes_tp_fixes AND g.module_id IS NOT NULL)
                   OR (NOT p.groupes_tp_fixes AND g.module_id IS DISTINCT FROM s.module_id) THEN
                    RAISE EXCEPTION 'Le groupe ne correspond pas au module ou à la promotion de la série' USING ERRCODE = '23514';
                END IF;
                IF NOT EXISTS (
                    SELECT 1 FROM module_groupe_volume v WHERE v.module_id = s.module_id AND v.groupe_id = g.id
                ) THEN
                    RAISE EXCEPTION 'Aucun volume horaire n’est défini pour ce module et ce groupe' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END $$;

            CREATE OR REPLACE FUNCTION verifier_volume_horaire_seance() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                occupation_id_a_verifier BIGINT;
                o occupation%ROWTYPE;
                m module%ROWTYPE;
                v RECORD;
                heures_programmees NUMERIC;
                plafond INTEGER;
                nombre_groupes INTEGER := 0;
            BEGIN
                IF TG_TABLE_NAME = 'occupation' THEN
                    IF TG_OP = 'DELETE' THEN RETURN NULL; END IF;
                    occupation_id_a_verifier := NEW.id;
                ELSE
                    occupation_id_a_verifier := CASE WHEN TG_OP = 'DELETE' THEN OLD.occupation_id ELSE NEW.occupation_id END;
                END IF;
                SELECT * INTO o FROM occupation WHERE id = occupation_id_a_verifier;
                IF NOT FOUND OR o.type <> 'SEANCE' OR o.statut NOT IN ('EN_ATTENTE','CONFIRMEE') THEN RETURN NULL; END IF;
                SELECT * INTO m FROM module WHERE id = o.module_id FOR UPDATE;
                FOR v IN
                    SELECT mgv.groupe_id,
                           CASE o.type_seance
                               WHEN 'CM' THEN mgv.volume_cm
                               WHEN 'TD' THEN mgv.volume_td
                               WHEN 'TP' THEN mgv.volume_tp
                           END AS plafond
                      FROM module_groupe_volume mgv
                      JOIN groupe g ON g.id = mgv.groupe_id
                     WHERE mgv.module_id = o.module_id AND g.promotion_id = o.promotion_id
                LOOP
                    nombre_groupes := nombre_groupes + 1;
                    IF NOT EXISTS (SELECT 1 FROM seance_groupe sg WHERE sg.occupation_id = o.id)
                       OR EXISTS (
                           SELECT 1 FROM seance_groupe sg
                            WHERE sg.occupation_id = o.id AND sg.groupe_id = v.groupe_id
                       ) THEN
                        heures_programmees := heures_programmees_module_groupe(o.module_id, o.promotion_id, v.groupe_id, o.type_seance);
                        IF heures_programmees > v.plafond THEN
                            RAISE EXCEPTION 'Volume horaire % dépassé pour le groupe % (% h > % h)',
                                o.type_seance, v.groupe_id, heures_programmees, v.plafond USING ERRCODE = '23514';
                        END IF;
                    END IF;
                END LOOP;
                IF nombre_groupes = 0 THEN
                    plafond := CASE o.type_seance
                        WHEN 'CM' THEN m.volume_cm
                        WHEN 'TD' THEN m.volume_td
                        WHEN 'TP' THEN m.volume_tp
                    END;
                    SELECT COALESCE(SUM(EXTRACT(EPOCH FROM (x.fin - x.debut)) / 3600.0), 0)
                      INTO heures_programmees
                      FROM occupation x
                     WHERE x.type = 'SEANCE' AND x.statut IN ('EN_ATTENTE','CONFIRMEE')
                       AND x.module_id = o.module_id AND x.promotion_id = o.promotion_id
                       AND x.type_seance = o.type_seance;
                    IF heures_programmees > plafond THEN
                        RAISE EXCEPTION 'Volume horaire % dépassé pour ce module (% h > % h)',
                            o.type_seance, heures_programmees, plafond USING ERRCODE = '23514';
                    END IF;
                END IF;
                RETURN NULL;
            END $$;

            CREATE OR REPLACE FUNCTION verifier_capacite_occupation() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                occupation_id_a_verifier BIGINT;
                o occupation%ROWTYPE;
                capacite_salle INTEGER;
                effectif_cible INTEGER;
            BEGIN
                IF TG_TABLE_NAME = 'occupation' THEN
                    IF TG_OP = 'DELETE' THEN RETURN NULL; END IF;
                    occupation_id_a_verifier := NEW.id;
                ELSE
                    occupation_id_a_verifier := CASE WHEN TG_OP = 'DELETE' THEN OLD.occupation_id ELSE NEW.occupation_id END;
                END IF;
                SELECT * INTO o FROM occupation WHERE id = occupation_id_a_verifier;
                IF NOT FOUND OR o.type <> 'SEANCE' OR o.statut NOT IN ('EN_ATTENTE','CONFIRMEE') OR o.salle_id IS NULL THEN
                    RETURN NULL;
                END IF;
                SELECT capacite INTO capacite_salle FROM salle WHERE id = o.salle_id;
                IF EXISTS (SELECT 1 FROM seance_groupe sg WHERE sg.occupation_id = o.id) THEN
                    SELECT COUNT(DISTINCT eg.utilisateur_id) INTO effectif_cible
                      FROM seance_groupe sg JOIN etudiant_groupe eg ON eg.groupe_id = sg.groupe_id
                     WHERE sg.occupation_id = o.id;
                ELSE
                    SELECT effectif INTO effectif_cible FROM promotion WHERE id = o.promotion_id;
                END IF;
                IF capacite_salle < effectif_cible THEN
                    RAISE EXCEPTION 'La capacité de la salle (%) est inférieure à l’effectif ciblé (%)',
                        capacite_salle, effectif_cible USING ERRCODE = '23514';
                END IF;
                RETURN NULL;
            END $$;

            CREATE OR REPLACE FUNCTION verifier_capacite_groupe_etudiants() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                groupe_ids BIGINT[];
                groupe_id_a_verifier BIGINT;
                o RECORD;
                capacite_salle INTEGER;
                effectif_cible INTEGER;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    groupe_ids := ARRAY[OLD.groupe_id];
                ELSIF TG_OP = 'UPDATE' THEN
                    groupe_ids := ARRAY[OLD.groupe_id, NEW.groupe_id];
                ELSE
                    groupe_ids := ARRAY[NEW.groupe_id];
                END IF;
                FOREACH groupe_id_a_verifier IN ARRAY groupe_ids LOOP
                    FOR o IN
                        SELECT occupation.id, occupation.salle_id
                          FROM occupation
                          JOIN seance_groupe ON seance_groupe.occupation_id = occupation.id
                         WHERE seance_groupe.groupe_id = groupe_id_a_verifier
                           AND occupation.type = 'SEANCE'
                           AND occupation.statut IN ('EN_ATTENTE','CONFIRMEE')
                           AND occupation.salle_id IS NOT NULL
                    LOOP
                        SELECT capacite INTO capacite_salle FROM salle WHERE id = o.salle_id;
                        SELECT COUNT(DISTINCT eg.utilisateur_id) INTO effectif_cible
                          FROM seance_groupe sg
                          JOIN etudiant_groupe eg ON eg.groupe_id = sg.groupe_id
                         WHERE sg.occupation_id = o.id;
                        IF capacite_salle < effectif_cible THEN
                            RAISE EXCEPTION 'La capacité de la salle (%) est inférieure à l’effectif des groupes ciblés (%)',
                                capacite_salle, effectif_cible
                                USING ERRCODE = '23514';
                        END IF;
                    END LOOP;
                END LOOP;
                RETURN NULL;
            END $$;

            DROP TRIGGER IF EXISTS occupation_volume_ck ON occupation;
            DROP TRIGGER IF EXISTS seance_groupe_volume_ck ON seance_groupe;
            CREATE CONSTRAINT TRIGGER occupation_volume_ck AFTER INSERT OR UPDATE ON occupation
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION verifier_volume_horaire_seance();
            CREATE CONSTRAINT TRIGGER seance_groupe_volume_ck AFTER INSERT OR UPDATE OR DELETE ON seance_groupe
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION verifier_volume_horaire_seance();
            DROP TRIGGER IF EXISTS occupation_capacite_ck ON occupation;
            DROP TRIGGER IF EXISTS seance_groupe_capacite_ck ON seance_groupe;
            CREATE CONSTRAINT TRIGGER occupation_capacite_ck AFTER INSERT OR UPDATE ON occupation
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION verifier_capacite_occupation();
            CREATE CONSTRAINT TRIGGER seance_groupe_capacite_ck AFTER INSERT OR UPDATE OR DELETE ON seance_groupe
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION verifier_capacite_occupation();
            DROP TRIGGER IF EXISTS etudiant_groupe_capacite_ck ON etudiant_groupe;
            CREATE TRIGGER etudiant_groupe_capacite_ck AFTER INSERT OR UPDATE OR DELETE ON etudiant_groupe
                FOR EACH ROW EXECUTE FUNCTION verifier_capacite_groupe_etudiants();
            DROP TRIGGER IF EXISTS serie_seance_groupe_ck ON serie_seance_groupe;
            CREATE TRIGGER serie_seance_groupe_ck BEFORE INSERT OR UPDATE ON serie_seance_groupe
                FOR EACH ROW EXECUTE FUNCTION verifier_serie_seance_groupe();
        SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Cette migration métier doit être annulée sur PostgreSQL.');
        }

        $unrepresentableData = DB::selectOne(<<<'SQL'
            SELECT
                EXISTS (SELECT 1 FROM occupation WHERE type = 'SEANCE' AND type_seance = 'TP' AND en_ligne) AS online_tp,
                EXISTS (
                    SELECT 1 FROM occupation o
                    JOIN seance_groupe sg ON sg.occupation_id = o.id
                    WHERE o.type = 'SEANCE' AND o.type_seance IN ('CM','TD')
                ) AS grouped_cm_td,
                EXISTS (
                    SELECT 1 FROM serie_seance_groupe sg
                    JOIN serie_seances s ON s.id = sg.serie_id
                    GROUP BY sg.serie_id, s.type_seance
                    HAVING s.type_seance <> 'TP' OR COUNT(*) > 1
                ) AS complex_series,
                EXISTS (
                    SELECT 1 FROM module_groupe_volume v
                    JOIN module m ON m.id = v.module_id
                    WHERE v.volume_cm <> m.volume_cm OR v.volume_td <> m.volume_td OR v.volume_tp <> m.volume_tp
                ) AS custom_volumes
        SQL);
        if ($unrepresentableData->online_tp || $unrepresentableData->grouped_cm_td
            || $unrepresentableData->complex_series || $unrepresentableData->custom_volumes) {
            throw new RuntimeException('Rollback refusé : les séances ou quotas créés sous les nouvelles règles ne peuvent pas être représentés sans perte.');
        }

        DB::statement(<<<'SQL'
            UPDATE serie_seances s
               SET groupe_id = sg.groupe_id
              FROM serie_seance_groupe sg
             WHERE sg.serie_id = s.id AND s.type_seance = 'TP' AND s.groupe_id IS NULL
        SQL);

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS serie_seance_groupe_ck ON serie_seance_groupe;
            DROP TRIGGER IF EXISTS etudiant_groupe_capacite_ck ON etudiant_groupe;
            DROP TRIGGER IF EXISTS occupation_capacite_ck ON occupation;
            DROP TRIGGER IF EXISTS seance_groupe_capacite_ck ON seance_groupe;
            DROP TRIGGER IF EXISTS occupation_salle_ck ON occupation;
            DROP TRIGGER IF EXISTS occupation_volume_ck ON occupation;
            DROP TRIGGER IF EXISTS seance_groupe_volume_ck ON seance_groupe;
            DROP TRIGGER IF EXISTS module_groupe_volume_ck ON module_groupe_volume;
            DROP TRIGGER IF EXISTS module_groupe_volume_updated_at ON module_groupe_volume;
            DROP TRIGGER IF EXISTS module_volume_reference_ck ON module;
            DROP TRIGGER IF EXISTS module_volumes_groupes_init ON module;
            DROP TRIGGER IF EXISTS groupe_volumes_modules_init ON groupe;
            DROP FUNCTION IF EXISTS verifier_serie_seance_groupe();
            DROP FUNCTION IF EXISTS verifier_capacite_occupation();
            DROP FUNCTION IF EXISTS verifier_capacite_groupe_etudiants();
            DROP FUNCTION IF EXISTS verifier_module_groupe_volume();
            DROP FUNCTION IF EXISTS verifier_volume_reference_module();
            DROP FUNCTION IF EXISTS initialiser_volumes_groupes_module();
            DROP FUNCTION IF EXISTS initialiser_volumes_groupe_modules();
            DROP FUNCTION IF EXISTS heures_programmees_module_groupe(BIGINT, BIGINT, BIGINT, VARCHAR);
            DROP TABLE serie_seance_groupe;
            DROP TABLE module_groupe_volume;

            ALTER TABLE occupation ADD CONSTRAINT occupation_tp_presentiel_ck
                CHECK (type_seance IS DISTINCT FROM 'TP' OR en_ligne = FALSE);

            CREATE OR REPLACE FUNCTION verifier_salle_seance() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE t VARCHAR(10);
            BEGIN
                IF NEW.type = 'SEANCE' AND NEW.salle_id IS NOT NULL THEN
                    SELECT type INTO t FROM salle WHERE id = NEW.salle_id;
                    IF (NEW.type_seance = 'TP' AND t <> 'LABO')
                       OR (NEW.type_seance IN ('CM','TD') AND t NOT IN ('SALLE','AMPHI')) THEN
                        RAISE EXCEPTION 'Type de salle (%) incompatible avec la séance %', t, NEW.type_seance USING ERRCODE = '23514';
                    END IF;
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER occupation_salle_ck BEFORE INSERT OR UPDATE ON occupation
                FOR EACH ROW EXECUTE FUNCTION verifier_salle_seance();

            CREATE OR REPLACE FUNCTION verifier_seance_groupe() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE o occupation%ROWTYPE; g groupe%ROWTYPE;
            BEGIN
                SELECT * INTO o FROM occupation WHERE id = NEW.occupation_id;
                SELECT * INTO g FROM groupe WHERE id = NEW.groupe_id;
                IF o.type <> 'SEANCE' OR o.type_seance <> 'TP' THEN
                    RAISE EXCEPTION 'Seuls les TP peuvent cibler des groupes' USING ERRCODE = '23514';
                END IF;
                IF g.promotion_id IS DISTINCT FROM o.promotion_id OR (g.module_id IS NOT NULL AND g.module_id <> o.module_id) THEN
                    RAISE EXCEPTION 'Groupe incompatible avec la promotion ou le module de la séance' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END $$;

            CREATE OR REPLACE FUNCTION verifier_volume_horaire_seance() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                occupation_id_a_verifier BIGINT;
                o occupation%ROWTYPE;
                m module%ROWTYPE;
                groupe RECORD;
                heures_programmees NUMERIC;
                plafond INTEGER;
            BEGIN
                IF TG_TABLE_NAME = 'occupation' THEN
                    IF TG_OP = 'DELETE' THEN RETURN NULL; END IF;
                    occupation_id_a_verifier := NEW.id;
                ELSE
                    occupation_id_a_verifier := CASE WHEN TG_OP = 'DELETE' THEN OLD.occupation_id ELSE NEW.occupation_id END;
                END IF;
                SELECT * INTO o FROM occupation WHERE id = occupation_id_a_verifier;
                IF NOT FOUND OR o.type <> 'SEANCE' OR o.statut NOT IN ('EN_ATTENTE','CONFIRMEE') THEN RETURN NULL; END IF;
                SELECT * INTO m FROM module WHERE id = o.module_id FOR UPDATE;
                plafond := CASE o.type_seance WHEN 'CM' THEN m.volume_cm WHEN 'TD' THEN m.volume_td WHEN 'TP' THEN m.volume_tp END;
                IF o.type_seance <> 'TP' THEN
                    SELECT COALESCE(SUM(EXTRACT(EPOCH FROM (x.fin - x.debut)) / 3600.0), 0) INTO heures_programmees
                      FROM occupation x
                     WHERE x.type = 'SEANCE' AND x.statut IN ('EN_ATTENTE','CONFIRMEE')
                       AND x.module_id = o.module_id AND x.promotion_id = o.promotion_id AND x.type_seance = o.type_seance;
                    IF heures_programmees > plafond THEN
                        RAISE EXCEPTION 'Volume horaire % dépassé pour ce module (% h > % h)',
                            o.type_seance, heures_programmees, plafond USING ERRCODE = '23514';
                    END IF;
                    RETURN NULL;
                END IF;
                IF NOT EXISTS (SELECT 1 FROM groupe WHERE promotion_id = o.promotion_id) THEN
                    SELECT COALESCE(SUM(EXTRACT(EPOCH FROM (x.fin - x.debut)) / 3600.0), 0) INTO heures_programmees
                      FROM occupation x
                     WHERE x.type = 'SEANCE' AND x.statut IN ('EN_ATTENTE','CONFIRMEE')
                       AND x.module_id = o.module_id AND x.promotion_id = o.promotion_id AND x.type_seance = 'TP';
                    IF heures_programmees > plafond THEN
                        RAISE EXCEPTION 'Volume horaire TP dépassé pour ce module (% h > % h)',
                            heures_programmees, plafond USING ERRCODE = '23514';
                    END IF;
                    RETURN NULL;
                END IF;
                FOR groupe IN SELECT id FROM groupe WHERE promotion_id = o.promotion_id LOOP
                    SELECT COALESCE(SUM(EXTRACT(EPOCH FROM (x.fin - x.debut)) / 3600.0), 0) INTO heures_programmees
                      FROM occupation x
                     WHERE x.type = 'SEANCE' AND x.statut IN ('EN_ATTENTE','CONFIRMEE')
                       AND x.module_id = o.module_id AND x.promotion_id = o.promotion_id AND x.type_seance = 'TP'
                       AND (NOT EXISTS (SELECT 1 FROM seance_groupe sg WHERE sg.occupation_id = x.id)
                         OR EXISTS (SELECT 1 FROM seance_groupe sg WHERE sg.occupation_id = x.id AND sg.groupe_id = groupe.id));
                    IF heures_programmees > plafond THEN
                        RAISE EXCEPTION 'Volume horaire TP dépassé pour le groupe % (% h > % h)',
                            groupe.id, heures_programmees, plafond USING ERRCODE = '23514';
                    END IF;
                END LOOP;
                RETURN NULL;
            END $$;
            CREATE CONSTRAINT TRIGGER occupation_volume_ck AFTER INSERT OR UPDATE ON occupation
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION verifier_volume_horaire_seance();
            CREATE CONSTRAINT TRIGGER seance_groupe_volume_ck AFTER INSERT OR UPDATE OR DELETE ON seance_groupe
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION verifier_volume_horaire_seance();
        SQL);
    }
};