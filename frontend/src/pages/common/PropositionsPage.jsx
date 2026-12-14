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

const LIBELLES_STATUT = {
  PROPOSE: 'En attente de réponse',
  CONTRE_PROPOSE: 'Contre-proposée',
  ACCEPTE: 'Acceptée',
  REFUSE: 'Refusée',
};

export default function PropositionsPage() {
  const { user } = useAuth();
  const toast = useToast();
  const isResponsable = user?.role === 'RESPONSABLE';
  const [busyId, setBusyId] = useState(null);
  const [counter, setCounter] = useState(null);
  const [counterForm, setCounterForm] = useState({ date: '', heure_debut: '', heure_fin: '' });

  const { data, loading, error, reload } = useApi(async () => {
    const propositions = asList((await api.get('/propositions')).data);
    let seances = [];
    if (isResponsable) {
      const emplois = asList((await api.get('/emplois-du-temps')).data);
      const details = await Promise.all(emplois.map((emploi) => api.get(`/emplois-du-temps/${emploi.id}`).then((r) => r.data).catch(() => null)));
      seances = details.filter(Boolean).flatMap((emploi) => emploi.seances || []);
    } else {
      // Séance à confirmer : son EDT n'est pas publié, le détail est déjà dans « seance ».
      const ids = [...new Set(propositions.filter((p) => !p.a_confirmer).map((p) => p.seance_id))];
      seances = (await Promise.all(ids.map((id) => api.get(`/seances/${id}`).then((r) => r.data).catch(() => null)))).filter(Boolean);
    }
    return {
      propositions,
      seances: Object.fromEntries(seances.map((seance) => [seance.id, seance])),
    };
  }, [isResponsable]);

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
      } else if (action === 'refuser') {
        // Séance à confirmer : un refus sans corps annule la séance.
        await api.post(`/propositions/${proposition.id}/refuser`);
        toast('Séance refusée', 'La séance est annulée et le responsable de filière a été notifié.', 'success');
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
          ? 'Suivez les séances envoyées aux enseignants pour confirmation et traitez leurs contre-propositions.'
          : 'Confirmez, refusez ou contre-proposez les séances que le responsable vous a envoyées.'}
      />
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}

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
            const detail = proposition.a_confirmer ? proposition.seance : null;
            return (
              <article className="card row-between" key={proposition.id}>
                <div>
                  <div className="row">
                    <strong>
                      {detail
                        ? `${detail.type_seance} • ${detail.module || 'Module'}`
                        : seance ? `${seance.type_seance} • module ${seance.module_id}` : `Séance ${proposition.seance_id}`}
                    </strong>
                    <span className={`badge ${refusee ? 'badge-neutral' : enAttente || contrePropose ? 'badge-warning' : 'badge-success'}`}>{LIBELLES_STATUT[proposition.statut] || proposition.statut}</span>
                    {proposition.a_confirmer && <span className="badge badge-warning">Séance à confirmer</span>}
                  </div>
                  {detail ? (
                    <p className="page-sub">
                      {formatDateHeure(proposition.debut)} ({formatPlage(proposition.debut, proposition.fin)})
                      {detail.promotion ? ` • ${detail.promotion}` : ''}
                      {' • '}{detail.en_ligne ? 'En ligne' : `Salle ${detail.salle || '—'}`}
                    </p>
                  ) : (
                    <p className="page-sub">
                      {seance ? `Séance initiale : ${formatDateHeure(seance.debut)} (${formatPlage(seance.debut, seance.fin)}) • ` : ''}
                      Créneau proposé : <strong>{formatDateHeure(proposition.debut)} ({formatPlage(proposition.debut, proposition.fin)})</strong>
                    </p>
                  )}
                  {proposition.a_confirmer && enAttente && proposition.delai_reponse && (
                    <p style={{ fontSize: 12, color: '#926000', marginTop: 4 }}>
                      {isResponsable ? 'Réponse attendue' : 'À confirmer'} avant le {formatDateHeure(proposition.delai_reponse)}. Sans réponse, la séance sera annulée.
                    </p>
                  )}
                </div>
                <div className="row">
                  {!isResponsable && enAttente && (
                    <>
                      <button type="button" className="btn btn-success" disabled={busyId === proposition.id} onClick={() => agir(proposition, 'accepter')}>Accepter</button>
                      {proposition.a_confirmer && (
                        <button type="button" className="btn btn-danger-soft" disabled={busyId === proposition.id} onClick={() => agir(proposition, 'refuser')}>Refuser</button>
                      )}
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