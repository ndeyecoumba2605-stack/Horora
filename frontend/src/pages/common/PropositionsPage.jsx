import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { atTime, formatDateHeure, formatPlage, toISODate } from '../../utils/dates';

function dateHeure(value) {
  const date = new Date(value);
  return { date: toISODate(date), time: date.toTimeString().slice(0, 5) };
}

function debutEtFin(date, heureDebut, heureFin) {
  return {
    debut: atTime(date, heureDebut).toISOString(),
    fin: atTime(date, heureFin).toISOString(),
  };
}

export default function PropositionsPage() {
  const { user } = useAuth();
  const toast = useToast();
  const isResponsable = user?.role === 'RESPONSABLE';
  const [busyId, setBusyId] = useState(null);
  const [counter, setCounter] = useState(null);
  const [createForm, setCreateForm] = useState({ seance_id: '', date: '', heure_debut: '', heure_fin: '' });
  const [counterForm, setCounterForm] = useState({ date: '', heure_debut: '', heure_fin: '' });

  const { data, loading, error, reload } = useApi(async () => {
    const propositions = asList((await api.get('/propositions')).data);
    let seances = [];
    if (isResponsable) {
      const emplois = asList((await api.get('/emplois-du-temps')).data);
      const details = await Promise.all(emplois.map((emploi) => api.get(`/emplois-du-temps/${emploi.id}`).then((r) => r.data).catch(() => null)));
      seances = details.filter(Boolean).flatMap((emploi) => emploi.seances || []);
    } else {
      const ids = [...new Set(propositions.map((p) => p.seance_id))];
      seances = (await Promise.all(ids.map((id) => api.get(`/seances/${id}`).then((r) => r.data).catch(() => null)))).filter(Boolean);
    }
    return {
      propositions,
      seances: Object.fromEntries(seances.map((seance) => [seance.id, seance])),
    };
  }, [isResponsable]);

  const selectedSeance = data?.seances?.[Number(createForm.seance_id)];

  function choisirSeance(id) {
    const seance = data?.seances?.[Number(id)];
    const debut = seance ? dateHeure(seance.debut) : { date: '', time: '' };
    const fin = seance ? dateHeure(seance.fin) : { date: '', time: '' };
    setCreateForm({ seance_id: id, date: debut.date, heure_debut: debut.time, heure_fin: fin.time });
  }

  async function creer(event) {
    event.preventDefault();
    if (!selectedSeance) return;
    setBusyId('create');
    try {
      await api.post('/propositions', {
        seance_id: selectedSeance.id,
        enseignant_id: selectedSeance.enseignant_id,
        ...debutEtFin(createForm.date, createForm.heure_debut, createForm.heure_fin),
      });
      toast('Proposition envoyée', 'L’enseignant concerné a été notifié.', 'success');
      setCreateForm({ seance_id: '', date: '', heure_debut: '', heure_fin: '' });
      reload();
    } catch (requestError) {
      toast('Proposition impossible', apiErrorMessage(requestError), 'error');
    } finally {
      setBusyId(null);
    }
  }

  function ouvrirContreProposition(proposition) {
    const debut = dateHeure(proposition.debut);
    const fin = dateHeure(proposition.fin);
    setCounterForm({ date: debut.date, heure_debut: debut.time, heure_fin: fin.time });
    setCounter(proposition);
  }

  async function agir(proposition, action) {
    setBusyId(proposition.id);
    try {
      if (action === 'contre-proposer') {
        await api.post(`/propositions/${proposition.id}/refuser`, {
          contre_debut: atTime(counterForm.date, counterForm.heure_debut).toISOString(),
          contre_fin: atTime(counterForm.date, counterForm.heure_fin).toISOString(),
        });
        setCounter(null);
        toast('Contre-proposition envoyée', 'Le responsable de filière a été notifié.', 'success');
      } else if (action === 'refuser-contre-proposition') {
        await api.post(`/propositions/${proposition.id}/refuser-contre-proposition`);
        toast('Contre-proposition refusée', 'L’enseignant concerné a été notifié.', 'success');
      } else {
        await api.post(`/propositions/${proposition.id}/${action}`);
        toast(
          action === 'accepter' ? 'Créneau accepté' : 'Contre-proposition validée',
          action === 'accepter'
            ? 'Le responsable de filière a été notifié.'
            : 'Les étudiants et autres destinataires concernés ont été notifiés.',
          'success',
        );
      }
      reload();
    } catch (requestError) {
      toast('Action impossible', apiErrorMessage(requestError), 'error');
    } finally {
      setBusyId(null);
    }
  }

  const propositions = data?.propositions || [];
  const seances = data?.seances || {};

  return (
    <>
      <PageHeader
        title="Propositions de créneaux"
        subtitle={isResponsable
          ? 'Proposez un créneau à un enseignant et validez ou refusez ses contre-propositions.'
          : 'Consultez les créneaux proposés et répondez au responsable de filière.'}
      />
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}

      {isResponsable && data && (
        <form className="card form" onSubmit={creer}>
          <h2 style={{ fontSize: 15 }}>Proposer un créneau</h2>
          <div>
            <label className="label">Séance</label>
            <select className="select" required value={createForm.seance_id} onChange={(event) => choisirSeance(event.target.value)}>
              <option value="">Sélectionner une séance</option>
              {Object.values(seances).filter((seance) => seance.statut !== 'ANNULEE').map((seance) => (
                <option key={seance.id} value={seance.id}>
                  {seance.type_seance} • module {seance.module_id} • {formatDateHeure(seance.debut)}
                </option>
              ))}
            </select>
          </div>
          {selectedSeance && (
            <div className="grid-3">
              <div><label className="label">Nouvelle date</label><input className="input" type="date" required value={createForm.date} onChange={(event) => setCreateForm({ ...createForm, date: event.target.value })} /></div>
              <div><label className="label">Début</label><input className="input" type="time" required value={createForm.heure_debut} onChange={(event) => setCreateForm({ ...createForm, heure_debut: event.target.value })} /></div>
              <div><label className="label">Fin</label><input className="input" type="time" required value={createForm.heure_fin} onChange={(event) => setCreateForm({ ...createForm, heure_fin: event.target.value })} /></div>
            </div>
          )}
          <button className="btn btn-primary" type="submit" disabled={!selectedSeance || busyId === 'create'}>
            {busyId === 'create' ? 'Envoi…' : 'Envoyer la proposition'}
          </button>
        </form>
      )}

      {data && propositions.length === 0 && (
        <EmptyState title="Aucune proposition" message="Les propositions reçues ou envoyées apparaîtront ici." />
      )}
      {data && propositions.length > 0 && (
        <div className="stack" style={{ gap: 12 }}>
          {propositions.map((proposition) => {
            const seance = seances[proposition.seance_id];
            const enAttente = proposition.statut === 'PROPOSE';
            const contrePropose = proposition.statut === 'CONTRE_PROPOSE';
            const refusee = proposition.statut === 'REFUSE';
            return (
              <article className="card row-between" key={proposition.id}>
                <div>
                  <div className="row">
                    <strong>{seance ? `${seance.type_seance} • module ${seance.module_id}` : `Séance ${proposition.seance_id}`}</strong>
                    <span className={`badge ${refusee ? 'badge-neutral' : enAttente || contrePropose ? 'badge-warning' : 'badge-success'}`}>{proposition.statut}</span>
                  </div>
                  <p className="page-sub">
                    {seance ? `Séance initiale : ${formatDateHeure(seance.debut)} (${formatPlage(seance.debut, seance.fin)}) • ` : ''}
                    Créneau proposé : <strong>{formatDateHeure(proposition.debut)} ({formatPlage(proposition.debut, proposition.fin)})</strong>
                  </p>
                </div>
                <div className="row">
                  {!isResponsable && enAttente && (
                    <>
                      <button type="button" className="btn btn-success" disabled={busyId === proposition.id} onClick={() => agir(proposition, 'accepter')}>Accepter</button>
                      <button type="button" className="btn btn-outline" disabled={busyId === proposition.id} onClick={() => ouvrirContreProposition(proposition)}>Contre-proposer</button>
                    </>
                  )}
                  {isResponsable && contrePropose && (
                    <>
                      <button type="button" className="btn btn-success" disabled={busyId === proposition.id} onClick={() => agir(proposition, 'valider')}>Valider le créneau</button>
                      <button type="button" className="btn btn-danger-soft" disabled={busyId === proposition.id} onClick={() => agir(proposition, 'refuser-contre-proposition')}>Refuser</button>
                    </>
                  )}
                </div>
              </article>
            );
          })}
        </div>
      )}

      <Modal open={Boolean(counter)} onClose={() => setCounter(null)} title="Contre-proposer un créneau">
        {counter && (
          <form className="form" onSubmit={(event) => { event.preventDefault(); agir(counter, 'contre-proposer'); }}>
            <div className="grid-3">
              <div><label className="label">Date</label><input className="input" type="date" required value={counterForm.date} onChange={(event) => setCounterForm({ ...counterForm, date: event.target.value })} /></div>
              <div><label className="label">Début</label><input className="input" type="time" required value={counterForm.heure_debut} onChange={(event) => setCounterForm({ ...counterForm, heure_debut: event.target.value })} /></div>
              <div><label className="label">Fin</label><input className="input" type="time" required value={counterForm.heure_fin} onChange={(event) => setCounterForm({ ...counterForm, heure_fin: event.target.value })} /></div>
            </div>
            <div className="form-actions">
              <button type="button" className="btn btn-outline" onClick={() => setCounter(null)}>Annuler</button>
              <button type="submit" className="btn btn-primary" disabled={busyId === counter.id}>Envoyer</button>
            </div>
          </form>
        )}
      </Modal>
    </>
  );
}
