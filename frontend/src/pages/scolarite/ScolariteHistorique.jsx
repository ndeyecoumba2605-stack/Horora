import React, { useEffect, useState } from 'react';
import api from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { addDays, formatDate, formatPlage, toISODate } from '../../utils/dates';
import { moduleLabel, statutBadge, typeSeance } from '../../utils/seances';

export default function ScolariteHistorique() {
  const [salleId, setSalleId] = useState('');
  const [debut, setDebut] = useState(toISODate(addDays(new Date(), -30)));
  const [fin, setFin] = useState(toISODate(new Date()));

  const salles = useApi(() => api.get('/calendrier/salles', { params: { date: toISODate(new Date()) } }).then((r) => r.data.ressources || []));

  useEffect(() => {
    if (!salleId && salles.data?.length) setSalleId(String(salles.data[0].id));
  }, [salles.data, salleId]);

  const historique = useApi(
    () =>
      salleId
        ? api
            .get(`/salles/${salleId}/historique`, { params: { debut: `${debut}T00:00:00`, fin: `${toISODate(addDays(fin, 1))}T00:00:00` } })
            .then((r) => r.data)
        : Promise.resolve([]),
    [salleId, debut, fin],
  );

  return (
    <>
      <PageHeader title="Historique d’occupation" subtitle="Séances assurées ou annulées dans une salle sur une période.">
        <select className="select select-auto" value={salleId} onChange={(e) => setSalleId(e.target.value)}>
          {(salles.data || []).map((s) => <option key={s.id} value={s.id}>{s.numero}</option>)}
        </select>
        <input className="input select-auto" type="date" value={debut} onChange={(e) => setDebut(e.target.value)} />
        <input className="input select-auto" type="date" value={fin} min={debut} onChange={(e) => setFin(e.target.value)} />
      </PageHeader>
      {(salles.loading || historique.loading) && <Loader />}
      {salles.error && <ErrorState error={salles.error} onRetry={salles.reload} />}
      {historique.error && <ErrorState error={historique.error} onRetry={historique.reload} />}
      {historique.data && !historique.loading && !historique.data.length && <EmptyState title="Aucune occupation" message="Aucune séance dans cette salle sur la période choisie." />}
      {historique.data && historique.data.length > 0 && (
        <div className="table-wrap">
          <table className="edt-table">
            <thead>
              <tr><th>Date</th><th>Créneau</th><th>Salle / Modalité</th><th>Module</th><th>Enseignant</th><th>Statut</th></tr>
            </thead>
            <tbody>
              {historique.data.map((h) => {
                const st = statutBadge(h.statut);
                return (
                  <tr key={h.id}>
                    <td>{formatDate(h.start)}</td>
                    <td>{formatPlage(h.start, h.end)}</td>
                    <td><strong>{h.enLigne ? 'En ligne (aucune salle)' : h.salle?.numero}</strong></td>
                    <td>{moduleLabel(h)} ({typeSeance(h)})</td>
                    <td>{h.enseignant?.nom || '—'}</td>
                    <td><span className={`badge ${st.className}`}>{h.statut === 'CONFIRMEE' ? 'Assurée' : st.label}</span></td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
    </>
  );
}