import React from 'react';
import api from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';

export const TYPE_SALLE = { SALLE: 'Salle TD / Cours', AMPHI: 'Amphithéâtre', LABO: 'Laboratoire', REUNION: 'Salle de réunion', EXAMEN: 'Salle d’examen' };

export default function EtudiantSalles() {
  const { data, loading, error, reload } = useApi(() => api.get('/salles', { params: { actif: 1 } }).then((r) => r.data));

  return (
    <>
      <PageHeader title="Salles du campus" subtitle="Localisation et capacité des salles. Les cours « En ligne » n’utilisent aucune salle." />
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !data.length && <EmptyState title="Aucune salle" />}
      {data && data.length > 0 && (
        <div className="grid-3">
          {data.map((s) => (
            <div key={s.id} className="card">
              <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                <strong>{s.numero}</strong>
                <span className="badge badge-primary">{TYPE_SALLE[s.type] || s.type}</span>
              </div>
              <p style={{ fontSize: 12, color: 'var(--muted)', marginTop: 4 }}>
                {s.batiment || 'Bâtiment —'} • Étage {s.etage ?? '—'} • <strong>{s.capacite} places</strong>
              </p>
              {s.indication_acces && <p style={{ fontSize: 11.5, color: 'var(--primary)', marginTop: 6 }}>{s.indication_acces}</p>}
              {s.accessible_pmr && <span className="badge badge-success" style={{ marginTop: 6 }}>Accessible PMR</span>}
            </div>
          ))}
        </div>
      )}
    </>
  );
}