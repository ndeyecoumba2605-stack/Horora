import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { formatDate } from '../../utils/dates';

const TYPES = {
  FERIE: { label: 'Jour férié', badge: 'badge-accent' },
  VACANCES: { label: 'Vacances', badge: 'badge-warning' },
  EXAMEN: { label: 'Examens (séances autorisées)', badge: 'badge-primary' },
};

const jour = (iso) => formatDate(new Date(`${String(iso).slice(0, 10)}T12:00:00`));
const VIDE = { type: 'FERIE', debut: '', fin: '', libelle: '' };

/**
 * Jours fériés et vacances (administrateur).
 * GET /periodes-calendrier · POST /periodes-calendrier · DELETE /periodes-calendrier/{id}
 * Aucune séance ne peut y être placée ; les séries sautent ces dates.
 */
export default function AdminCalendrier() {
  const toast = useToast();
  const [ouvert, setOuvert] = useState(false);
  const [form, setForm] = useState(VIDE);
  const [erreur, setErreur] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const [aSupprimer, setASupprimer] = useState(null);

  const periodes = useApi(() => api.get('/periodes-calendrier').then((r) => asList(r.data)));

  async function ajouter(e) {
    e.preventDefault();
    setErreur('');
    setEnvoi(true);
    try {
      await api.post('/periodes-calendrier', { ...form, fin: form.fin || form.debut, libelle: form.libelle.trim() });
      toast('Période ajoutée', form.libelle, 'success');
      setOuvert(false);
      setForm(VIDE);
      periodes.reload();
    } catch (err) {
      setErreur(apiErrorMessage(err));
    } finally {
      setEnvoi(false);
    }
  }

  async function supprimer() {
    try {
      await api.delete(`/periodes-calendrier/${aSupprimer.id}`);
      toast('Période supprimée', aSupprimer.libelle, 'success');
      setASupprimer(null);
      periodes.reload();
    } catch (err) {
      toast('Suppression impossible', apiErrorMessage(err), 'error');
    }
  }

  const liste = (periodes.data || []).filter((p) => TYPES[p.type] || p.type);

  return (
    <>
      <PageHeader title="Jours fériés et vacances" subtitle="Aucune séance ne peut être programmée sur ces dates. Les séries hebdomadaires les sautent automatiquement.">
        <button type="button" className="btn btn-primary" onClick={() => { setForm(VIDE); setErreur(''); setOuvert(true); }}>+ Ajouter une période</button>
      </PageHeader>

      {periodes.loading && <Loader />}
      {periodes.error && <ErrorState error={periodes.error} onRetry={periodes.reload} />}
      {periodes.data && liste.length === 0 && <EmptyState title="Aucune période" message="Ajoutez les jours fériés et les vacances de l’année." />}
      {liste.length > 0 && (
        <div className="card card-flush">
          {liste.map((p) => {
            const t = TYPES[p.type] || { label: p.type, badge: 'badge-neutral' };
            const unJour = String(p.debut).slice(0, 10) === String(p.fin).slice(0, 10);
            return (
              <div key={p.id} className="list-row">
                <div>
                  <strong>{p.libelle}</strong>
                  <p className="page-sub">{unJour ? `Le ${jour(p.debut)}` : `Du ${jour(p.debut)} au ${jour(p.fin)}`}</p>
                </div>
                <div className="row">
                  <span className={`badge ${t.badge}`}>{t.label}</span>
                  <button type="button" className="btn btn-sm btn-danger-soft" onClick={() => setASupprimer(p)}>Supprimer</button>
                </div>
              </div>
            );
          })}
        </div>
      )}

      <Modal open={ouvert} onClose={() => setOuvert(false)} title="Ajouter une période">
        <form className="form" onSubmit={ajouter}>
          <div className="grid-2">
            <div>
              <label className="label">Type</label>
              <select className="select" value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })}>
                <option value="FERIE">Jour férié</option>
                <option value="VACANCES">Vacances</option>
              </select>
            </div>
            <div>
              <label className="label">Libellé</label>
              <input className="input" required maxLength={150} placeholder={form.type === 'FERIE' ? 'Ex. : Fête de l’indépendance' : 'Ex. : Vacances de Pâques'} value={form.libelle} onChange={(e) => setForm({ ...form, libelle: e.target.value })} />
            </div>
          </div>
          <div className="grid-2">
            <div>
              <label className="label">Début</label>
              <input className="input" type="date" required value={form.debut} onChange={(e) => setForm({ ...form, debut: e.target.value })} />
            </div>
            <div>
              <label className="label">Fin {form.type === 'FERIE' ? '(vide = un seul jour)' : ''}</label>
              <input className="input" type="date" required={form.type !== 'FERIE'} min={form.debut || undefined} value={form.fin} onChange={(e) => setForm({ ...form, fin: e.target.value })} />
            </div>
          </div>
          {erreur && <div className="alert alert-error">{erreur}</div>}
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={() => setOuvert(false)}>Annuler</button>
            <button type="submit" className="btn btn-primary" disabled={envoi}>{envoi ? 'Enregistrement…' : 'Ajouter'}</button>
          </div>
        </form>
      </Modal>

      <Modal open={Boolean(aSupprimer)} onClose={() => setASupprimer(null)} title="Supprimer cette période ?" subtitle={aSupprimer ? `${aSupprimer.libelle} • les séances pourront de nouveau être placées sur ces dates.` : ''}>
        <div className="form-actions" style={{ marginTop: 16 }}>
          <button type="button" className="btn btn-outline" onClick={() => setASupprimer(null)}>Annuler</button>
          <button type="button" className="btn btn-danger-soft" onClick={supprimer}>Supprimer</button>
        </div>
      </Modal>
    </>
  );
}