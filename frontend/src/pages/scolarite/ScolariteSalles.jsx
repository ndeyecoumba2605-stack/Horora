import React, { useState } from 'react';
import api from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { CRENEAUX, atTime, toISODate } from '../../utils/dates';
import { cibleLabel, moduleLabel, typeSeance } from '../../utils/seances';

// Vue par salle sur une journée (GET /calendrier/salles) filtrée sur un créneau.
export default function ScolariteSalles() {
  const [date, setDate] = useState(toISODate(new Date()));
  const [creneau, setCreneau] = useState(CRENEAUX[1].label);
  const cr = CRENEAUX.find((c) => c.label === creneau);

  const { data, loading, error, reload } = useApi(() => api.get('/calendrier/salles', { params: { date } }).then((r) => r.data), [date]);

  const debut = atTime(date, cr.debut);
  const fin = atTime(date, cr.fin);
  const occupation = (salleId) =>
    (data?.evenements || []).find(
      (ev) => Number(ev.resourceId) === Number(salleId) && ev.statut !== 'ANNULEE' && new Date(ev.start) < fin && new Date(ev.end) > debut,
    );

  return (
    <>
      <PageHeader title="Salles & occupation par créneau" subtitle="Les cours « En ligne » n’occupent aucune salle physique.">
        <input className="input select-auto" type="date" value={date} onChange={(e) => setDate(e.target.value)} />
        <select className="select select-auto" value={creneau} onChange={(e) => setCreneau(e.target.value)}>
          {CRENEAUX.map((c) => <option key={c.label} value={c.label}>{c.label}</option>)}
        </select>
      </PageHeader>
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !data.ressources?.length && <EmptyState title="Aucune salle active" />}
      {data && data.ressources?.length > 0 && (
        <div className="grid-3">
          {data.ressources.map((s) => {
            const occ = occupation(s.id);
            return (
              <div key={s.id} className="card">
                <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                  <strong>{s.numero}</strong>
                  <span className={`badge ${occ ? 'badge-accent' : 'badge-success'}`}>{occ ? 'Occupée' : 'Libre'}</span>
                </div>
                {occ && (
                  <p style={{ fontSize: 12, marginTop: 8, padding: 8, borderRadius: 8, background: 'var(--bg-light)' }}>
                    <strong>{moduleLabel(occ)} ({typeSeance(occ)})</strong> • {cibleLabel(occ)}
                  </p>
                )}
              </div>
            );
          })}
        </div>
      )}
    </>
  );
}