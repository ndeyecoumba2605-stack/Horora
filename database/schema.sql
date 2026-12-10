-- ============================================================================
-- Plateforme de réservation de salles et gestion des emplois du temps
-- Thème 5 – Polytech Diamniadio (UAM) – Script de création PostgreSQL (v8)
-- Périmètre : Polytech Diamniadio uniquement (aucune gestion multi-UFR)
-- Structure : filière > promotion > groupes ; volumes CM/TD/TP par module/groupe ;
--             modalité présentiel/en ligne ; contrôle des quotas horaires
-- Prérequis : PostgreSQL >= 12 (extension btree_gist)
-- ============================================================================
CREATE EXTENSION IF NOT EXISTS btree_gist;

-- ----------------------------------------------------------------------------
-- 0. Fonction utilitaire de mise à jour automatique de updated_at
-- ----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION maj_updated_at() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    NEW.updated_at := now();
    RETURN NEW;
END $$;

-- ----------------------------------------------------------------------------
-- 1. Tables de référence et structure académique (Polytech Diamniadio)
-- ----------------------------------------------------------------------------
CREATE TABLE autorisation (
    id          BIGSERIAL PRIMARY KEY,
    code        VARCHAR(60)  NOT NULL UNIQUE,
    libelle     VARCHAR(150) NOT NULL
);

