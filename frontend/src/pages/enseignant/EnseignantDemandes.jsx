import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { addDays, atTime, formatDate, formatDateHeure, formatPlage, toISODate } from '../../utils/dates';
import { cibleLabel, demandeStatutBadge, demandeTypeLabel, lieuLabel, moduleLabel, typeSeance } from '../../utils/seances';

const H24 = 24 * 60 * 60 * 1000;

export default function EnseignantDemandes() {
  const { user } = useAuth();
  const toast = useToast();
  const [modal, setModal] = useState(null); // { type, seance }
  const [form, setForm] = useState({});

  const { data, loading, error, reload } = useApi(async () => {
    const now = new Date();
    const [cal, dem] = await Promise.all([
      api.get(`/calendrier/enseignants/${user.id}`, { params: { debut: now.toISOString(), fin: addDays(now, 30).toISOString() } }),
      api.get('/demandes'),
    ]);
    return { seances: cal.data.filter((s) => s.statut !== 'ANNULEE'), demandes: asList(dem.data) };
  }, [user.id]);

  function ouvrir(type, seance) {
    const start = new Date(seance.start);
    setForm({
      motif: '',
      justificatif: '',
      date: toISODate(start),
      heure_debut: start.toTimeString().slice(0, 5),
      heure_fin: new Date(seance.end).toTimeString().slice(0, 5),
    });
    setModal({ type, seance });
  }

  async function envoyer(e) {
    e.preventDefault();
    const body = { type: modal.type, seance_id: modal.seance.id, motif: form.motif };
    if (modal.type === 'CHANGEMENT') {
      body.nouveau_debut = atTime(form.date, form.heure_debut).toISOString();
      body.nouvelle_fin = atTime(form.date, form.heure_fin).toISOString();
    } else {
      body.justificatif = form.justificatif;
    }
    try {
      await api.post('/demandes', body);
      toast('Demande envoyée', modal.type === 'CHANGEMENT' ? 'Demande de changement transmise.' : 'Demande d’annulation transmise.', 'primary');
      setModal(null);
      reload();
    } catch (err) {
      toast('Demande refusée', apiErrorMessage(err), 'error');
    }
  }

  const seanceById = Object.fromEntries((data?.seances || []).map((s) => [s.id, s]));

  return (
    <>
      <PageHeader
        title="Mes demandes & créneaux"
        subtitle="Demande de changement ou d’annulation autorisée au moins 24 h avant le cours (sinon « Délai dépassé »)."
      />
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && (
        <>
          <div className="card">
            <h2 style={{ fontSize: 15, marginBottom: 10 }}>Mes séances à venir (30 jours)</h2>
            <div className="stack">
              {data.seances.length === 0 && <p className="page-sub">Aucune séance à venir.</p>}
              {data.seances.map((s) => {
                const tropTard = new Date(s.start).getTime() - Date.now() < H24;
                return (
                  <div key={s.id} className="item-box" style={{ background: tropTard ? '#F8FAFC' : '#fff' }}>
                    <div>
                      <div style={{ fontWeight: 700, fontSize: 13.5 }}>{typeSeance(s)} — {moduleLabel(s)} ({cibleLabel(s)})</div>
                      <div style={{ fontSize: 12, color: 'var(--muted)' }}>{formatDate(s.start)} • {formatPlage(s.start, s.end)} • {lieuLabel(s)}</div>
                      {tropTard && <span className="badge badge-accent" style={{ marginTop: 4 }}>Délai dépassé (&lt; 24 h)</span>}
                    </div>
                    <div className="row" style={{ gap: 6 }}>
                      <button type="button" className="btn btn-primary" disabled={tropTard} onClick={() => ouvrir('CHANGEMENT', s)}>Changer créneau</button>
                      <button type="button" className="btn btn-accent" disabled={tropTard} onClick={() => ouvrir('ANNULATION', s)}>
                        {tropTard ? 'Délai dépassé' : 'Annuler occurrence'}
                      </button>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>

          <div className="card">
            <h2 style={{ fontSize: 15, marginBottom: 10 }}>Historique de mes demandes</h2>
            <div className="stack">
              {data.demandes.length === 0 && <p className="page-sub">Aucune demande envoyée.</p>}
              {data.demandes.map((d) => (
                <div key={d.id} className="item-box">
                  <div>
                    <div className="row">
                      <span className="badge badge-neutral">{demandeTypeLabel(d.type)}</span>
                      <span className={`badge ${demandeStatutBadge(d.statut)}`}>{d.statut}</span>
                    </div>
                    <p style={{ fontSize: 13, fontWeight: 600, marginTop: 4 }}>
                      {seanceById[d.seance_id] ? moduleLabel(seanceById[d.seance_id]) : `Séance n° ${d.seance_id}`}
                    </p>
                    {d.nouveau_debut && <p style={{ fontSize: 12, color: '#475569' }}>Nouveau créneau : <strong>{formatDateHeure(d.nouveau_debut)}</strong></p>}
                    <p style={{ fontSize: 12, color: 'var(--muted)' }}>Motif : {d.motif} • Envoyée le {formatDate(d.date_demande)}</p>
                  </div>
                </div>
              ))}
            </div>
          </div>
        </>
      )}

      <Modal
        open={Boolean(modal)}
        onClose={() => setModal(null)}
        title={modal?.type === 'CHANGEMENT' ? 'Demander un changement de créneau' : 'Demander l’annulation de la séance'}
        subtitle={modal ? `${moduleLabel(modal.seance)} • ${formatDate(modal.seance.start)} ${formatPlage(modal.seance.start, modal.seance.end)}` : ''}
      >
        {modal && (
          <form className="form" onSubmit={envoyer}>
            {modal.type === 'CHANGEMENT' && (
              <div className="grid-3">
                <div><label className="label">Nouvelle date</label><input className="input" type="date" required value={form.date} onChange={(e) => setForm({ ...form, date: e.target.value })} /></div>
                <div><label className="label">Début</label><input className="input" type="time" required value={form.heure_debut} onChange={(e) => setForm({ ...form, heure_debut: e.target.value })} /></div>
                <div><label className="label">Fin</label><input className="input" type="time" required value={form.heure_fin} onChange={(e) => setForm({ ...form, heure_fin: e.target.value })} /></div>
              </div>
            )}
            <div>
              <label className="label">Motif</label>
              <input className="input" required value={form.motif} onChange={(e) => setForm({ ...form, motif: e.target.value })} placeholder="Ex. : conférence invitée, jury..." />
            </div>
            {modal.type === 'ANNULATION' && (
              <div>
                <label className="label">Justificatif (obligatoire)</label>
                <input className="input" required maxLength={255} value={form.justificatif} onChange={(e) => setForm({ ...form, justificatif: e.target.value })} placeholder="Référence ou lien du justificatif" />
              </div>
            )}
            <div className="form-actions">
              <button type="button" className="btn btn-outline" onClick={() => setModal(null)}>Fermer</button>
              <button type="submit" className={`btn ${modal.type === 'CHANGEMENT' ? 'btn-primary' : 'btn-accent'}`}>Envoyer la demande</button>
            </div>
          </form>
        )}
      </Modal>
    </>
  );
}