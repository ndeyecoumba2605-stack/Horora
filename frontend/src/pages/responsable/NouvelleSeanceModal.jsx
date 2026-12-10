import React, { useEffect, useMemo, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { JOURS, atTime, dayIndex, formatDate, toISODate } from '../../utils/dates';
import { dispoPourCreneau, indispoPourDate } from '../../utils/disponibilites';

const TYPES = [
  { key: 'CM', label: 'CM — Cours magistral', vol: 'volume_cm', rest: 'cm' },
  { key: 'TD', label: 'TD — Travaux dirigés', vol: 'volume_td', rest: 'td' },
  { key: 'TP', label: 'TP — Travaux pratiques', vol: 'volume_tp', rest: 'tp' },
];

/**
 * Création d'une séance avec contrôle en direct :
 * volumes CM/TD/TP, disponibilité et modalité de l'enseignant, salles libres.
 * Les conflits définitifs (salle, enseignant, étudiants) sont vérifiés par l'API (409).
 */
export default function NouvelleSeanceModal({ edt, promotion, date, creneau, modules, enseignants, groupes, enseignantParDefaut, dispos, onClose, onCreated }) {
  const toast = useToast();
  const [form, setForm] = useState({
    module_id: modules[0] ? String(modules[0].id) : '',
    type_seance: 'CM',
    enseignant_id: enseignantParDefaut || (enseignants[0] ? String(enseignants[0].id) : ''),
    modalite: 'PRESENTIEL',
    salle_id: '',
    groupe_ids: [],
  });
  const [sallesLibres, setSallesLibres] = useState([]);
  const [dispoEns, setDispoEns] = useState(dispos);
  const [erreurs, setErreurs] = useState([]);
  const [envoi, setEnvoi] = useState(false);
  const [serieHebdomadaire, setSerieHebdomadaire] = useState(false);

  const module = modules.find((m) => String(m.id) === form.module_id);
  const groupesCompatibles = useMemo(
    () => groupes.filter((g) => (
      promotion?.groupes_tp_fixes
        ? !g.module_id
        : Number(g.module_id) === Number(module?.id)
    )),
    [groupes, promotion?.groupes_tp_fixes, module?.id],
  );
  const type = TYPES.find((t) => t.key === form.type_seance);
  const duree = Number(module?.duree_seance) || 2;
  const debut = atTime(date, creneau.debut);
  const fin = new Date(debut.getTime() + duree * 3600 * 1000);
  const enLigne = form.modalite === 'EN_LIGNE';

  function volumeRestant(typeKey) {
    if (!module) return 0;
    const volumes = module.volumes_par_groupe || [];
    const cibles = form.groupe_ids.length
      ? volumes.filter((g) => form.groupe_ids.includes(g.groupe_id))
      : volumes;
    return cibles.length
      ? Math.min(...cibles.map((g) => Number(g[`volume_${typeKey}_restant`] || 0)))
      : Number(module.heures_restantes?.[typeKey] ?? 0);
  }

  // Types possibles pour le module choisi (volume > 0).
  const typesDispo = TYPES.filter((t) => !module || Number(module[t.vol]) > 0);
  useEffect(() => {
    if (typesDispo.length && !typesDispo.some((t) => t.key === form.type_seance)) {
      setForm((f) => ({ ...f, type_seance: typesDispo[0].key }));
    }
    setForm((f) => ({ ...f, groupe_ids: [] }));
  }, [form.module_id]);

  // Le mode en ligne ne réserve jamais de salle.
  useEffect(() => {
    if (enLigne && form.salle_id) setForm((f) => ({ ...f, salle_id: '' }));
  }, [enLigne]);

  // Disponibilités de l'enseignant choisi.
  useEffect(() => {
    if (!form.enseignant_id) return;
    if (form.enseignant_id === enseignantParDefaut) {
      setDispoEns(dispos);
      return;
    }
    api.get(`/enseignants/${form.enseignant_id}/disponibilites`).then((r) => setDispoEns(asList(r.data))).catch(() => setDispoEns([]));
  }, [form.enseignant_id]);

  // Salles libres sur le créneau (si présentiel).
  useEffect(() => {
    if (enLigne) {
      setSallesLibres([]);
      return;
    }
    const params = { debut: debut.toISOString(), fin: fin.toISOString() };
    if (form.type_seance === 'TP') params.type = 'LABO';
    params.type_seance = form.type_seance;
    if (edt?.filiere_id) params.filiere_id = edt.filiere_id;
    if (form.groupe_ids.length) {
      params.groupe_ids = form.groupe_ids;
      params.promotion_id = promotion.id;
      params.module_id = module.id;
    } else if (promotion?.effectif > 0) {
      params.effectif = promotion.effectif;
    }
    api
      .get('/salles/libres', { params })
      .then((r) => {
        const list = asList(r.data);
        setSallesLibres(list);
        setForm((f) => (list.some((s) => String(s.id) === f.salle_id) ? f : { ...f, salle_id: list[0] ? String(list[0].id) : '' }));
      })
      .catch(() => setSallesLibres([]));
  }, [form.type_seance, form.modalite, form.module_id, form.groupe_ids, date, creneau.debut, groupesCompatibles]);

  // Avertissements calculés côté écran (les blocages définitifs viennent de l'API).
  const avertissements = useMemo(() => {
    const list = [];
    if (module && type) {
      const restant = volumeRestant(type.rest);
      if (restant < duree) list.push({ niveau: 'error', texte: `Volume horaire ${type.key} atteint pour au moins un groupe concerné par ${module.intitule} (${restant} h restantes, séance de ${duree} h).` });
    }
    const indispo = indispoPourDate(dispoEns, date);
    if (indispo) list.push({ niveau: 'error', texte: `Indisponibilité déclarée par l’enseignant${indispo.motif ? ` : « ${indispo.motif} »` : ''}.` });
    const d = dispoPourCreneau(dispoEns, date, creneau);
    if (!indispo && !d) list.push({ niveau: 'warning', texte: 'Créneau hors disponibilité déclarée par l’enseignant.' });
    if (d && d.modalite !== 'LES_DEUX' && d.modalite !== form.modalite) {
      list.push({ niveau: 'warning', texte: `Attention modalité : l’enseignant s’est déclaré disponible « ${d.modalite === 'EN_LIGNE' ? 'En ligne uniquement' : 'Présentiel uniquement'} » sur ce créneau.` });
    }
    if (!enLigne && !sallesLibres.length) list.push({ niveau: 'error', texte: 'Aucune salle libre adaptée sur ce créneau.' });
    if (!form.groupe_ids.length && groupesCompatibles.length) list.push({ niveau: 'warning', texte: 'Aucun groupe choisi : la séance concernera toute la promotion.' });
    return list;
  }, [module, type, duree, dispoEns, form.modalite, form.type_seance, form.groupe_ids, sallesLibres, enLigne, groupesCompatibles.length]);

  function toggleGroupe(id) {
    setForm((f) => ({
      ...f,
      groupe_ids: f.groupe_ids.includes(id)
        ? f.groupe_ids.filter((g) => g !== id)
        : [...f.groupe_ids, id],
    }));
  }

  async function soumettre(e) {
    e.preventDefault();
    setErreurs([]);
    setEnvoi(true);
    const body = {
      module_id: Number(form.module_id),
      enseignant_id: Number(form.enseignant_id),
      promotion_id: Number(promotion.id),
      type_seance: form.type_seance,
      en_ligne: enLigne,
      salle_id: enLigne ? null : Number(form.salle_id) || null,
      debut: debut.toISOString(),
      fin: fin.toISOString(),
    };
    try {
      if (serieHebdomadaire) {
        const heureFin = fin.toTimeString().slice(0, 5);
        const serieBody = {
          module_id: body.module_id,
          enseignant_id: body.enseignant_id,
          promotion_id: body.promotion_id,
          type_seance: body.type_seance,
          en_ligne: body.en_ligne,
          salle_id: body.salle_id,
          jour_semaine: dayIndex(date) + 1,
          heure_debut: creneau.debut,
          heure_fin: heureFin,
          date_debut: toISODate(date),
        };
        if (form.groupe_ids.length) serieBody.groupe_ids = form.groupe_ids;
        await api.post(`/emplois-du-temps/${edt.id}/series`, serieBody);
      } else {
        if (form.groupe_ids.length) body.groupe_ids = form.groupe_ids;
        await api.post(`/emplois-du-temps/${edt.id}/seances`, body);
      }
      toast(
        serieHebdomadaire ? 'Série planifiée' : 'Séance planifiée',
        `${module?.intitule} • ${JOURS[dayIndex(date)]} ${creneau.label}`,
        'success',
      );
      onCreated();
    } catch (err) {
      const conflits = err?.response?.data?.conflits;
      setErreurs(Array.isArray(conflits) && conflits.length ? conflits.map((c) => c.message) : [apiErrorMessage(err)]);
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <Modal open onClose={onClose} title="Nouvelle séance" subtitle={`${JOURS[dayIndex(date)]} ${formatDate(date)} • ${creneau.debut} (durée ${duree} h) • ${promotion?.nom || ''}`} width={620}>
      <form className="form" onSubmit={soumettre}>
        <div className="grid-2">
          <div>
            <label className="label">Module</label>
            <select className="select" required value={form.module_id} onChange={(e) => setForm({ ...form, module_id: e.target.value })}>
              {modules.map((m) => <option key={m.id} value={m.id}>{m.intitule}</option>)}
            </select>
          </div>
          <div>
            <label className="label">Type de séance</label>
            <select className="select" value={form.type_seance} onChange={(e) => setForm({ ...form, type_seance: e.target.value })}>
              {typesDispo.map((t) => (
                <option key={t.key} value={t.key}>
                  {t.label}{module ? ` (${volumeRestant(t.rest)} h restantes)` : ''}
                </option>
              ))}
            </select>
          </div>
          <div>
            <label className="label">Enseignant</label>
            <select className="select" required value={form.enseignant_id} onChange={(e) => setForm({ ...form, enseignant_id: e.target.value })}>
              {enseignants.map((u) => <option key={u.id} value={u.id}>{[u.prenom, u.nom].filter(Boolean).join(' ')}</option>)}
            </select>
          </div>
          <div>
            <label className="label">Modalité</label>
            <select className="select" value={form.modalite} onChange={(e) => setForm({ ...form, modalite: e.target.value })}>
              <option value="PRESENTIEL">Présentiel (salle réservée)</option>
              <option value="EN_LIGNE">En ligne (aucune salle)</option>
            </select>
          </div>
        </div>

        <label className="row" style={{ justifyContent: 'flex-start' }}>
          <input
            type="checkbox"
            checked={serieHebdomadaire}
            onChange={(e) => {
              setSerieHebdomadaire(e.target.checked);
            }}
          />
          <span>Créer une série hebdomadaire jusqu’à épuisement du volume horaire restant</span>
        </label>

        {!enLigne && (
          <div>
            <label className="label">Salle libre{form.type_seance === 'TP' ? ' (laboratoire)' : ''}</label>
            <select className="select" required value={form.salle_id} onChange={(e) => setForm({ ...form, salle_id: e.target.value })}>
              {sallesLibres.length === 0 && <option value="">Aucune salle libre</option>}
              {sallesLibres.map((s) => <option key={s.id} value={s.id}>{s.numero} — {s.capacite} places{s.batiment ? ` • ${s.batiment}` : ''}</option>)}
            </select>
          </div>
        )}

        {groupesCompatibles.length > 0 && (
          <div>
            <label className="label">Groupes concernés</label>
            <div className="row">
              {groupesCompatibles.map((g) => (
                <label key={g.id} className={`btn btn-sm ${form.groupe_ids.includes(g.id) ? 'btn-soft' : 'btn-outline'}`}>
                  <input type="checkbox" style={{ display: 'none' }} checked={form.groupe_ids.includes(g.id)} onChange={() => toggleGroupe(g.id)} />
                  {g.nom}
                </label>
              ))}
            </div>
            <p className="page-sub">Sans groupe sélectionné, la séance concerne toute la promotion.</p>
          </div>
        )}

        {avertissements.map((a) => (
          <div key={a.texte} className={`alert ${a.niveau === 'error' ? 'alert-error' : 'alert-warning'}`}>{a.texte}</div>
        ))}
        {erreurs.map((m) => <div key={m} className="alert alert-error"><strong>Refusé par le serveur :</strong> {m}</div>)}

        <div className="form-actions">
          <button type="button" className="btn btn-outline" onClick={onClose}>Annuler</button>
          <button type="submit" className="btn btn-primary" disabled={envoi || !form.module_id || (!enLigne && !form.salle_id)}>
            {envoi ? 'Enregistrement…' : 'Planifier la séance'}
          </button>
        </div>
      </form>
    </Modal>
  );
}
