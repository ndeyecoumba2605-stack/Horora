import React, { useEffect, useState } from 'react';
import api, { apiErrorMessage } from '../../services/api';
import { useToast } from './Toast';
import ModuleEnseignantsModal from './ModuleEnseignantsModal';

// Résumé des enseignants rattachés au module (visible par l'admin et le responsable).
function EnseignantsRattaches({ module, peutModifier }) {
  const [liste, setListe] = useState(null);
  const [erreur, setErreur] = useState(false);
  const [ouvert, setOuvert] = useState(false);
  const [version, setVersion] = useState(0);

  useEffect(() => {
    let actif = true;
    setErreur(false);
    api
      .get(`/modules/${module.id}/enseignants`)
      .then((r) => actif && setListe(Array.isArray(r.data?.data) ? r.data.data : []))
      .catch(() => actif && setErreur(true));
    return () => {
      actif = false;
    };
  }, [module, version]); // "module" change à chaque rechargement de la liste

  return (
    <div className="vol-box">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: 6 }}>
        <span style={{ fontWeight: 700, fontSize: 12 }}>Enseignants habilités</span>
        {peutModifier && (
          <button type="button" className="btn btn-sm btn-outline" onClick={() => setOuvert(true)}>
            Gérer les enseignants
          </button>
        )}
      </div>
      {erreur && <p style={{ fontSize: 11, color: 'var(--accent)' }}>Impossible de charger les enseignants.</p>}
      {!erreur && liste === null && <p style={{ fontSize: 11, color: 'var(--muted)' }}>Chargement…</p>}
      {!erreur && liste?.length === 0 && (
        <p style={{ fontSize: 11, fontWeight: 600, color: '#926000' }}>
          Aucun enseignant rattaché : rattachez-en au moins un avant de programmer une séance.
        </p>
      )}
      {!erreur && liste?.length > 0 && (
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
          {liste.map((e) => (
            <span key={e.id} className="badge badge-neutral">
              {[e.prenom, e.nom].filter(Boolean).join(' ')} · {(e.types || []).join(' / ')}
            </span>
          ))}
        </div>
      )}
      {ouvert && (
        <ModuleEnseignantsModal
          module={module}
          onClose={() => setOuvert(false)}
          onSaved={() => setVersion((v) => v + 1)}
        />
      )}
    </div>
  );
}

function VolumeBlock({ label, hint, total, heuresProgrammees, restant }) {
  if (!total) return null;
  const programmePlanifie = Math.max(0, Number(heuresProgrammees ?? 0));
  const restantReel = Math.max(0, Number(restant ?? total));
  const programme = Math.min(total, programmePlanifie);
  const pct = Math.min(100, Math.round((programme / total) * 100));
  const full = programme >= total && restantReel <= 0;
  return (
    <div className="vol-box">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', fontSize: 12, marginBottom: 6, gap: 8 }}>
        <span style={{ fontWeight: 700 }}>
          Volume {label} <span style={{ fontWeight: 500, color: 'var(--muted)' }}>({hint})</span>
        </span>
        <strong style={{ color: full ? 'var(--accent)' : 'var(--primary)' }}>{programme} h / {total} h</strong>
      </div>
      <div className="progress-track"><div className={`progress-fill ${full ? 'full' : ''}`} style={{ width: `${pct}%` }} /></div>
      <div style={{ fontSize: 11, color: '#475569', marginTop: 6 }}>
        Restant à planifier : <strong>{restantReel} h</strong>
      </div>
      {full && <p style={{ fontSize: 11, fontWeight: 600, color: 'var(--accent)', marginTop: 4 }}>Volume horaire {label} atteint.</p>}
    </div>
  );
}

