import React, { useState } from 'react';
import api, { asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { addDays, toISODate } from '../../utils/dates';

export default function AdminStatistiques() {
  const [debut, setDebut] = useState(toISODate(addDays(new Date(), -30)));
  const [fin, setFin] = useState(toISODate(new Date()));

  const { data, loading, error, reload } = useApi(
    () =>
      api
        .get('/statistiques/occupation', { params: { debut: `${debut}T00:00:00`, fin: `${toISODate(addDays(fin, 1))}T00:00:00` } })
        .then((r) => asList(r.data)),
    [debut, fin],
  );

  return (
    <>
      <PageHeader title="Taux d’occupation des salles" subtitle="Heures occupées par rapport aux heures disponibles sur la période.">
        <input className="input select-auto" type="date" value={debut} onChange={(e) => setDebut(e.target.value)} />
        <input className="input select-auto" type="date" value={fin} min={debut} onChange={(e) => setFin(e.target.value)} />
      </PageHeader>
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !data.length && <EmptyState title="Aucune donnée" />}
      {data && data.length > 0 && (
        <div className="table-wrap">
          <table className="edt-table" style={{ minWidth: 600 }}>
            <thead><tr><th>Salle</th><th>Heures occupées</th><th>Heures disponibles</th><th style={{ width: '35%' }}>Taux</th></tr></thead>
            <tbody>
              {data.map((s) => {
                const taux = Math.min(100, Number(s.taux || 0));
                return (
                  <tr key={s.salle_id}>
                    <td><strong>{s.numero}</strong></td>
                    <td>{s.heures_occupees} h</td>
                    <td>{s.heures_disponibles} h</td>
                    <td>
                      <div className="row" style={{ flexWrap: 'nowrap' }}>
                        <div className="progress-track"><div className={`progress-fill ${taux >= 90 ? 'full' : ''}`} style={{ width: `${taux}%` }} /></div>
                        <strong style={{ minWidth: 48, textAlign: 'right' }}>{taux} %</strong>
                      </div>
                    </td>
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