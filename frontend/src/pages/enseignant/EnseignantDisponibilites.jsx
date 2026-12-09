import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import WeekNav from '../../components/ui/WeekNav';
import { ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { CRENEAUX, JOURS, addDays, formatDate, formatDayShort, startOfWeek, toISODate } from '../../utils/dates';
import { dispoPourCreneau, estPonctuelle, indispoPourDate } from '../../utils/disponibilites';

const STYLES = {
  PRESENTIEL: { bg: '#EAF6EF', border: '#86EFAC', color: '#166534', title: 'Disponible • Présentiel', sub: 'Salle physique requise' },
  EN_LIGNE: { bg: '#E3F1F8', border: '#7DD3FC', color: '#0B7DB0', title: 'Disponible • En ligne', sub: 'Aucune salle réservée' },
  LES_DEUX: { bg: '#F0FDF4', border: '#86EFAC', color: '#166534', title: 'Disponible • Les deux', sub: 'Présentiel ou en ligne' },
  INDISPO: { bg: '#F9ECE9', border: '#FCA5A5', color: '#9E5240', title: 'Indisponible', sub: '' },
  VIDE: { bg: '#fff', border: 'var(--border)', color: 'var(--muted)', title: 'À définir', sub: 'Cliquer pour choisir' },
};

// Ordre du cycle au clic : vide -> Présentiel -> En ligne -> vide
const SUIVANTE = { undefined: 'PRESENTIEL', PRESENTIEL: 'EN_LIGNE', EN_LIGNE: null, LES_DEUX: 'PRESENTIEL' };

export default function EnseignantDisponibilites() {
  const { user } = useAuth();
  const toast = useToast();
  const [weekStart, setWeekStart] = useState(startOfWeek());
  const [portee, setPortee] = useState('TOUTES'); // TOUTES | SEMAINE
  const [busy, setBusy] = useState(false);
  const [indispoOpen, setIndispoOpen] = useState(false);
  const [form, setForm] = useState({ date_debut: toISODate(new Date()), date_fin: toISODate(new Date()), motif: '' });

  const { data, loading, error, reload } = useApi(
    () => api.get(`/enseignants/${user.id}/disponibilites`).then((r) => asList(r.data)),
    [user.id],
  );

  const lundi = startOfWeek(weekStart);
  const samedi = addDays(lundi, 5);
  const dispos = data || [];
  const indispos = dispos.filter((d) => d.nature === 'INDISPONIBLE');

  // Entrée modifiée par un clic, selon la portée choisie.
  function entreeCiblee(jourIdx, cr) {
    return dispos.find(
      (d) =>
        d.nature === 'DISPONIBLE' &&
        Number(d.jour_semaine) === jourIdx + 1 &&
        String(d.heure_debut).slice(0, 5) === cr.debut &&
        (portee === 'SEMAINE'
          ? estPonctuelle(d) && String(d.date_debut).slice(0, 10) === toISODate(lundi)
          : !estPonctuelle(d)),
    ) || null;
  }

  async function cycler(jourIdx, cr) {
    if (busy) return;
    const date = addDays(lundi, jourIdx);
    const cible = entreeCiblee(jourIdx, cr);
    // En mode « cette semaine », on part de ce qui s'affiche (grille type comprise).
    const depart = cible?.modalite ?? (portee === 'SEMAINE' ? dispoPourCreneau(dispos, date, cr)?.modalite : undefined);
    const suivante = SUIVANTE[depart];
    setBusy(true);
    try {
      if (cible) await api.delete(`/disponibilites/${cible.id}`);
      if (suivante) {
        await api.post(`/enseignants/${user.id}/disponibilites`, {
          nature: 'DISPONIBLE',
          modalite: suivante,
          jour_semaine: jourIdx + 1,
          heure_debut: cr.debut,
          heure_fin: cr.fin,
          ...(portee === 'SEMAINE' ? { date_debut: toISODate(lundi), date_fin: toISODate(samedi) } : {}),
        });
      }
      toast(
        suivante === 'PRESENTIEL' ? 'Disponible en Présentiel' : suivante === 'EN_LIGNE' ? 'Disponible En ligne' : 'Créneau retiré',
        `${JOURS[jourIdx]} ${cr.label} • ${portee === 'SEMAINE' ? `semaine du ${formatDate(lundi)} seulement` : 'toutes les semaines'}`,
        suivante === 'PRESENTIEL' ? 'success' : suivante === 'EN_LIGNE' ? 'primary' : 'warning',
      );
      reload();
    } catch (e) {
      toast('Erreur', apiErrorMessage(e), 'error');
    } finally {
      setBusy(false);
    }
  }

  async function declarerIndispo(e) {
    e.preventDefault();
    try {
      await api.post(`/enseignants/${user.id}/disponibilites`, { nature: 'INDISPONIBLE', ...form });
      toast('Indisponibilité enregistrée', `${formatDate(form.date_debut)} → ${formatDate(form.date_fin)}`, 'warning');
      setIndispoOpen(false);
      setForm((f) => ({ ...f, motif: '' }));
      reload();
    } catch (err) {
      toast('Erreur', apiErrorMessage(err), 'error');
    }
  }

  async function supprimer(id) {
    try {
      await api.delete(`/disponibilites/${id}`);
      reload();
    } catch (e) {
      toast('Erreur', apiErrorMessage(e), 'error');
    }
  }

  return (
    <>
      <PageHeader
        title="Mes disponibilités (Présentiel / En ligne)"
        subtitle="Cliquez sur un créneau pour cycler : Disponible • Présentiel → Disponible • En ligne (libère les salles) → À définir."
      >
        <button type="button" className="btn btn-accent" onClick={() => setIndispoOpen(true)}>Déclarer une indisponibilité</button>
      </PageHeader>

      <div className="card row-between" style={{ padding: 14 }}>
        <WeekNav weekStart={weekStart} onChange={setWeekStart} />
        <div className="row">
          <span style={{ fontSize: 12, fontWeight: 600 }}>Un clic modifie :</span>
          <button type="button" className={`btn btn-sm ${portee === 'TOUTES' ? 'btn-primary' : 'btn-outline'}`} onClick={() => setPortee('TOUTES')}>
            Toutes les semaines
          </button>
          <button type="button" className={`btn btn-sm ${portee === 'SEMAINE' ? 'btn-primary' : 'btn-outline'}`} onClick={() => setPortee('SEMAINE')}>
            Cette semaine seulement
          </button>
        </div>
      </div>

      {loading && !data && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && (
        <>
          <div className="table-wrap">
            <table className="edt-table">
              <thead>
                <tr>
                  <th style={{ width: 125 }}>Créneau</th>
                  {JOURS.map((j, i) => (
                    <th key={j}>
                      {j} <span style={{ fontWeight: 500, color: 'var(--muted)' }}>{formatDayShort(addDays(lundi, i))}</span>
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {CRENEAUX.map((cr) => (
                  <tr key={cr.label}>
                    <td className="slot">{cr.label}</td>
                    {JOURS.map((j, di) => {
                      const date = addDays(lundi, di);
                      const indispo = indispoPourDate(dispos, date);
                      const d = dispoPourCreneau(dispos, date, cr);
                      const st = indispo ? { ...STYLES.INDISPO, sub: indispo.motif || 'Absence déclarée' } : STYLES[d?.modalite] || STYLES.VIDE;
                      return (
                        <td key={j}>
                          <button
                            type="button"
                            disabled={busy || Boolean(indispo)}
                            onClick={() => cycler(di, cr)}
                            style={{ width: '100%', textAlign: 'left', padding: 10, borderRadius: 9, background: st.bg, border: `1px solid ${st.border}`, color: st.color, cursor: indispo ? 'not-allowed' : 'pointer', fontFamily: 'inherit' }}
                          >
                            <div style={{ fontWeight: 700, fontSize: 11.5 }}>{st.title}</div>
                            <div style={{ fontSize: 10.5, marginTop: 2 }}>{st.sub}</div>
                            {!indispo && d && estPonctuelle(d) && (
                              <span className="badge badge-warning" style={{ marginTop: 4, fontSize: 10 }}>Cette semaine</span>
                            )}
                          </button>
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <p className="page-sub" style={{ fontSize: 12 }}>
            Le badge « Cette semaine » signale une disponibilité propre à cette semaine : elle remplace la grille habituelle sur ce créneau.
          </p>

          <div className="card">
            <h2 style={{ marginBottom: 10 }}>Mes indisponibilités</h2>
            <div className="stack">
              {indispos.length === 0 && <p className="page-sub">Aucune indisponibilité déclarée.</p>}
              {indispos.map((d) => (
                <div key={d.id} className="item-box" style={{ background: 'var(--accent-light)' }}>
                  <div>
                    <strong style={{ color: 'var(--accent)' }}>Indisponible du {formatDate(d.date_debut)} au {formatDate(d.date_fin)}</strong>
                    {d.motif && <p style={{ fontSize: 12, color: '#475569' }}>Motif : {d.motif}</p>}
                  </div>
                  <button type="button" className="btn btn-outline btn-sm" onClick={() => supprimer(d.id)}>Supprimer</button>
                </div>
              ))}
            </div>
          </div>
        </>
      )}

      <Modal open={indispoOpen} onClose={() => setIndispoOpen(false)} title="Déclarer une indisponibilité" subtitle="Le motif est obligatoire.">
        <form className="form" onSubmit={declarerIndispo}>
          <div className="grid-2">
            <div>
              <label className="label">Du</label>
              <input className="input" type="date" required value={form.date_debut} onChange={(e) => setForm({ ...form, date_debut: e.target.value })} />
            </div>
            <div>
              <label className="label">Au</label>
              <input className="input" type="date" required min={form.date_debut} value={form.date_fin} onChange={(e) => setForm({ ...form, date_fin: e.target.value })} />
            </div>
          </div>
          <input className="input" required placeholder="Motif obligatoire (mission, jury, colloque...)" value={form.motif} onChange={(e) => setForm({ ...form, motif: e.target.value })} />
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={() => setIndispoOpen(false)}>Annuler</button>
            <button type="submit" className="btn btn-accent">Confirmer</button>
          </div>
        </form>
      </Modal>
    </>
  );
}
