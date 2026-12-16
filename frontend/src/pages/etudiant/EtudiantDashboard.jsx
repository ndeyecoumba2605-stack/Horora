import React from 'react';
import { Link } from 'react-router-dom';
import api from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { EmptyState, ErrorState, Loader } from '../../components/ui/States';
import { formatPlage, jourLabel, startOfWeek, weekRange } from '../../utils/dates';
import { cibleLabel, isPromoComplete, lieuLabel, moduleLabel, statutBadge, typeSeance } from '../../utils/seances';
import LienVisio from '../../components/ui/LienVisio';

export default function EtudiantDashboard() {
  const { user } = useAuth();
  const { data, loading, error, reload } = useApi(
    () => api.get(`/calendrier/etudiants/${user.id}`, { params: weekRange(startOfWeek()) }).then((r) => r.data),
    [user.id],
  );

  return (
    <>
      <div className="card row-between">
        <div>
          <span className="badge badge-primary">Espace Étudiant{user.matricule ? ` • ${user.matricule}` : ''}</span>
          <h1 style={{ fontSize: 21, marginTop: 6 }}>Bienvenue, {user.prenom || user.nom}</h1>
          <p className="page-sub">Vos CM (promo complète) et les TD/TP de votre groupe pour cette semaine.</p>
        </div>
        <Link to="/etudiant/emploi-du-temps" className="btn btn-primary">Ouvrir mon emploi du temps</Link>
      </div>

      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !data.length && (
        <EmptyState title="Aucune séance programmée" message="Aucun cours publié pour cette semaine." />
      )}
      {data && data.length > 0 && (
        <div className="card">
          <h2 style={{ marginBottom: 12 }}>Mes cours de la semaine</h2>
          <div className="stack">
            {data.map((s) => {
              const st = statutBadge(s.statut);
              return (
                <div key={s.id} className="item-box">
                  <div>
                    <div className="row" style={{ gap: 6 }}>
                      <span className="badge badge-primary">{typeSeance(s) || 'Séance'}</span>
                      <span className={`badge ${isPromoComplete(s) ? 'badge-warning' : 'badge-neutral'}`}>{cibleLabel(s)}</span>
                      <span className={`badge ${s.enLigne ? 'badge-success' : 'badge-neutral'}`}>{s.enLigne ? 'En ligne' : 'Présentiel'}</span>
                    </div>
                    <p style={{ fontWeight: 700, fontSize: 14, marginTop: 4 }}>
                      {jourLabel(s.start)} • {formatPlage(s.start, s.end)} — {moduleLabel(s)}
                    </p>
                    <p style={{ fontSize: 12, color: '#475569' }}>
                      {s.enseignant?.nom || 'Enseignant'} • <strong>{lieuLabel(s)}</strong>
                    </p>
                  </div>
                  <div className="stack" style={{ alignItems: 'flex-end', gap: 6 }}>
                    <span className={`badge ${st.className}`}>{st.label}</span>
                    {s.enLigne && s.statut !== 'ANNULEE' && <LienVisio lien={s.lienVisio} />}
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}
    </>
  );
}