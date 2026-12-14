import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { PageHeader } from '../../components/ui/States';
import ModulesParFiliere from '../shared/ModulesParFiliere';
import AnneesScolaires from './AnneesScolaires';

export default function AdminReferentiel() {
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [cle, setCle] = useState(0);
  const [form, setForm] = useState({ code: '', nom: '', responsable_id: '' });

  const responsables = useApi(() => api.get('/users', { params: { role: 'RESPONSABLE' } }).then((r) => asList(r.data)));
  const filieres = useApi(() => api.get('/filieres').then((r) => asList(r.data)));

  async function creerFiliere(e) {
    e.preventDefault();
    try {
      await api.post('/filieres', { ...form, responsable_id: Number(form.responsable_id) });
      toast('Filière créée', form.nom, 'success');
      setOpen(false);
      setForm({ code: '', nom: '', responsable_id: '' });
      setCle((k) => k + 1); // recharge la liste des filières
    } catch (err) {
      toast('Erreur', apiErrorMessage(err), 'error');
    }
  }

  async function changerResponsable(filiereId, responsableId) {
    try {
      await api.patch(`/filieres/${filiereId}`, { responsable_id: Number(responsableId) });
      toast('Responsable affecté', 'La filière a été mise à jour.', 'success');
      filieres.reload();
      setCle((k) => k + 1);
    } catch (err) {
      toast('Modification impossible', apiErrorMessage(err), 'error');
    }
  }

  return (
    <>
      <PageHeader title="Référentiel académique & volumes CM / TD / TP" subtitle="Filières, promotions et modules de l’établissement.">
        <button type="button" className="btn btn-success" onClick={() => setOpen(true)}>+ Nouvelle filière</button>
      </PageHeader>
      <ModulesParFiliere key={cle} />
      <AnneesScolaires key={`annees-${cle}`} />

      {filieres.data?.length > 0 && (
        <div className="card card-flush" style={{ marginBottom: 16 }}>
          {(filieres.data || []).map((filiere) => (
            <div key={filiere.id} className="list-row">
              <div>
                <strong>{filiere.code ? `${filiere.code} — ` : ''}{filiere.nom}</strong>
              </div>
              <select
                className="select select-auto"
                value={filiere.responsable_id || ''}
                onChange={(e) => changerResponsable(filiere.id, e.target.value)}
              >
                <option value="">Choisir un responsable…</option>
                {(responsables.data || []).map((u) => (
                  <option key={u.id} value={u.id}>{[u.prenom, u.nom].filter(Boolean).join(' ')}</option>
                ))}
              </select>
            </div>
          ))}
        </div>
      )}

      <Modal open={open} onClose={() => setOpen(false)} title="Nouvelle filière">
        <form className="form" onSubmit={creerFiliere}>
          <div className="grid-2">
            <div><label className="label">Code</label><input className="input" required maxLength={20} value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} placeholder="Ex. : II-L3" /></div>
            <div><label className="label">Nom</label><input className="input" required maxLength={150} value={form.nom} onChange={(e) => setForm({ ...form, nom: e.target.value })} /></div>
          </div>
          <div>
            <label className="label">Responsable de filière</label>
            <select className="select" required value={form.responsable_id} onChange={(e) => setForm({ ...form, responsable_id: e.target.value })}>
              <option value="">Choisir…</option>
              {(responsables.data || []).map((u) => <option key={u.id} value={u.id}>{[u.prenom, u.nom].filter(Boolean).join(' ')}</option>)}
            </select>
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