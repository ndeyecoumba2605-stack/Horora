import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { ROLE_CONFIG, roleLabel } from '../../config/roles';
import { downloadErrorMessage, downloadResponse } from '../../services/download';

const VIDE = { prenom: '', nom: '', email: '', mot_de_passe: '', role: 'ENSEIGNANT', matricule: '', promotion_id: '' };

export default function AdminUtilisateurs() {
  const { user: moi } = useAuth();
  const toast = useToast();
  const [q, setQ] = useState('');
  const [recherche, setRecherche] = useState('');
  const [role, setRole] = useState('');
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState(VIDE);
  const [exporting, setExporting] = useState(false);

  const { data, loading, error, reload } = useApi(
    () =>
      api
        .get('/users', { params: { page, ...(recherche ? { q: recherche } : {}), ...(role ? { role } : {}) } })
        .then((r) => r.data),
    [page, recherche, role],
  );

  // Promotions (pour créer un compte étudiant).
  const promotions = useApi(async () => {
    const filieres = asList((await api.get('/filieres')).data);
    const lists = await Promise.all(filieres.map((f) => api.get(`/filieres/${f.id}/promotions`).then((r) => asList(r.data).map((p) => ({ ...p, filiere: f.code || f.nom })))));
    return lists.flat();
  });

  async function changerRole(u, nouveau) {
    try {
      const body = { role: nouveau };
      if (nouveau === 'ETUDIANT' && u.promotion_id) {
        body.promotion_id = u.promotion_id;
      }
      await api.put(`/users/${u.id}/role`, body);
      toast('Rôle modifié', `${[u.prenom, u.nom].filter(Boolean).join(' ')} → ${roleLabel(nouveau)}`, 'success');
      reload();
    } catch (e) {
      toast('Modification refusée', apiErrorMessage(e), 'error');
      reload();
    }
  }

  async function changerPromotion(u, promotionId) {
    try {
      await api.patch(`/users/${u.id}`, {
        role: 'ETUDIANT',
        promotion_id: promotionId ? Number(promotionId) : null,
      });
      toast('Promotion modifiée', `${[u.prenom, u.nom].filter(Boolean).join(' ')}`, 'success');
      reload();
    } catch (e) {
      toast('Modification refusée', apiErrorMessage(e), 'error');
      reload();
    }
  }

  async function basculerActif(u) {
    try {
      if (u.actif) await api.post(`/users/${u.id}/desactiver`);
      else await api.patch(`/users/${u.id}`, { actif: true });
      toast(u.actif ? 'Compte désactivé' : 'Compte réactivé', u.email, u.actif ? 'warning' : 'success');
      reload();
    } catch (e) {
      toast('Erreur', apiErrorMessage(e), 'error');
    }
  }

  async function creer(e) {
    e.preventDefault();
    const body = { nom: form.nom, prenom: form.prenom || null, email: form.email, mot_de_passe: form.mot_de_passe, role: form.role };
    if (form.role === 'ETUDIANT') {
      body.matricule = form.matricule || null;
      body.promotion_id = form.promotion_id ? Number(form.promotion_id) : null;
    }
    try {
      await api.post('/users', body);
      toast('Compte créé', `${form.email} (${roleLabel(form.role)})`, 'success');
      setOpen(false);
      setForm(VIDE);
      reload();
    } catch (err) {
      toast('Création impossible', apiErrorMessage(err), 'error');
    }
  }

  async function exporter() {
    setExporting(true);
    try {
      const response = await api.get('/exports/users.xlsx', {
        params: {
          ...(recherche ? { q: recherche } : {}),
          ...(role ? { role } : {}),
        },
        responseType: 'blob',
      });
      downloadResponse(response, 'HORORA_Liste_Utilisateurs.xlsx');
      toast('Export terminé', 'La liste des utilisateurs a été téléchargée.', 'success');
    } catch (err) {
      toast('Export impossible', await downloadErrorMessage(err, 'Le téléchargement a échoué.'), 'error');
    } finally {
      setExporting(false);
    }
  }

  const users = asList(data);
  const totalPages = data?.total && data?.par_page ? Math.ceil(data.total / data.par_page) : 1;

  return (
    <>
      <PageHeader title="Utilisateurs & rôles" subtitle="Chaque rôle n’a accès qu’à son propre espace dans HORORA.">
        <button type="button" className="btn btn-outline" onClick={exporter} disabled={exporting}>
          {exporting ? 'Exportation…' : 'Exporter en Excel'}
        </button>
        <button type="button" className="btn btn-primary" onClick={() => setOpen(true)}>+ Créer un compte</button>
      </PageHeader>

      <form className="card row" style={{ padding: 14 }} onSubmit={(e) => { e.preventDefault(); setPage(1); setRecherche(q.trim()); }}>
        <input className="input" style={{ flex: 1, minWidth: 200 }} placeholder="Rechercher nom, e-mail, matricule..." value={q} onChange={(e) => setQ(e.target.value)} />
        <select className="select select-auto" value={role} onChange={(e) => { setPage(1); setRole(e.target.value); }}>
          <option value="">Tous les rôles</option>
          {Object.entries(ROLE_CONFIG).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}
        </select>
        <button type="submit" className="btn btn-outline">Rechercher</button>
      </form>

      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !users.length && <EmptyState title="Aucun utilisateur" />}
      {users.length > 0 && (
        <div className="card card-flush">
          {users.map((u) => (
            <div key={u.id} className="list-row">
              <div>
                <strong>{[u.prenom, u.nom].filter(Boolean).join(' ')}</strong>{' '}
                <span className={`badge ${u.actif ? 'badge-success' : 'badge-neutral'}`}>{u.actif ? 'Actif' : 'Désactivé'}</span>
                <div style={{ fontSize: 12, color: 'var(--muted)' }}>{u.email}{u.matricule ? ` • ${u.matricule}` : ''}</div>
              </div>
              <div className="row">
                <select className="select select-auto" value={u.role} disabled={u.id === moi.id} onChange={(e) => changerRole(u, e.target.value)}>
                  {Object.entries(ROLE_CONFIG).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}
                </select>
                {u.role === 'ETUDIANT' && (
                  <select
                    className="select select-auto"
                    value={u.promotion_id || ''}
                    onChange={(e) => changerPromotion(u, e.target.value)}
                    title="Promotion de l’étudiant"
                  >
                    <option value="">Choisir une promotion…</option>
                    {(promotions.data || []).map((p) => (
                      <option key={p.id} value={p.id}>{p.filiere} — {p.nom}</option>
                    ))}
                  </select>
                )}
                <button type="button" className="btn btn-outline" disabled={u.id === moi.id} onClick={() => basculerActif(u)}>
                  {u.actif ? 'Désactiver' : 'Activer'}
                </button>
              </div>
            </div>
          ))}
        </div>
      )}

      {totalPages > 1 && (
        <div className="row" style={{ justifyContent: 'center' }}>
          <button type="button" className="btn btn-outline btn-sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>Précédent</button>
          <span style={{ fontSize: 12.5 }}>Page {page} / {totalPages}</span>
          <button type="button" className="btn btn-outline btn-sm" disabled={page >= totalPages} onClick={() => setPage(page + 1)}>Suivant</button>
        </div>
      )}

      <Modal open={open} onClose={() => setOpen(false)} title="Créer un compte" subtitle="Le rôle détermine l’espace auquel la personne aura accès.">
        <form className="form" onSubmit={creer}>
          <div className="grid-2">
            <div><label className="label">Prénom</label><input className="input" value={form.prenom} onChange={(e) => setForm({ ...form, prenom: e.target.value })} /></div>
            <div><label className="label">Nom</label><input className="input" required value={form.nom} onChange={(e) => setForm({ ...form, nom: e.target.value })} /></div>
            <div><label className="label">E-mail UAM</label><input className="input" type="email" required value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} /></div>
            <div><label className="label">Mot de passe provisoire</label><input className="input" type="password" minLength={8} required value={form.mot_de_passe} onChange={(e) => setForm({ ...form, mot_de_passe: e.target.value })} /></div>
            <div>
              <label className="label">Rôle</label>
              <select className="select" value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })}>
                {Object.entries(ROLE_CONFIG).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}
              </select>
            </div>
            {form.role === 'ETUDIANT' && (
              <>
                <div><label className="label">Matricule</label><input className="input" value={form.matricule} onChange={(e) => setForm({ ...form, matricule: e.target.value })} /></div>
                <div>
                  <label className="label">Promotion</label>
                  <select className="select" required value={form.promotion_id} onChange={(e) => setForm({ ...form, promotion_id: e.target.value })}>
                    <option value="">Choisir…</option>
                    {(promotions.data || []).map((p) => <option key={p.id} value={p.id}>{p.filiere} — {p.nom} ({p.annee})</option>)}
                  </select>
                </div>
              </>
            )}
          </div>
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={() => setOpen(false)}>Annuler</button>
            <button type="submit" className="btn btn-primary">Créer le compte</button>
          </div>
        </form>
      </Modal>
    </>
  );
}