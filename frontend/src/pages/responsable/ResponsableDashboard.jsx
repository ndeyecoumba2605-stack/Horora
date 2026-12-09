import React, { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { ErrorState, Loader, StatCard } from '../../components/ui/States';
import { formatDate } from '../../utils/dates';

export default function ResponsableDashboard() {
  const { user } = useAuth();
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState({ semestre: '', filiere_id: '' });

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

  async function creer(e) {
    e.preventDefault();
    try {
      await api.post('/emplois-du-temps', { semestre: form.semestre, filiere_id: Number(form.filiere_id) });
      toast('Emploi du temps créé', 'Brouillon prêt à être construit.', 'success');
      setOpen(false);
      reload();
    } catch (err) {
      toast('Erreur', apiErrorMessage(err), 'error');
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
            onClick={() => {
              setForm({ semestre: '', filiere_id: data?.filieres[0]?.id || '' });
              setOpen(true);
            }}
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
                    Semestre {e.semestre}{e.date_publication ? ` • Publié le ${formatDate(e.date_publication)}` : ''}
                  </p>
                </div>
                <div className="row">
                  <Link to={`/responsable/emploi-du-temps?edt=${e.id}`} className="btn btn-outline">Ouvrir</Link>
                  <button type="button" className="btn btn-success" disabled={e.statut === 'PUBLIE'} onClick={() => publier(e)}>Publier</button>
                </div>
              </div>
            ))}
          </div>
        </>
      )}

      <Modal open={open} onClose={() => setOpen(false)} title="Nouvel emploi du temps" subtitle="Il est créé en brouillon (version 1).">
        <form className="form" onSubmit={creer}>
          <div>
            <label className="label">Filière</label>
            <select className="select" required value={form.filiere_id} onChange={(e) => setForm({ ...form, filiere_id: e.target.value })}>
              {(data?.filieres || []).map((f) => <option key={f.id} value={f.id}>{f.nom}</option>)}
            </select>
          </div>
          <div>
            <label className="label">Semestre</label>
            <input className="input" required maxLength={20} placeholder="Ex. : S5 2026-2027" value={form.semestre} onChange={(e) => setForm({ ...form, semestre: e.target.value })} />
          </div>
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={() => setOpen(false)}>Annuler</button>
            <button type="submit" className="btn btn-primary">Créer</button>
          </div>
        </form>
      </Modal>
    </>
  );
}