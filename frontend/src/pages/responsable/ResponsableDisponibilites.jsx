import React from 'react';
import api, { asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { JOURS, formatDate } from '../../utils/dates';

const MODALITE = { PRESENTIEL: 'Présentiel', EN_LIGNE: 'En ligne (sans salle)', LES_DEUX: 'Présentiel ou en ligne' };

export default function ResponsableDisponibilites() {
  const { data, loading, error, reload } = useApi(async () => {
    const enseignants = asList((await api.get('/enseignants')).data);
    return Promise.all(
      enseignants.map(async (ens) => {
        const dispos = asList((await api.get(`/enseignants/${ens.id}/disponibilites`)).data);
        return { ...ens, dispos };
      }),
    );
  });

  return (
    <>
      <PageHeader title="Disponibilités des enseignants (Présentiel / En ligne)" subtitle="Les créneaux déclarés « En ligne » permettent de planifier sans mobiliser de salle physique." />
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !data.length && <EmptyState title="Aucun enseignant" />}
      {data && data.length > 0 && (
        <div className="grid-2">
          {data.map((ens) => (
            <div key={ens.id} className="card" style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                <strong>{[ens.prenom, ens.nom].filter(Boolean).join(' ')}</strong>
                <span className={`badge ${ens.dispos.length ? 'badge-success' : 'badge-warning'}`}>{ens.dispos.length ? 'Renseigné' : 'En attente'}</span>
              </div>
              <div className="stack" style={{ gap: 6, fontSize: 12 }}>
                {ens.dispos.length === 0 && <p className="page-sub">Aucune disponibilité saisie.</p>}
                {ens.dispos.map((d) => {
                  const indispo = d.nature === 'INDISPONIBLE';
                  const bg = indispo ? 'var(--accent-light)' : d.modalite === 'EN_LIGNE' ? 'var(--primary-light)' : 'var(--success-light)';
                  return (
                    <div key={d.id} style={{ padding: '8px 10px', borderRadius: 8, background: bg, display: 'flex', justifyContent: 'space-between', gap: 8 }}>
                      <span>
                        {indispo
                          ? `${formatDate(d.date_debut)} → ${formatDate(d.date_fin)}`
                          : `${JOURS[d.jour_semaine - 1] || 'Jour ' + d.jour_semaine} • ${String(d.heure_debut).slice(0, 5)} - ${String(d.heure_fin).slice(0, 5)}`}
                      </span>
                      <strong>{indispo ? `Indisponible${d.motif ? ` (${d.motif})` : ''}` : MODALITE[d.modalite] || d.modalite}</strong>
                    </div>
                  );
                })}
              </div>
            </div>
          ))}
        </div>
      )}
    </>
  );
}