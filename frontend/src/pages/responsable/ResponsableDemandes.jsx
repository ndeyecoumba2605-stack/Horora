import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { formatDate, formatDateHeure, formatPlage } from '../../utils/dates';
import { demandeStatutBadge, demandeTypeLabel } from '../../utils/seances';

const ONGLETS = [
  { key: 'EN_ATTENTE', label: 'En attente' },
  { key: 'ACCEPTEE', label: 'Acceptées' },
  { key: 'REFUSEE', label: 'Refusées' },
];

export default function ResponsableDemandes() {
  const toast = useToast();
  const [onglet, setOnglet] = useState('EN_ATTENTE');
  const [busyId, setBusyId] = useState(null);

  const { data, loading, error, reload } = useApi(async () => {
    const [dem, ens] = await Promise.all([api.get('/demandes'), api.get('/enseignants').catch(() => ({ data: [] }))]);
    const demandes = asList(dem.data);
    const ids = [...new Set(demandes.map((d) => d.seance_id))];
    const seances = await Promise.all(ids.map((id) => api.get(`/seances/${id}`).then((r) => r.data).catch(() => null)));
    return {
      demandes,
      enseignants: Object.fromEntries(asList(ens.data).map((e) => [e.id, e])),
      seances: Object.fromEntries(seances.filter(Boolean).map((s) => [s.id, s])),
    };
  });

  async function traiter(d, action) {
    setBusyId(d.id);
    try {
      await api.post(`/demandes/${d.id}/${action}`);
      toast(action === 'accepter' ? 'Demande validée' : 'Demande refusée', action === 'accepter' ? 'Le planning a été mis à jour.' : 'L’enseignant a été notifié.', action === 'accepter' ? 'success' : 'warning');
      reload();
    } catch (e) {
      toast('Erreur', apiErrorMessage(e), 'error');
    } finally {
      setBusyId(null);
    }
  }

  const liste = (data?.demandes || []).filter((d) => d.statut === onglet);

  return (
    <>
      <PageHeader title="Demandes à traiter" subtitle="Validation des changements de créneau et des annulations envoyés par les enseignants.">
        {ONGLETS.map((o) => (
          <button key={o.key} type="button" className={`btn ${onglet === o.key ? 'btn-primary' : 'btn-outline'}`} onClick={() => setOnglet(o.key)}>
            {o.label} ({(data?.demandes || []).filter((d) => d.statut === o.key).length})
          </button>
        ))}
      </PageHeader>
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !liste.length && <EmptyState title="Aucune demande" message="Rien à traiter dans cette catégorie." />}
      <div className="stack" style={{ gap: 12 }}>
        {liste.map((d) => {
          const ens = data.enseignants[d.enseignant_id];
          const s = data.seances[d.seance_id];
          return (
            <div key={d.id} className="card row-between">
              <div>
                <div className="row">
                  <strong>{ens ? [ens.prenom, ens.nom].filter(Boolean).join(' ') : `Enseignant n° ${d.enseignant_id}`}</strong>
                  <span className="badge badge-neutral">{demandeTypeLabel(d.type)}</span>
                  <span className={`badge ${demandeStatutBadge(d.statut)}`}>{d.statut}</span>
                </div>
                <p style={{ fontSize: 12, color: '#475569', marginTop: 4 }}>
                  {s ? `${s.type_seance} du ${formatDate(s.debut)} ${formatPlage(s.debut, s.fin)}${s.en_ligne ? ' (en ligne)' : ''}` : `Séance n° ${d.seance_id}`}
                  {d.nouveau_debut && <> → <strong>{formatDateHeure(d.nouveau_debut)}</strong></>}
                </p>
                <p style={{ fontSize: 12, color: 'var(--muted)' }}>Motif : {d.motif}{d.justificatif ? ` • Justificatif : ${d.justificatif}` : ''}</p>
              </div>
              {d.statut === 'EN_ATTENTE' && (
                <div className="row">
                  <button type="button" className="btn btn-success" disabled={busyId === d.id} onClick={() => traiter(d, 'accepter')}>Valider</button>
                  <button type="button" className="btn btn-accent" disabled={busyId === d.id} onClick={() => traiter(d, 'refuser')}>Refuser</button>
                </div>
              )}
            </div>
          );
        })}
      </div>
    </>
  );
}