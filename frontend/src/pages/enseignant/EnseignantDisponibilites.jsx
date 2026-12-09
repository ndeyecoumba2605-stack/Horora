import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { CRENEAUX, JOURS, formatDate, toISODate } from '../../utils/dates';

const STYLES = {
  PRESENTIEL: { bg: '#EAF6EF', border: '#86EFAC', color: '#166534', title: 'Disponible • Présentiel', sub: 'Salle physique requise' },
  EN_LIGNE: { bg: '#E3F1F8', border: '#7DD3FC', color: '#0B7DB0', title: 'Disponible • En ligne', sub: 'Aucune salle réservée' },
  LES_DEUX: { bg: '#F0FDF4', border: '#86EFAC', color: '#166534', title: 'Disponible • Les deux', sub: 'Présentiel ou en ligne' },
  VIDE: { bg: '#fff', border: 'var(--border)', color: 'var(--muted)', title: 'À définir', sub: 'Cliquer pour choisir' },
};

export default function EnseignantDisponibilites() {
  const { user } = useAuth();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [indispoOpen, setIndispoOpen] = useState(false);
  const [form, setForm] = useState({ date_debut: toISODate(new Date()), date_fin: toISODate(new Date()), motif: '' });

  const { data, loading, error, reload } = useApi(
    () => api.get(`/enseignants/${user.id}/disponibilites`).then((r) => asList(r.data)),
    [user.id],
  );

  const recurrentes = (data || []).filter((d) => d.nature === 'DISPONIBLE');
  const indispos = (data || []).filter((d) => d.nature === 'INDISPONIBLE');

  function trouver(jourIdx, cr) {
    return recurrentes.find(
      (d) => Number(d.jour_semaine) === jourIdx + 1 && String(d.heure_debut).slice(0, 5) === cr.debut,
    );
  }

  // Cycle : vide -> Présentiel -> En ligne -> vide
  async function cycler(jourIdx, cr) {
    if (busy) return;
    const actuelle = trouver(jourIdx, cr);
    const suivante = !actuelle ? 'PRESENTIEL' : actuelle.modalite === 'PRESENTIEL' ? 'EN_LIGNE' : null;
    setBusy(true);
    try {
      if (actuelle) await api.delete(`/disponibilites/${actuelle.id}`);
      if (suivante) {
        await api.post(`/enseignants/${user.id}/disponibilites`, {
          nature: 'DISPONIBLE',
          modalite: suivante,
          jour_semaine: jourIdx + 1,
          heure_debut: cr.debut,
          heure_fin: cr.fin,
        });
        toast(
          suivante === 'PRESENTIEL' ? 'Disponible en Présentiel' : 'Disponible En ligne',
          `${JOURS[jourIdx]} ${cr.label}`,
          suivante === 'PRESENTIEL' ? 'success' : 'primary',
        );
      } else {
        toast('Créneau retiré', `${JOURS[jourIdx]} ${cr.label}`, 'warning');
      }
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

      {loading && !data && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && (
        <>
          <div className="table-wrap">
            <table className="edt-table">
              <thead>
                <tr>
                  <th style={{ width: 125 }}>Créneau</th>
                  {JOURS.map((j) => <th key={j}>{j}</th>)}
                </tr>
              </thead>
              <tbody>
                {CRENEAUX.map((cr) => (
                  <tr key={cr.label}>
                    <td className="slot">{cr.label}</td>
                    {JOURS.map((j, di) => {
                      const d = trouver(di, cr);
                      const st = STYLES[d?.modalite] || STYLES.VIDE;
                      return (
                        <td key={j}>
                          <button
                            type="button"
                            disabled={busy}
                            onClick={() => cycler(di, cr)}
                            style={{ width: '100%', textAlign: 'left', padding: 10, borderRadius: 9, background: st.bg, border: `1px solid ${st.border}`, color: st.color, cursor: 'pointer', fontFamily: 'inherit' }}
                          >
                            <div style={{ fontWeight: 700, fontSize: 11.5 }}>{st.title}</div>
                            <div style={{ fontSize: 10.5, marginTop: 2 }}>{st.sub}</div>
                          </button>
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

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