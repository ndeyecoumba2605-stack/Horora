-- ============================================================================
-- Plateforme de réservation de salles et gestion des emplois du temps
-- Thème 5 – Polytech Diamniadio (UAM) – Script de création PostgreSQL (v7 – avec rôle SCOLARITE)
-- Périmètre : Polytech Diamniadio uniquement (aucune gestion multi-UFR)
-- Structure : filière > promotion > groupes (TP seulement) ; volumes CM/TD/TP ;
--             modalité des disponibilités ; contrôle des quotas horaires CM/TD/TP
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

-- Groupes : uniquement pour les TP.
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

    -- un TP ne se fait jamais en ligne
    CONSTRAINT occupation_tp_presentiel_ck CHECK (type_seance IS DISTINCT FROM 'TP' OR en_ligne = FALSE),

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

-- Type de salle selon le type de séance (Polytech) : CM/TD en salle normale (ou amphi si capacité), TP en labo
CREATE OR REPLACE FUNCTION verifier_salle_seance() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    t VARCHAR(10);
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

-- Contrôle des volumes horaires distincts CM / TD / TP par module et promotion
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
        IF TG_OP = 'DELETE' THEN
            RETURN NULL;
        END IF;
        occupation_id_a_verifier := NEW.id;
    ELSIF TG_TABLE_NAME = 'seance_groupe' THEN
        IF TG_OP = 'DELETE' THEN
            occupation_id_a_verifier := OLD.occupation_id;
        ELSE
            occupation_id_a_verifier := NEW.occupation_id;
        END IF;
    END IF;

    SELECT * INTO o
      FROM occupation
     WHERE id = occupation_id_a_verifier;

    IF NOT FOUND OR o.type <> 'SEANCE' OR o.statut NOT IN ('EN_ATTENTE','CONFIRMEE') THEN
        RETURN NULL;
    END IF;

    -- Serialise les contrôles du même module pour éviter les dépassements concurrents.
    SELECT * INTO m FROM module WHERE id = o.module_id FOR UPDATE;

    plafond := CASE o.type_seance
        WHEN 'CM' THEN m.volume_cm
        WHEN 'TD' THEN m.volume_td
        WHEN 'TP' THEN m.volume_tp
    END;

    IF o.type_seance <> 'TP' THEN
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

        RETURN NULL;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM groupe WHERE promotion_id = o.promotion_id
    ) THEN
        SELECT COALESCE(SUM(EXTRACT(EPOCH FROM (x.fin - x.debut)) / 3600.0), 0)
          INTO heures_programmees
          FROM occupation x
         WHERE x.type = 'SEANCE'
           AND x.statut IN ('EN_ATTENTE','CONFIRMEE')
           AND x.module_id = o.module_id
           AND x.promotion_id = o.promotion_id
           AND x.type_seance = 'TP';

        IF heures_programmees > plafond THEN
            RAISE EXCEPTION 'Volume horaire TP dépassé pour ce module (% h > % h)',
                heures_programmees, plafond
                USING ERRCODE = '23514';
        END IF;

        RETURN NULL;
    END IF;

    FOR groupe IN
        SELECT id FROM groupe WHERE promotion_id = o.promotion_id
    LOOP
        SELECT COALESCE(SUM(EXTRACT(EPOCH FROM (x.fin - x.debut)) / 3600.0), 0)
          INTO heures_programmees
          FROM occupation x
         WHERE x.type = 'SEANCE'
           AND x.statut IN ('EN_ATTENTE','CONFIRMEE')
           AND x.module_id = o.module_id
           AND x.promotion_id = o.promotion_id
           AND x.type_seance = 'TP'
           AND (
               NOT EXISTS (
                   SELECT 1 FROM seance_groupe sg WHERE sg.occupation_id = x.id
               )
               OR EXISTS (
                   SELECT 1 FROM seance_groupe sg
                    WHERE sg.occupation_id = x.id
                      AND sg.groupe_id = groupe.id
               )
           );

        IF heures_programmees > plafond THEN
            RAISE EXCEPTION 'Volume horaire TP dépassé pour le groupe % (% h > % h)',
                groupe.id, heures_programmees, plafond
                USING ERRCODE = '23514';
        END IF;
    END LOOP;

    RETURN NULL;
END $$;
DROP TRIGGER IF EXISTS occupation_volume_ck ON occupation;
CREATE CONSTRAINT TRIGGER occupation_volume_ck
    AFTER INSERT OR UPDATE ON occupation
    DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION verifier_volume_horaire_seance();

-- Séance sans ligne ici = séance de PROMOTION ENTIÈRE (CM, TD, ou TP promo entière si capacité labo suffisante) ;
-- avec des lignes = séance divisée par groupes (TP seulement selon capacité du laboratoire).
CREATE TABLE seance_groupe (
    occupation_id  BIGINT NOT NULL REFERENCES occupation(id) ON DELETE CASCADE,
    groupe_id      BIGINT NOT NULL REFERENCES groupe(id)     ON DELETE RESTRICT,
    PRIMARY KEY (occupation_id, groupe_id)
);

CREATE OR REPLACE FUNCTION verifier_seance_groupe() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
    o occupation%ROWTYPE;
    g groupe%ROWTYPE;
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
CREATE TRIGGER seance_groupe_ck BEFORE INSERT OR UPDATE ON seance_groupe
    FOR EACH ROW EXECUTE FUNCTION verifier_seance_groupe();
CREATE CONSTRAINT TRIGGER seance_groupe_volume_ck
    AFTER INSERT OR UPDATE OR DELETE ON seance_groupe
    DEFERRABLE INITIALLY DEFERRED
    FOR EACH ROW EXECUTE FUNCTION verifier_volume_horaire_seance();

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
