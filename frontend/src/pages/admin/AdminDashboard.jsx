import React from 'react';
import { Link } from 'react-router-dom';
import api, { asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { ErrorState, Loader, StatCard } from '../../components/ui/States';
import { addDays, startOfWeek } from '../../utils/dates';

export default function AdminDashboard() {
  const { data, loading, error, reload } = useApi(async () => {
    const debut = startOfWeek();
    const [users, salles, filieres, stats] = await Promise.all([
      api.get('/users'),
      api.get('/salles'),
      api.get('/filieres'),
      api.get('/statistiques/occupation', { params: { debut: debut.toISOString(), fin: addDays(debut, 7).toISOString() } }).catch(() => ({ data: [] })),
    ]);
    const tauxList = asList(stats.data);
    const moyenne = tauxList.length ? tauxList.reduce((a, s) => a + Number(s.taux || 0), 0) / tauxList.length : 0;
    return {
      users: users.data?.total ?? asList(users.data).length,
      salles: asList(salles.data).filter((s) => s.actif).length,
      filieres: asList(filieres.data).length,
      taux: Math.round(moyenne),
    };
  });

  return (
    <>
      <div className="row-between">
        <div>
          <h1 style={{ fontSize: 21 }}>Administration — UAM Polytech Diamniadio</h1>
          <p className="page-sub">Gestion des utilisateurs, rôles, salles réservables, référentiel et volumes CM / TD / TP.</p>
        </div>
        <div className="row">
          <Link to="/admin/utilisateurs" className="btn btn-primary">Gérer les utilisateurs</Link>
          <Link to="/admin/salles" className="btn btn-outline">Gérer les salles</Link>
        </div>
      </div>
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && (
        <div className="grid-4">
          <StatCard label="Utilisateurs" value={data.users} />
          <StatCard label="Salles actives" value={data.salles} color="var(--primary)" />
          <StatCard label="Filières" value={data.filieres} />
          <StatCard label="Taux d’occupation (semaine)" value={`${data.taux} %`} color="var(--accent)" />
        </div>
      )}
    </>
  );
}