CREATE TABLE equipement (
    id   BIGSERIAL PRIMARY KEY,
    nom  VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE salle (
    id               BIGSERIAL PRIMARY KEY,
    numero           VARCHAR(30)  NOT NULL UNIQUE,
    type             VARCHAR(10)  NOT NULL
                     CHECK (type IN ('SALLE','AMPHI','LABO','REUNION','EXAMEN')),
    capacite         INTEGER      NOT NULL CHECK (capacite > 0),
    batiment         VARCHAR(60),
    etage            INTEGER,
    indication_acces VARCHAR(255),
    accessible_pmr   BOOLEAN      NOT NULL DEFAULT FALSE,
    actif            BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at       TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE TRIGGER salle_updated_at BEFORE UPDATE ON salle
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

CREATE TABLE salle_equipement (
    salle_id       BIGINT NOT NULL REFERENCES salle(id)       ON DELETE CASCADE,
    equipement_id  BIGINT NOT NULL REFERENCES equipement(id)  ON DELETE CASCADE,
    PRIMARY KEY (salle_id, equipement_id)
);

CREATE TABLE filiere (
    id              BIGSERIAL PRIMARY KEY,
    code            VARCHAR(20)  NOT NULL UNIQUE,
    nom             VARCHAR(150) NOT NULL,
    responsable_id  BIGINT,                  -- FK ajoutée plus bas (dépendance circulaire)
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE TRIGGER filiere_updated_at BEFORE UPDATE ON filiere
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

CREATE TABLE promotion (
    id                BIGSERIAL PRIMARY KEY,
    filiere_id        BIGINT       NOT NULL REFERENCES filiere(id) ON DELETE RESTRICT,
    nom               VARCHAR(100) NOT NULL,
    annee             VARCHAR(9)   NOT NULL,                       -- ex. 2026-2027
    effectif          INTEGER      NOT NULL DEFAULT 0 CHECK (effectif >= 0),
    groupes_tp_fixes  BOOLEAN      NOT NULL DEFAULT FALSE,         -- décidé par le responsable de filière
    created_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    UNIQUE (filiere_id, nom, annee)
);
CREATE TRIGGER promotion_updated_at BEFORE UPDATE ON promotion
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

-- Trois volumes horaires distincts par module (en heures)
CREATE TABLE module (
    id              BIGSERIAL PRIMARY KEY,
    intitule        VARCHAR(200) NOT NULL,
    volume_cm       INTEGER      NOT NULL DEFAULT 0 CHECK (volume_cm >= 0),
    volume_td       INTEGER      NOT NULL DEFAULT 0 CHECK (volume_td >= 0),
    volume_tp       INTEGER      NOT NULL DEFAULT 0 CHECK (volume_tp >= 0),
    duree_seance    INTEGER      NOT NULL CHECK (duree_seance > 0),     -- en heures
    filiere_id      BIGINT       NOT NULL REFERENCES filiere(id) ON DELETE RESTRICT,
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at      TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CHECK (volume_cm + volume_td + volume_tp > 0)
);
CREATE TRIGGER module_updated_at BEFORE UPDATE ON module
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

-- Groupes fixes : module_id NULL (valables pour tous les modules de la promotion).
-- Groupes non fixes : définis par module (module_id renseigné).
CREATE TABLE groupe (
    id            BIGSERIAL PRIMARY KEY,
    nom           VARCHAR(100) NOT NULL,
    effectif      INTEGER      NOT NULL DEFAULT 0 CHECK (effectif >= 0),
    promotion_id  BIGINT       NOT NULL REFERENCES promotion(id) ON DELETE CASCADE,
    module_id     BIGINT       REFERENCES module(id) ON DELETE RESTRICT,
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX groupe_nom_unique ON groupe (promotion_id, COALESCE(module_id, 0), nom);
CREATE TRIGGER groupe_updated_at BEFORE UPDATE ON groupe
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

CREATE TABLE utilisateur (
    id                   BIGSERIAL PRIMARY KEY,
    nom                  VARCHAR(150) NOT NULL,
    prenom               VARCHAR(150),
    email                VARCHAR(190) NOT NULL UNIQUE,
    mot_de_passe         VARCHAR(255) NOT NULL,          -- hash (bcrypt/argon2), jamais en clair
    actif                BOOLEAN      NOT NULL DEFAULT TRUE,
    role                 VARCHAR(15)  NOT NULL
                         CHECK (role IN ('ADMINISTRATEUR','RESPONSABLE','ENSEIGNANT','ETUDIANT','SCOLARITE')),
    matricule            VARCHAR(30)  UNIQUE,
    est_chef_departement BOOLEAN      NOT NULL DEFAULT FALSE,
    promotion_id         BIGINT       REFERENCES promotion(id) ON DELETE SET NULL,
    created_at           TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at           TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CHECK (role = 'ETUDIANT' OR (matricule IS NULL AND promotion_id IS NULL)),
    CHECK (role = 'RESPONSABLE' OR est_chef_departement = FALSE)
);
CREATE TRIGGER utilisateur_updated_at BEFORE UPDATE ON utilisateur
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

ALTER TABLE filiere
    ADD CONSTRAINT filiere_responsable_fk
    FOREIGN KEY (responsable_id) REFERENCES utilisateur(id) ON DELETE RESTRICT;

CREATE TABLE utilisateur_autorisation (
    utilisateur_id  BIGINT NOT NULL REFERENCES utilisateur(id)   ON DELETE CASCADE,
    autorisation_id BIGINT NOT NULL REFERENCES autorisation(id)  ON DELETE CASCADE,
    PRIMARY KEY (utilisateur_id, autorisation_id)
);

-- Un étudiant peut appartenir à plusieurs groupes de TP (un par module si les groupes ne sont pas fixes)
CREATE TABLE etudiant_groupe (
    utilisateur_id  BIGINT NOT NULL REFERENCES utilisateur(id) ON DELETE CASCADE,
    groupe_id       BIGINT NOT NULL REFERENCES groupe(id)      ON DELETE CASCADE,
    PRIMARY KEY (utilisateur_id, groupe_id)
);

CREATE OR REPLACE FUNCTION verifier_etudiant_groupe() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    u utilisateur%ROWTYPE;
    g groupe%ROWTYPE;
BEGIN
    SELECT * INTO u FROM utilisateur WHERE id = NEW.utilisateur_id;
    SELECT * INTO g FROM groupe WHERE id = NEW.groupe_id;
    IF u.role <> 'ETUDIANT' OR u.promotion_id IS DISTINCT FROM g.promotion_id THEN
        RAISE EXCEPTION 'Le groupe doit appartenir à la promotion de l''étudiant' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER etudiant_groupe_ck BEFORE INSERT OR UPDATE ON etudiant_groupe
    FOR EACH ROW EXECUTE FUNCTION verifier_etudiant_groupe();

CREATE TABLE notification (
    id              BIGSERIAL PRIMARY KEY,
    message         TEXT         NOT NULL,
    type            VARCHAR(30)  NOT NULL,   -- PUBLICATION, CHANGEMENT, ANNULATION, RAPPEL, INVITATION...
    canal           VARCHAR(12)  NOT NULL DEFAULT 'APPLICATION'
                    CHECK (canal IN ('APPLICATION','EMAIL')),
    date_envoi      TIMESTAMPTZ  NOT NULL DEFAULT now(),
    lue             BOOLEAN      NOT NULL DEFAULT FALSE,
    utilisateur_id  BIGINT       NOT NULL REFERENCES utilisateur(id) ON DELETE CASCADE
);

CREATE TABLE acces_labo (
    filiere_id  BIGINT NOT NULL REFERENCES filiere(id) ON DELETE CASCADE,
    salle_id    BIGINT NOT NULL REFERENCES salle(id)   ON DELETE CASCADE,
    PRIMARY KEY (filiere_id, salle_id)
);

CREATE TABLE periode_calendrier (
    id                BIGSERIAL PRIMARY KEY,
    type              VARCHAR(10) NOT NULL CHECK (type IN ('FERIE','VACANCES','EXAMEN')),
    debut             DATE        NOT NULL,
    fin               DATE        NOT NULL,
    libelle           VARCHAR(150) NOT NULL,
    administrateur_id BIGINT      NOT NULL REFERENCES utilisateur(id) ON DELETE RESTRICT,
    CHECK (debut <= fin)
);

CREATE TABLE disponibilite (
    id            BIGSERIAL PRIMARY KEY,
    nature        VARCHAR(13) NOT NULL CHECK (nature IN ('DISPONIBLE','INDISPONIBLE')),
    modalite      VARCHAR(10) CHECK (modalite IN ('PRESENTIEL','EN_LIGNE','LES_DEUX')),  -- pour DISPONIBLE
    jour_semaine  SMALLINT    CHECK (jour_semaine BETWEEN 1 AND 7),     -- 1 = lundi (créneau récurrent)
    heure_debut   TIME,
    heure_fin     TIME,
    date_debut    DATE,                                                 -- validité, ou date de l'indisponibilité
    date_fin      DATE,
    motif         VARCHAR(255),                                         -- motif optionnel/requis côté service pour INDISPONIBLE
    enseignant_id BIGINT      NOT NULL REFERENCES utilisateur(id) ON DELETE CASCADE,
    CHECK (heure_debut IS NULL OR heure_fin IS NULL OR heure_debut < heure_fin),
    CHECK (date_debut  IS NULL OR date_fin  IS NULL OR date_debut <= date_fin),
    CHECK ((nature = 'DISPONIBLE') = (modalite IS NOT NULL)),
    CHECK (
        (nature = 'DISPONIBLE'   AND jour_semaine IS NOT NULL AND heure_debut IS NOT NULL AND heure_fin IS NOT NULL)
     OR (nature = 'INDISPONIBLE' AND date_debut IS NOT NULL AND date_fin IS NOT NULL)
    )
);

-- ----------------------------------------------------------------------------
-- 2. Emploi du temps, séries et occupations
-- ----------------------------------------------------------------------------
CREATE TABLE emploi_du_temps (
    id                BIGSERIAL PRIMARY KEY,
    semestre          VARCHAR(20) NOT NULL,
    statut            VARCHAR(10) NOT NULL DEFAULT 'BROUILLON' CHECK (statut IN ('BROUILLON','PUBLIE')),
    version           INTEGER     NOT NULL DEFAULT 1 CHECK (version >= 1),
    date_publication  DATE,
    filiere_id        BIGINT      NOT NULL REFERENCES filiere(id) ON DELETE RESTRICT,
    created_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK ((statut = 'PUBLIE') = (date_publication IS NOT NULL))
);
CREATE TRIGGER emploi_du_temps_updated_at BEFORE UPDATE ON emploi_du_temps
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

CREATE TABLE serie_seances (
    id            BIGSERIAL PRIMARY KEY,
    jour_semaine  SMALLINT    NOT NULL CHECK (jour_semaine BETWEEN 1 AND 7),
    heure_debut   TIME        NOT NULL,
    heure_fin     TIME        NOT NULL,
    date_debut    DATE        NOT NULL,
    type_seance   VARCHAR(2)  NOT NULL CHECK (type_seance IN ('CM','TD','TP')),
    module_id     BIGINT      NOT NULL REFERENCES module(id) ON DELETE RESTRICT,
    promotion_id  BIGINT      NOT NULL REFERENCES promotion(id) ON DELETE RESTRICT,
    groupe_id     BIGINT      REFERENCES groupe(id) ON DELETE RESTRICT,   -- TP par groupe : une série par groupe
    CHECK (heure_debut < heure_fin),
    CHECK (groupe_id IS NULL OR type_seance = 'TP')
);
CREATE TABLE serie_seance_groupe (
    serie_id  BIGINT NOT NULL REFERENCES serie_seances(id) ON DELETE CASCADE,
    groupe_id BIGINT NOT NULL REFERENCES groupe(id)       ON DELETE RESTRICT,
    PRIMARY KEY (serie_id, groupe_id)
);

-- Table unique : séances (type = SEANCE) et réservations (type = RESERVATION)
CREATE TABLE occupation (
    id             BIGSERIAL PRIMARY KEY,
    type           VARCHAR(11) NOT NULL CHECK (type IN ('SEANCE','RESERVATION')),
    debut          TIMESTAMPTZ NOT NULL,
    fin            TIMESTAMPTZ NOT NULL,
    statut         VARCHAR(10) NOT NULL DEFAULT 'CONFIRMEE'
                   CHECK (statut IN ('EN_ATTENTE','CONFIRMEE','REFUSEE','ANNULEE')),
    -- propres aux séances
    type_seance    VARCHAR(2)  CHECK (type_seance IN ('CM','TD','TP')),
    en_ligne       BOOLEAN     NOT NULL DEFAULT FALSE,
    module_id      BIGINT      REFERENCES module(id)          ON DELETE RESTRICT,
    promotion_id   BIGINT      REFERENCES promotion(id)       ON DELETE RESTRICT,
    edt_id         BIGINT      REFERENCES emploi_du_temps(id) ON DELETE CASCADE,
    enseignant_id  BIGINT      REFERENCES utilisateur(id)     ON DELETE RESTRICT,
    serie_id       BIGINT      REFERENCES serie_seances(id)   ON DELETE SET NULL,
    -- propres aux réservations
    motif          VARCHAR(255),
    effectif       INTEGER     CHECK (effectif IS NULL OR effectif > 0),
    demandeur_id   BIGINT      REFERENCES utilisateur(id)     ON DELETE RESTRICT,
    valide_par_id  BIGINT      REFERENCES utilisateur(id)     ON DELETE RESTRICT,
    -- commun
    salle_id       BIGINT      REFERENCES salle(id)           ON DELETE RESTRICT,
    created_at     TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at     TIMESTAMPTZ NOT NULL DEFAULT now(),

    CHECK (debut < fin),

    -- cohérence du type : séance vs réservation
    CONSTRAINT occupation_seance_ck CHECK (
        type <> 'SEANCE' OR (
            module_id IS NOT NULL AND promotion_id IS NOT NULL AND edt_id IS NOT NULL AND enseignant_id IS NOT NULL
            AND type_seance IS NOT NULL AND demandeur_id IS NULL AND motif IS NULL)
    ),
    CONSTRAINT occupation_reservation_ck CHECK (
        type <> 'RESERVATION' OR (
            demandeur_id IS NOT NULL AND motif IS NOT NULL AND salle_id IS NOT NULL
            AND module_id IS NULL AND promotion_id IS NULL AND edt_id IS NULL AND enseignant_id IS NULL
            AND serie_id IS NULL AND en_ligne = FALSE)
    ),
    -- séance en ligne : aucune salle réservée ; séance présentielle : salle obligatoire
    CONSTRAINT occupation_en_ligne_ck CHECK (
        type <> 'SEANCE' OR (en_ligne = (salle_id IS NULL))
    ),

    -- RÈGLE CRITIQUE 1 : pas de double occupation d'une même salle sur des plages chevauchantes
    CONSTRAINT occupation_salle_sans_chevauchement
        EXCLUDE USING gist (salle_id WITH =, tstzrange(debut, fin) WITH &&)
        WHERE (statut IN ('EN_ATTENTE','CONFIRMEE') AND salle_id IS NOT NULL),

    -- RÈGLE CRITIQUE 2 : un enseignant ne peut pas assurer deux séances qui se chevauchent
    CONSTRAINT occupation_enseignant_sans_chevauchement
        EXCLUDE USING gist (enseignant_id WITH =, tstzrange(debut, fin) WITH &&)
        WHERE (type = 'SEANCE' AND statut IN ('EN_ATTENTE','CONFIRMEE')),

    -- RÈGLE CRITIQUE 3 : deux TP du même module et de la même promotion ne se chevauchent pas
    CONSTRAINT occupation_tp_meme_module_sans_chevauchement
        EXCLUDE USING gist (promotion_id WITH =, module_id WITH =, tstzrange(debut, fin) WITH &&)
        WHERE (type = 'SEANCE' AND type_seance = 'TP' AND statut IN ('EN_ATTENTE','CONFIRMEE'))
);
CREATE TRIGGER occupation_updated_at BEFORE UPDATE ON occupation
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

-- Séance sans ligne ici = promotion entière ; avec des lignes = groupes ciblés.
CREATE TABLE seance_groupe (
    occupation_id  BIGINT NOT NULL REFERENCES occupation(id) ON DELETE CASCADE,
    groupe_id      BIGINT NOT NULL REFERENCES groupe(id)     ON DELETE RESTRICT,
    PRIMARY KEY (occupation_id, groupe_id)
);

-- Chaque groupe compatible dispose d'un quota indépendant par module et type de séance.
CREATE TABLE module_groupe_volume (
    id         BIGSERIAL PRIMARY KEY,
    module_id  BIGINT NOT NULL REFERENCES module(id) ON DELETE CASCADE,
    groupe_id  BIGINT NOT NULL REFERENCES groupe(id) ON DELETE CASCADE,
    volume_cm  INTEGER NOT NULL CHECK (volume_cm >= 0),
    volume_td  INTEGER NOT NULL CHECK (volume_td >= 0),
    volume_tp  INTEGER NOT NULL CHECK (volume_tp >= 0),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (module_id, groupe_id)
);
CREATE TRIGGER module_groupe_volume_updated_at BEFORE UPDATE ON module_groupe_volume
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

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

INSERT INTO module_groupe_volume (module_id, groupe_id, volume_cm, volume_td, volume_tp)
SELECT m.id, g.id, m.volume_cm, m.volume_td, m.volume_tp
  FROM module m
  JOIN promotion p ON p.filiere_id = m.filiere_id
  JOIN groupe g ON g.promotion_id = p.id
   AND ((p.groupes_tp_fixes AND g.module_id IS NULL)
     OR (NOT p.groupes_tp_fixes AND g.module_id = m.id))
ON CONFLICT (module_id, groupe_id) DO NOTHING;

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
            SELECT e.filiere_id INTO filiere
              FROM emploi_du_temps e
             WHERE e.id = NEW.edt_id;
            IF NOT EXISTS (
                SELECT 1 FROM acces_labo a WHERE a.filiere_id = filiere AND a.salle_id = s.id
            ) THEN
                RAISE EXCEPTION 'Cette filière ne possède pas l’accès à ce laboratoire' USING ERRCODE = '23514';
            END IF;
        END IF;
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER occupation_salle_ck BEFORE INSERT OR UPDATE ON occupation
    FOR EACH ROW EXECUTE FUNCTION verifier_salle_seance();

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
        SELECT 1 FROM module_groupe_volume v
         WHERE v.module_id = o.module_id AND v.groupe_id = g.id
    ) THEN
        RAISE EXCEPTION 'Aucun volume horaire n’est défini pour ce module et ce groupe' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER seance_groupe_ck BEFORE INSERT OR UPDATE ON seance_groupe
    FOR EACH ROW EXECUTE FUNCTION verifier_seance_groupe();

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
        SELECT 1 FROM module_groupe_volume v
         WHERE v.module_id = s.module_id AND v.groupe_id = g.id
    ) THEN
        RAISE EXCEPTION 'Aucun volume horaire n’est défini pour ce module et ce groupe' USING ERRCODE = '23514';
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER serie_seance_groupe_ck BEFORE INSERT OR UPDATE ON serie_seance_groupe
    FOR EACH ROW EXECUTE FUNCTION verifier_serie_seance_groupe();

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
        IF TG_OP = 'DELETE' THEN
            RETURN NULL;
        END IF;
        occupation_id_a_verifier := NEW.id;
    ELSIF TG_TABLE_NAME = 'seance_groupe' THEN
        occupation_id_a_verifier := CASE WHEN TG_OP = 'DELETE' THEN OLD.occupation_id ELSE NEW.occupation_id END;
    END IF;

    SELECT * INTO o FROM occupation WHERE id = occupation_id_a_verifier;
    IF NOT FOUND OR o.type <> 'SEANCE' OR o.statut NOT IN ('EN_ATTENTE','CONFIRMEE') THEN
        RETURN NULL;
    END IF;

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
         WHERE mgv.module_id = o.module_id
           AND g.promotion_id = o.promotion_id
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
                    o.type_seance, v.groupe_id, heures_programmees, v.plafond
                    USING ERRCODE = '23514';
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
         WHERE x.type = 'SEANCE'
           AND x.statut IN ('EN_ATTENTE','CONFIRMEE')
           AND x.module_id = o.module_id
           AND x.promotion_id = o.promotion_id
           AND x.type_seance = o.type_seance;
        IF heures_programmees > plafond THEN
            RAISE EXCEPTION 'Volume horaire % dépassé pour ce module (% h > % h)',
                o.type_seance, heures_programmees, plafond
                USING ERRCODE = '23514';
        END IF;
    END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER occupation_volume_ck
    AFTER INSERT OR UPDATE ON occupation
    DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION verifier_volume_horaire_seance();
CREATE CONSTRAINT TRIGGER seance_groupe_volume_ck
    AFTER INSERT OR UPDATE OR DELETE ON seance_groupe
    DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION verifier_volume_horaire_seance();

CREATE OR REPLACE FUNCTION verifier_capacite_occupation() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    occupation_id_a_verifier BIGINT;
    o occupation%ROWTYPE;
    capacite_salle INTEGER;
    effectif_cible INTEGER;
BEGIN
    IF TG_TABLE_NAME = 'occupation' THEN
        IF TG_OP = 'DELETE' THEN
            RETURN NULL;
        END IF;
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
              FROM seance_groupe sg
              JOIN etudiant_groupe eg ON eg.groupe_id = sg.groupe_id
         WHERE sg.occupation_id = o.id;
    ELSE
        SELECT effectif INTO effectif_cible FROM promotion WHERE id = o.promotion_id;
    END IF;
    IF capacite_salle < effectif_cible THEN
        RAISE EXCEPTION 'La capacité de la salle (%) est inférieure à l’effectif ciblé (%)',
            capacite_salle, effectif_cible
            USING ERRCODE = '23514';
    END IF;
    RETURN NULL;
END $$;
CREATE CONSTRAINT TRIGGER occupation_capacite_ck
    AFTER INSERT OR UPDATE ON occupation
    DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION verifier_capacite_occupation();
CREATE CONSTRAINT TRIGGER seance_groupe_capacite_ck
    AFTER INSERT OR UPDATE OR DELETE ON seance_groupe
    DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION verifier_capacite_occupation();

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
CREATE TRIGGER etudiant_groupe_capacite_ck
    AFTER INSERT OR UPDATE OR DELETE ON etudiant_groupe
    FOR EACH ROW EXECUTE FUNCTION verifier_capacite_groupe_etudiants();

-- Séances actives en conflit avec une cible (promotion entière si p_groupes est vide, sinon groupes) sur [p_debut, p_fin[
CREATE OR REPLACE FUNCTION etudiants_en_conflit(p_promotion BIGINT, p_groupes BIGINT[], p_debut TIMESTAMPTZ, p_fin TIMESTAMPTZ,
                                     p_exclure BIGINT DEFAULT NULL)
RETURNS SETOF BIGINT LANGUAGE sql STABLE AS $$
    SELECT o.id FROM occupation o
    WHERE o.type = 'SEANCE' AND o.statut IN ('EN_ATTENTE','CONFIRMEE')
      AND o.id IS DISTINCT FROM p_exclure
      AND tstzrange(o.debut, o.fin) && tstzrange(p_debut, p_fin)
      AND (
            ( o.promotion_id = p_promotion
              AND ( cardinality(COALESCE(p_groupes, '{}')) = 0
                    OR NOT EXISTS (SELECT 1 FROM seance_groupe sg WHERE sg.occupation_id = o.id) ) )
         OR EXISTS (
              SELECT 1 FROM seance_groupe sg
              WHERE sg.occupation_id = o.id
                AND ( sg.groupe_id = ANY(COALESCE(p_groupes, '{}'))
                      OR EXISTS (SELECT 1 FROM etudiant_groupe a
                                 JOIN etudiant_groupe b ON a.utilisateur_id = b.utilisateur_id
                                 WHERE a.groupe_id = sg.groupe_id
                                   AND b.groupe_id = ANY(COALESCE(p_groupes, '{}'))) ) )
      );
$$;

-- ----------------------------------------------------------------------------
-- 3. Demandes et propositions
-- ----------------------------------------------------------------------------
CREATE TABLE demande (
    id             BIGSERIAL PRIMARY KEY,
    type           VARCHAR(10) NOT NULL CHECK (type IN ('CHANGEMENT','ANNULATION')),
    motif          TEXT        NOT NULL,
    statut         VARCHAR(10) NOT NULL DEFAULT 'EN_ATTENTE' CHECK (statut IN ('EN_ATTENTE','ACCEPTEE','REFUSEE')),
    date_demande   TIMESTAMPTZ NOT NULL DEFAULT now(),
    nouveau_debut  TIMESTAMPTZ,
    nouvelle_fin   TIMESTAMPTZ,
    justificatif   VARCHAR(255),
    occupation_id  BIGINT      NOT NULL REFERENCES occupation(id) ON DELETE CASCADE,
    enseignant_id  BIGINT      NOT NULL REFERENCES utilisateur(id) ON DELETE RESTRICT,
    traite_par_id  BIGINT      REFERENCES utilisateur(id)          ON DELETE RESTRICT,
    created_at     TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at     TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (type <> 'CHANGEMENT' OR (nouveau_debut IS NOT NULL AND nouvelle_fin IS NOT NULL AND nouveau_debut < nouvelle_fin)),
    CHECK (type <> 'ANNULATION' OR justificatif IS NOT NULL),
    CHECK (statut <> 'ACCEPTEE' OR traite_par_id IS NOT NULL)
);
CREATE TRIGGER demande_updated_at BEFORE UPDATE ON demande
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

CREATE TABLE proposition_creneau (
    id              BIGSERIAL PRIMARY KEY,
    debut           TIMESTAMPTZ NOT NULL,
    fin             TIMESTAMPTZ NOT NULL,
    statut          VARCHAR(15) NOT NULL DEFAULT 'PROPOSE'
                    CHECK (statut IN ('PROPOSE','ACCEPTE','REFUSE','CONTRE_PROPOSE','VALIDE')),
    delai_reponse   TIMESTAMPTZ,
    occupation_id   BIGINT      NOT NULL REFERENCES occupation(id) ON DELETE CASCADE,
    enseignant_id   BIGINT      NOT NULL REFERENCES utilisateur(id) ON DELETE RESTRICT,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (debut < fin)
);
CREATE TRIGGER proposition_creneau_updated_at BEFORE UPDATE ON proposition_creneau
    FOR EACH ROW EXECUTE FUNCTION maj_updated_at();

-- ----------------------------------------------------------------------------
-- 4. Index (clés étrangères et recherches fréquentes)
-- ----------------------------------------------------------------------------
CREATE INDEX idx_utilisateur_promotion     ON utilisateur(promotion_id);
CREATE INDEX idx_promotion_filiere         ON promotion(filiere_id);
CREATE INDEX idx_etudiant_groupe_groupe    ON etudiant_groupe(groupe_id);
CREATE INDEX idx_notification_utilisateur  ON notification(utilisateur_id, lue);
CREATE INDEX idx_groupe_promotion          ON groupe(promotion_id);
CREATE INDEX idx_module_filiere            ON module(filiere_id);
CREATE INDEX idx_dispo_enseignant          ON disponibilite(enseignant_id, nature);
CREATE INDEX idx_edt_filiere               ON emploi_du_temps(filiere_id, statut);
CREATE INDEX idx_occupation_salle_debut    ON occupation(salle_id, debut);
CREATE INDEX idx_occupation_enseignant     ON occupation(enseignant_id, debut);
CREATE INDEX idx_occupation_promotion      ON occupation(promotion_id);
CREATE INDEX idx_occupation_edt            ON occupation(edt_id);
CREATE INDEX idx_occupation_serie          ON occupation(serie_id);
CREATE INDEX idx_occupation_statut         ON occupation(statut, type);
CREATE INDEX idx_occupation_conflit_etud   ON occupation(type, statut, promotion_id, debut, fin);
CREATE INDEX idx_seance_groupe_groupe      ON seance_groupe(groupe_id);
CREATE INDEX idx_demande_occupation        ON demande(occupation_id);
CREATE INDEX idx_proposition_occupation    ON proposition_creneau(occupation_id);
