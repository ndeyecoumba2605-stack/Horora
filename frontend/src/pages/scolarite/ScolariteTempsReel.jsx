import React, { useEffect } from 'react';
import api, { asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { formatHeure, formatPlage } from '../../utils/dates';
import { cibleLabel, moduleLabel, typeSeance } from '../../utils/seances';

export default function ScolariteTempsReel() {
  const { data, loading, error, reload } = useApi(() => api.get('/salles/occupation-temps-reel').then((r) => asList(r.data)));

  // Rafraîchissement automatique toutes les 60 secondes.
  useEffect(() => {
    const t = setInterval(reload, 60000);
    return () => clearInterval(t);
  }, [reload]);

  const occupees = (data || []).filter((x) => x.etat === 'OCCUPEE').length;

  return (
    <>
      <PageHeader title="Occupation en temps réel — Polytech Diamniadio" subtitle={data?.[0]?.horodatage ? `Situation à ${formatHeure(data[0].horodatage)} • ${occupees} salle(s) occupée(s) sur ${data.length}` : 'Vue instantanée des salles physiques.'}>
        <button type="button" className="btn btn-outline" onClick={reload}>Actualiser</button>
      </PageHeader>
      {loading && !data && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !data.length && <EmptyState title="Aucune salle active" />}
      {data && data.length > 0 && (
        <div className="grid-3">
          {data.map(({ salle, etat, seance }) => (
            <div key={salle.id} className="card">
              <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                <strong>{salle.numero}</strong>
                <span className={`badge ${etat === 'OCCUPEE' ? 'badge-accent' : 'badge-success'}`}>{etat === 'OCCUPEE' ? 'Occupée' : 'Libre'}</span>
              </div>
              {seance && (
                <p style={{ fontSize: 12, marginTop: 8, padding: 8, borderRadius: 8, background: 'var(--bg-light)' }}>
                  <strong>{moduleLabel(seance)} ({typeSeance(seance)})</strong> • {cibleLabel(seance)}
                  <br />
                  {formatPlage(seance.start, seance.end)}{seance.enseignant ? ` • ${seance.enseignant.nom}` : ''}
                </p>
              )}
            </div>
          ))}
        </div>
      )}
    </>
  );
}