import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import NouvelEdtModal from './NouvelEdtModal';
import { ErrorState, Loader, StatCard } from '../../components/ui/States';
import { formatDate, libelleSemaine, lundiDepuis } from '../../utils/dates';

export default function ResponsableDashboard() {
  const { user } = useAuth();
  const toast = useToast();
  const [open, setOpen] = useState(false);

  const { data, loading, error, reload } = useApi(async () => {
    const [edts, filieres, demandes] = await Promise.all([
      api.get('/emplois-du-temps'),
      api.get('/filieres'),
      api.get('/demandes', { params: { statut: 'EN_ATTENTE' } }),
    ]);
    const mesFilieres = asList(filieres.data).filter((f) => Number(f.responsable_id) === Number(user.id));
    return { edts: asList(edts.data), filieres: mesFilieres, demandes: asList(demandes.data) };
  }, [user.id]);

  const nomFiliere = (id) => data?.filieres.find((f) => Number(f.id) === Number(id))?.nom || `Filière n° ${id}`;

  async function publier(edt) {
    try {
      await api.post(`/emplois-du-temps/${edt.id}/publier`);
      toast('Publié avec succès', `${nomFiliere(edt.filiere_id)} — ${edt.semestre}`, 'success');
      reload();
    } catch (e) {
      toast('Publication impossible', apiErrorMessage(e), 'error');
    }
  }

  return (
    <>
      <div className="row-between">
        <div>
          <h1 style={{ fontSize: 21 }}>Tableau de bord — Responsable de filière</h1>
          <p className="page-sub">{data ? data.filieres.map((f) => f.nom).join(' • ') || 'Aucune filière attribuée' : 'Chargement…'}</p>
        </div>
        <div className="row">
          <Link to="/responsable/emploi-du-temps" className="btn btn-primary">Construire l’emploi du temps</Link>
          <button
            type="button"
            className="btn btn-outline"
            onClick={() => setOpen(true)}
            disabled={!data?.filieres.length}
          >
            + Nouvel emploi du temps
          </button>
        </div>
      </div>

      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && (
        <>
          <div className="grid-4">
            <StatCard label="Emplois du temps" value={data.edts.length} />
            <StatCard label="Brouillons" value={data.edts.filter((e) => e.statut !== 'PUBLIE').length} color="var(--warning)" />
            <StatCard label="Publiés" value={data.edts.filter((e) => e.statut === 'PUBLIE').length} color="var(--success)" />
            <StatCard label="Demandes en attente" value={data.demandes.length} color="var(--accent)" />
          </div>

          <div className="card card-flush">
            {data.edts.length === 0 && <div className="list-row"><span className="page-sub">Aucun emploi du temps. Créez-en un pour commencer.</span></div>}
            {data.edts.map((e) => (
              <div key={e.id} className="list-row">
                <div>
                  <div className="row">
                    <strong>{nomFiliere(e.filiere_id)}</strong>
                    <span className={`badge ${e.statut === 'PUBLIE' ? 'badge-success' : 'badge-warning'}`}>{e.statut} • v{e.version}</span>
                  </div>
                  <p className="page-sub" style={{ fontSize: 12 }}>
                    {e.semaine_debut ? `${libelleSemaine(lundiDepuis(e.semaine_debut))} • ` : ''}Semestre {e.semestre}
                    {e.date_publication ? ` • Publié le ${formatDate(e.date_publication)}` : ''}
                  </p>
                </div>
                <div className="row">
                  <Link to={`/responsable/emploi-du-temps?edt=${e.id}`} className="btn btn-outline">Ouvrir</Link>
                  <Link to={`/responsable/reconduire?edt=${e.id}`} className="btn btn-soft">Reconduire</Link>
                  <button type="button" className="btn btn-success" disabled={e.statut === 'PUBLIE'} onClick={() => publier(e)}>Publier</button>
                </div>
              </div>
            ))}
          </div>
        </>
      )}

      <NouvelEdtModal
        open={open}
        filieres={data?.filieres || []}
        onClose={() => setOpen(false)}
        onCreated={() => {
          setOpen(false);
          reload();
        }}
      />
    </>
  );
}