// Carte module avec volumes CM / TD / TP séparés (données de ModulePayload).
export default function ModuleVolumeCard({ module, badge, editable = false, moduleEditable = false, onSaved }) {
  const toast = useToast();
  const [volumes, setVolumes] = useState({});
  const [editingModule, setEditingModule] = useState(false);
  const [moduleDraft, setModuleDraft] = useState({
    intitule: module.intitule || '',
    volume_cm: module.volume_cm || 0,
    volume_td: module.volume_td || 0,
    volume_tp: module.volume_tp || 0,
    duree_seance: module.duree_seance || 1,
  });
  const r = module.heures_restantes || {};
  const p = module.heures_programmees || {};
  const total = (module.volume_cm || 0) + (module.volume_td || 0) + (module.volume_tp || 0);

  useEffect(() => {
    setVolumes(Object.fromEntries((module.volumes_par_groupe || []).map((group) => [
      group.groupe_id,
      {
        volume_cm: group.volume_cm_prevu,
        volume_td: group.volume_td_prevu,
        volume_tp: group.volume_tp_prevu,
      },
    ])));
    setModuleDraft({
      intitule: module.intitule || '',
      volume_cm: module.volume_cm || 0,
      volume_td: module.volume_td || 0,
      volume_tp: module.volume_tp || 0,
      duree_seance: module.duree_seance || 1,
    });
  }, [module]);

  async function enregistrerModule(event) {
    event.preventDefault();
    try {
      await api.patch(`/modules/${module.id}`, {
        intitule: moduleDraft.intitule,
        volume_cm: Number(moduleDraft.volume_cm),
        volume_td: Number(moduleDraft.volume_td),
        volume_tp: Number(moduleDraft.volume_tp),
        duree_seance: Number(moduleDraft.duree_seance),
      });
      toast('Module modifié', moduleDraft.intitule, 'success');
      setEditingModule(false);
      onSaved?.();
    } catch (error) {
      toast('Modification impossible', apiErrorMessage(error), 'error');
    }
  }

  async function enregistrerVolumes(event, groupId) {
    event.preventDefault();
    try {
      await api.patch(`/modules/${module.id}/groupes/${groupId}/volumes`, volumes[groupId]);
      const group = (module.volumes_par_groupe || []).find((item) => item.groupe_id === groupId);
      toast('Volumes mis à jour', group?.groupe_nom || `Groupe ${groupId}`, 'success');
      onSaved?.();
    } catch (error) {
      toast('Erreur', apiErrorMessage(error), 'error');
    }
  }

  return (
    <div className="card" style={{ padding: 16, display: 'flex', flexDirection: 'column', gap: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 8 }}>
        <div>
          {badge && <span className="badge badge-primary">{badge}</span>}
          <h3 style={{ fontSize: 15, fontWeight: 700, marginTop: 4 }}>{module.intitule}</h3>
          <p style={{ fontSize: 12, color: 'var(--muted)' }}>Durée d’une séance : <strong>{module.duree_seance} h</strong></p>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
          <span className="badge badge-neutral">Total : {total} h</span>
          {moduleEditable && (
            <button type="button" className="btn btn-sm btn-outline" onClick={() => setEditingModule((value) => !value)}>
              {editingModule ? 'Fermer' : 'Modifier'}
            </button>
          )}
        </div>
      </div>
      {editingModule && (
        <form className="form" onSubmit={enregistrerModule}>
          <div><label className="label">Intitulé</label><input className="input" required value={moduleDraft.intitule} onChange={(event) => setModuleDraft({ ...moduleDraft, intitule: event.target.value })} /></div>
          <div className="grid-4">
            {[['volume_cm', 'Volume CM (h)'], ['volume_td', 'Volume TD (h)'], ['volume_tp', 'Volume TP (h)'], ['duree_seance', 'Durée séance (h)']].map(([key, label]) => (
              <div key={key}>
                <label className="label">{label}</label>
                <input
                  className="input"
                  type="number"
                  min={key === 'duree_seance' ? 1 : 0}
                  required
                  value={moduleDraft[key]}
                  onChange={(event) => setModuleDraft({ ...moduleDraft, [key]: event.target.value })}
                />
              </div>
            ))}
          </div>
          <div className="form-actions" style={{ marginTop: 0 }}>
            <button type="button" className="btn btn-outline" onClick={() => setEditingModule(false)}>Annuler</button>
            <button type="submit" className="btn btn-primary">Enregistrer les modifications</button>
          </div>
        </form>
      )}
      {moduleEditable && <EnseignantsRattaches module={module} peutModifier={moduleEditable} />}
      <VolumeBlock label="CM" hint="Par groupe" total={module.volume_cm} heuresProgrammees={p.cm} restant={r.cm} />
      <VolumeBlock label="TD" hint="Par groupe" total={module.volume_td} heuresProgrammees={p.td} restant={r.td} />
      <VolumeBlock label="TP" hint="Par groupe" total={module.volume_tp} heuresProgrammees={p.tp} restant={r.tp} />
      {(module.volumes_par_groupe || []).map((group) => {
        const draft = volumes[group.groupe_id] || {};
        return (
          <section key={group.groupe_id} className="card" style={{ padding: 12 }}>
            <h4 style={{ fontSize: 13, marginBottom: 8 }}>
              {group.groupe_nom} <span style={{ color: 'var(--muted)', fontWeight: 500 }}>({group.effectif} étudiants)</span>
            </h4>
            <p style={{ fontSize: 11, color: 'var(--muted)', marginBottom: 8 }}>
              CM {group.volume_cm_programme} h programmées · {group.volume_cm_restant} h restantes
              {' | '}TD {group.volume_td_programme} h programmées · {group.volume_td_restant} h restantes
              {' | '}TP {group.volume_tp_programme} h programmées · {group.volume_tp_restant} h restantes
            </p>
            {editable && (
              <form className="form" onSubmit={(event) => enregistrerVolumes(event, group.groupe_id)}>
                <div className="grid-3">
                  {['cm', 'td', 'tp'].map((type) => (
                    <label key={type} className="label">
                      Volume {type.toUpperCase()} (h)
                      <input
                        className="input"
                        type="number"
                        min="0"
                        required
                        value={draft[`volume_${type}`] ?? 0}
                        onChange={(event) => setVolumes((current) => ({
                          ...current,
                          [group.groupe_id]: {
                            ...current[group.groupe_id],
                            [`volume_${type}`]: Number(event.target.value),
                          },
                        }))}
                      />
                    </label>
                  ))}
                </div>
                <button type="submit" className="btn btn-sm btn-outline">Enregistrer les volumes</button>
              </form>
            )}
          </section>
        );
      })}
    </div>
  );
}```

## `frontend/src/pages/shared/ModulesParFiliere.jsx` — REMPLACER

```jsx
import React, { useEffect, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { EmptyState, ErrorState, Loader } from '../../components/ui/States';
import ModuleVolumeCard from '../../components/ui/ModuleVolumeCard';
import ModuleEnseignantsModal from '../../components/ui/ModuleEnseignantsModal';

/**
 * Modules d'une filière avec volumes CM / TD / TP.
 * onlyMine = true : le responsable ne voit que les filières dont il est responsable.
 */
export default function ModulesParFiliere({ onlyMine = false }) {
  const { user } = useAuth();
  const toast = useToast();
  const [filiereId, setFiliereId] = useState('');
  const [promotionId, setPromotionId] = useState('');
  const [open, setOpen] = useState(false);
  // Module tout juste créé : on enchaîne sur le rattachement des enseignants.
  const [moduleARattacher, setModuleARattacher] = useState(null);
  const [form, setForm] = useState({ intitule: '', volume_cm: 0, volume_td: 0, volume_tp: 0, duree_seance: 2 });

  const filieres = useApi(async () => {
    const list = asList((await api.get('/filieres')).data);
    return onlyMine ? list.filter((f) => Number(f.responsable_id) === Number(user.id)) : list;
  }, [onlyMine, user.id]);

  useEffect(() => {
    if (!filiereId && filieres.data?.length) setFiliereId(String(filieres.data[0].id));
  }, [filieres.data, filiereId]);

  const promotions = useApi(
    () => (filiereId ? api.get(`/filieres/${filiereId}/promotions`).then((r) => asList(r.data)) : Promise.resolve([])),
    [filiereId],
  );

  useEffect(() => {
    const list = promotions.data || [];
    if (list.length && !list.some((p) => String(p.id) === promotionId)) setPromotionId(String(list[0].id));
    if (!list.length) setPromotionId('');
  }, [promotions.data, promotionId]);

  const modules = useApi(
    () =>
      filiereId && promotionId
        ? api.get(`/filieres/${filiereId}/modules`, { params: { promotion_id: promotionId } }).then((r) => asList(r.data))
        : Promise.resolve([]),
    [filiereId, promotionId],
  );

  async function ajouterModule(e) {
    e.preventDefault();
    try {
      const { data: cree } = await api.post(`/filieres/${filiereId}/modules`, {
        ...form,
        volume_cm: Number(form.volume_cm),
        volume_td: Number(form.volume_td),
        volume_tp: Number(form.volume_tp),
        duree_seance: Number(form.duree_seance),
      });
      toast('Module ajouté', `${form.intitule} : rattachez maintenant ses enseignants.`, 'success');
      setOpen(false);
      if (cree?.id) setModuleARattacher(cree);
      setForm({ intitule: '', volume_cm: 0, volume_td: 0, volume_tp: 0, duree_seance: 2 });
      modules.reload();
    } catch (err) {
      toast('Erreur', apiErrorMessage(err), 'error');
    }
  }

  if (filieres.loading) return <Loader />;
  if (filieres.error) return <ErrorState error={filieres.error} onRetry={filieres.reload} />;
  if (!filieres.data.length) {
    return <EmptyState title="Aucune filière" message={onlyMine ? 'Aucune filière ne vous est attribuée.' : 'Créez d’abord une filière.'} />;
  }

  return (
    <>
      <div className="card row-between" style={{ padding: 14 }}>
        <div className="row">
          <select className="select select-auto" value={filiereId} onChange={(e) => { setFiliereId(e.target.value); setPromotionId(''); }}>
            {filieres.data.map((f) => <option key={f.id} value={f.id}>{f.code ? `${f.code} — ` : ''}{f.nom}</option>)}
          </select>
          <select className="select select-auto" value={promotionId} onChange={(e) => setPromotionId(e.target.value)} disabled={!promotions.data?.length}>
            {(promotions.data || []).map((p) => <option key={p.id} value={p.id}>{p.nom} ({p.annee})</option>)}
            {!promotions.data?.length && <option value="">Aucune promotion</option>}
          </select>
        </div>
        <button type="button" className="btn btn-primary" onClick={() => setOpen(true)} disabled={!filiereId}>+ Ajouter un module</button>
      </div>

      {modules.loading && <Loader />}
      {modules.error && <ErrorState error={modules.error} onRetry={modules.reload} />}
      {modules.data && !modules.data.length && <EmptyState title="Aucun module" message={promotionId ? 'Cette filière n’a pas encore de module.' : 'Ajoutez une promotion pour voir les volumes.'} />}
      {modules.data && modules.data.length > 0 && (
        <div className="grid-2">
          {modules.data.map((m) => (
            <ModuleVolumeCard
              key={m.id}
              module={m}
              badge={`Module n° ${m.id}`}
              editable={onlyMine && user.role === 'RESPONSABLE'}
              moduleEditable={user.role === 'ADMINISTRATEUR' || (onlyMine && user.role === 'RESPONSABLE')}
              onSaved={modules.reload}
            />
          ))}
        </div>
      )}

      {moduleARattacher && (
        <ModuleEnseignantsModal
          module={moduleARattacher}
          onClose={() => setModuleARattacher(null)}
          onSaved={modules.reload}
        />
      )}

      <Modal open={open} onClose={() => setOpen(false)} title="Ajouter un module" subtitle="Volumes horaires distincts CM / TD / TP.">
        <form className="form" onSubmit={ajouterModule}>
          <div><label className="label">Intitulé</label><input className="input" required value={form.intitule} onChange={(e) => setForm({ ...form, intitule: e.target.value })} /></div>
          <div className="grid-4">
            {[['volume_cm', 'Volume CM (h)'], ['volume_td', 'Volume TD (h)'], ['volume_tp', 'Volume TP (h)'], ['duree_seance', 'Durée séance (h)']].map(([k, l]) => (
              <div key={k}><label className="label">{l}</label><input className="input" type="number" min={k === 'duree_seance' ? 1 : 0} required value={form[k]} onChange={(e) => setForm({ ...form, [k]: e.target.value })} /></div>
            ))}
          </div>
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={() => setOpen(false)}>Annuler</button>
            <button type="submit" className="btn btn-primary">Enregistrer</button>
          </div>
        </form>
      </Modal>
    </>
  );
}```

## `frontend/src/pages/responsable/NouvelleSeanceModal.jsx` — REMPLACER

```jsx
import React, { useEffect, useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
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
export default function NouvelleSeanceModal({ edt, promotion, date, creneau, modules, groupes, enseignantParDefaut, dispos, onClose, onCreated }) {
  const toast = useToast();
  const [form, setForm] = useState({
    module_id: modules[0] ? String(modules[0].id) : '',
    type_seance: 'CM',
    enseignant_id: enseignantParDefaut || '',
    modalite: 'PRESENTIEL',
    salle_id: '',
    groupe_ids: [],
  });
  const [sallesLibres, setSallesLibres] = useState([]);
  const [dispoEns, setDispoEns] = useState(dispos);
  const [erreurs, setErreurs] = useState([]);
  const [envoi, setEnvoi] = useState(false);
  const [serieHebdomadaire, setSerieHebdomadaire] = useState(false);
  // Enseignants habilités pour le module et le type choisis (null = chargement).
  const [habilites, setHabilites] = useState(null);
  const [erreurHabilites, setErreurHabilites] = useState('');
  const [versionHabilites, setVersionHabilites] = useState(0);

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

  // Seuls les enseignants rattachés au module pour ce type de séance sont proposés.
  useEffect(() => {
    if (!form.module_id) {
      setHabilites([]);
      return undefined;
    }
    let actif = true;
    setHabilites(null);
    setErreurHabilites('');
    api
      .get(`/modules/${form.module_id}/enseignants`, { params: { type_seance: form.type_seance } })
      .then((r) => {
        if (!actif) return;
        const list = asList(r.data);
        setHabilites(list);
        setForm((f) => {
          if (list.some((u) => String(u.id) === f.enseignant_id)) return f;
          const parDefaut = list.find((u) => String(u.id) === String(enseignantParDefaut));
          return { ...f, enseignant_id: parDefaut ? String(parDefaut.id) : (list[0] ? String(list[0].id) : '') };
        });
      })
      .catch((err) => {
        if (!actif) return;
        setHabilites([]);
        setErreurHabilites(apiErrorMessage(err));
        setForm((f) => ({ ...f, enseignant_id: '' }));
      });
    return () => {
      actif = false;
    };
  }, [form.module_id, form.type_seance, versionHabilites]);

  // Le mode en ligne ne réserve jamais de salle.
  useEffect(() => {
    if (enLigne && form.salle_id) setForm((f) => ({ ...f, salle_id: '' }));
  }, [enLigne]);

  // Disponibilités de l'enseignant choisi.
  useEffect(() => {
    if (!form.enseignant_id) {
      setDispoEns([]);
      return;
    }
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
    if (form.enseignant_id) {
      const indispo = indispoPourDate(dispoEns, date);
      if (indispo) list.push({ niveau: 'error', texte: `Indisponibilité déclarée par l’enseignant${indispo.motif ? ` : « ${indispo.motif} »` : ''}.` });
      const d = dispoPourCreneau(dispoEns, date, creneau);
      if (!indispo && !d) list.push({ niveau: 'warning', texte: 'Créneau hors disponibilité déclarée par l’enseignant.' });
      if (d && d.modalite !== 'LES_DEUX' && d.modalite !== form.modalite) {
        list.push({ niveau: 'warning', texte: `Attention modalité : l’enseignant s’est déclaré disponible « ${d.modalite === 'EN_LIGNE' ? 'En ligne uniquement' : 'Présentiel uniquement'} » sur ce créneau.` });
      }
    }
    if (!enLigne && !sallesLibres.length) list.push({ niveau: 'error', texte: 'Aucune salle libre adaptée sur ce créneau.' });
    if (!form.groupe_ids.length && groupesCompatibles.length) list.push({ niveau: 'warning', texte: 'Aucun groupe choisi : la séance concernera toute la promotion.' });
    return list;
  }, [module, type, duree, dispoEns, form.enseignant_id, form.modalite, form.type_seance, form.groupe_ids, sallesLibres, enLigne, groupesCompatibles.length]);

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
      // 422 ENSEIGNANT_NON_HABILITE : le rattachement a changé entre-temps, on recharge la liste.
      if (err?.response?.status === 422 && err.response.data?.code === 'ENSEIGNANT_NON_HABILITE') {
        setErreurs([err.response.data.message || apiErrorMessage(err)]);
        setVersionHabilites((v) => v + 1);
        return;
      }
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
            <select
              className="select"
              required
              value={form.enseignant_id}
              disabled={!habilites?.length}
              onChange={(e) => setForm({ ...form, enseignant_id: e.target.value })}
            >
              {habilites === null && <option value="">Chargement…</option>}
              {habilites?.length === 0 && <option value="">Aucun enseignant habilité</option>}
              {(habilites || []).map((u) => <option key={u.id} value={u.id}>{[u.prenom, u.nom].filter(Boolean).join(' ')}</option>)}
            </select>
            <p className="page-sub">Enseignants rattachés au module en {form.type_seance}.</p>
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

        {habilites?.length === 0 && (
          <div className="alert alert-error">
            {erreurHabilites || (
              <>
                Aucun enseignant n’est habilité en {form.type_seance} pour {module?.intitule || 'ce module'}.{' '}
                Rattachez-en un dans <Link to="/responsable/modules">Modules (CM / TD / TP)</Link> avant de programmer une séance.
              </>
            )}
          </div>
        )}
        {avertissements.map((a) => (
          <div key={a.texte} className={`alert ${a.niveau === 'error' ? 'alert-error' : 'alert-warning'}`}>{a.texte}</div>
        ))}
        {erreurs.map((m) => <div key={m} className="alert alert-error"><strong>Refusé par le serveur :</strong> {m}</div>)}

        <div className="form-actions">
          <button type="button" className="btn btn-outline" onClick={onClose}>Annuler</button>
          <button type="submit" className="btn btn-primary" disabled={envoi || !form.module_id || !form.enseignant_id || (!enLigne && !form.salle_id)}>
            {envoi ? 'Enregistrement…' : 'Planifier la séance'}
          </button>
        </div>
      </form>
    </Modal>
  );
}
