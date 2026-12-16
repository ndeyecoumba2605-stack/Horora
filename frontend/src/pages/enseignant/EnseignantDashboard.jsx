import React from 'react';
import { Link } from 'react-router-dom';
import api, { asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { ErrorState, Loader, StatCard } from '../../components/ui/States';
import { formatPlage, jourLabel, startOfWeek, weekRange } from '../../utils/dates';
import { cibleLabel, lieuLabel, moduleLabel, typeSeance } from '../../utils/seances';
import LienVisio from '../../components/ui/LienVisio';

export default function EnseignantDashboard() {
  const { user } = useAuth();
  const { data, loading, error, reload } = useApi(async () => {
    const [cal, dispos, demandes] = await Promise.all([
      api.get(`/calendrier/enseignants/${user.id}`, { params: weekRange(startOfWeek()) }),
      api.get(`/enseignants/${user.id}/disponibilites`),
      api.get('/demandes'),
    ]);
    return { seances: cal.data, dispos: asList(dispos.data), demandes: asList(demandes.data) };
  }, [user.id]);

  const seances = data?.seances || [];
  const actives = seances.filter((s) => s.statut !== 'ANNULEE');
  const nbDispos = (data?.dispos || []).filter((d) => d.nature === 'DISPONIBLE').length;

  return (
    <>
      <div className="card row-between">
        <div>
          <span className="badge badge-primary">Espace Enseignant</span>
          <h1 style={{ fontSize: 21, marginTop: 6 }}>{[user.prenom, user.nom].filter(Boolean).join(' ')}</h1>
          <p className="page-sub">
            Disponibilités déclarées :{' '}
            <strong style={{ color: nbDispos ? 'var(--success)' : 'var(--accent)' }}>
              {nbDispos ? `${nbDispos} créneau(x) (Présentiel / En ligne)` : 'À renseigner'}
            </strong>
          </p>
        </div>
        <div className="row">
          <Link to="/enseignant/disponibilites" className="btn btn-primary">Gérer mes disponibilités</Link>
          <Link to="/enseignant/modules" className="btn btn-outline">Mes volumes CM / TD / TP</Link>
        </div>
      </div>

      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && (
        <>
          <div className="grid-3">
            <StatCard label="Séances cette semaine" value={actives.length} />
            <StatCard label="Cours en ligne cette semaine" value={actives.filter((s) => s.enLigne).length} color="var(--success)" />
            <StatCard label="Demandes en attente" value={data.demandes.filter((d) => d.statut === 'EN_ATTENTE').length} color="var(--accent)" />
          </div>
          <div className="card">
            <h2 style={{ marginBottom: 12 }}>Mes séances de la semaine</h2>
            <div className="stack">
              {actives.length === 0 && <p className="page-sub">Aucune séance cette semaine.</p>}
              {actives.map((s) => (
                <div key={s.id} className="item-box">
                  <div>
                    <div className="row" style={{ gap: 6 }}>
                      <span className="badge badge-primary">{typeSeance(s)}</span>
                      <span className="badge badge-neutral">{cibleLabel(s)}</span>
                      <span className={`badge ${s.enLigne ? 'badge-success' : 'badge-neutral'}`}>{s.enLigne ? 'En ligne' : 'Présentiel'}</span>
                    </div>
                    <p style={{ fontWeight: 700, fontSize: 14, marginTop: 4 }}>{jourLabel(s.start)} • {formatPlage(s.start, s.end)} — {moduleLabel(s)}</p>
                    <p style={{ fontSize: 12, color: '#475569' }}><strong>{lieuLabel(s)}</strong></p>
                  </div>
                  {s.enLigne && <LienVisio lien={s.lienVisio} copier />}
                </div>
              ))}
            </div>
          </div>
        </>
      )}
    </>
  );
}