import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { useAuth } from '../../context/AuthContext';

export default function ResponsableGroupes() {
  const { user } = useAuth();
  const toast = useToast();
  const [filiereId, setFiliereId] = useState('');
  const [promotionId, setPromotionId] = useState('');
  const [groupeId, setGroupeId] = useState('');
  const [nom, setNom] = useState('');
  const [moduleId, setModuleId] = useState('');
  const [assignmentDraft, setAssignmentDraft] = useState(null);
  const [saving, setSaving] = useState(false);

  const filieres = useApi(async () => asList((await api.get('/filieres')).data));
  const mesFilieres = (filieres.data || []).filter((f) => Number(f.responsable_id) === Number(user.id));
  const selectedFiliereId = filiereId || String(mesFilieres[0]?.id || '');
  const promotions = useApi(
    async () => (selectedFiliereId ? asList((await api.get(`/filieres/${selectedFiliereId}/promotions`)).data) : []),
    [selectedFiliereId],
  );
  const selectedPromotionId = (promotions.data || []).some((p) => String(p.id) === promotionId)
    ? promotionId
    : String(promotions.data?.[0]?.id || '');
  const promotion = (promotions.data || []).find((p) => String(p.id) === selectedPromotionId);
  const structure = useApi(async () => {
    if (!selectedPromotionId || !selectedFiliereId) {
      return { promotionId: selectedPromotionId, groupes: [], etudiants: [], modules: [] };
    }
    const [groupes, etudiants, modules] = await Promise.all([
      api.get(`/promotions/${selectedPromotionId}/groupes`),
      api.get(`/promotions/${selectedPromotionId}/etudiants`),
      api.get(`/filieres/${selectedFiliereId}/modules`, { params: { promotion_id: selectedPromotionId } }),
    ]);
    return {
      promotionId: selectedPromotionId,
      groupes: asList(groupes.data),
      etudiants: asList(etudiants.data),
      modules: asList(modules.data),
    };
  }, [selectedPromotionId, selectedFiliereId]);

  const structureReady = structure.data?.promotionId === selectedPromotionId;
  const groupes = structureReady ? structure.data.groupes : [];
  const etudiants = structureReady ? structure.data.etudiants : [];
  const modules = structureReady ? structure.data.modules : [];
  const selectedGroupeId = groupes.some((g) => String(g.id) === groupeId)
    ? groupeId
    : String(groupes[0]?.id || '');
  const selectedGroupe = groupes.find((g) => String(g.id) === selectedGroupeId);
  const moduleValue = modules.some((module) => String(module.id) === moduleId)
    ? moduleId
    : String(modules[0]?.id || '');
  const affectedStudentIds = assignmentDraft?.groupeId === selectedGroupeId
    ? assignmentDraft.etudiantIds
    : etudiants.filter((student) => student.groupe_ids.some((id) => Number(id) === Number(selectedGroupe?.id))).map((student) => student.id);

  async function creerGroupe(event) {
    event.preventDefault();
    if (!promotion) return;
    setSaving(true);
    try {
      const body = { nom: nom.trim() };
      if (!promotion.groupes_tp_fixes) body.module_id = Number(moduleValue);
      const { data } = await api.post(`/promotions/${selectedPromotionId}/groupes`, body);
      toast('Groupe créé', `${data.nom} a été ajouté à ${promotion.nom}.`, 'success');
      setNom('');
      setGroupeId(String(data.id));
      structure.reload();
    } catch (error) {
      toast('Création impossible', apiErrorMessage(error), 'error');
    } finally {
      setSaving(false);
    }
  }

  async function enregistrerAffectations(event) {
    event.preventDefault();
    if (!selectedGroupeId) return;
    setSaving(true);
    try {
      await api.put(`/groupes/${selectedGroupeId}/etudiants`, { etudiant_ids: affectedStudentIds });
      toast('Affectations enregistrées', 'Les étudiants du groupe ont été mis à jour et notifiés.', 'success');
      setAssignmentDraft(null);
      structure.reload();
    } catch (error) {
      toast('Enregistrement impossible', apiErrorMessage(error), 'error');
    } finally {
      setSaving(false);
    }
  }

  function toggleEtudiant(id) {
    const updated = affectedStudentIds.includes(id)
      ? affectedStudentIds.filter((studentId) => studentId !== id)
      : [...affectedStudentIds, id];
    setAssignmentDraft({ groupeId: selectedGroupeId, etudiantIds: updated });
  }

  if (filieres.loading) return <Loader />;
  if (filieres.error) return <ErrorState error={filieres.error} onRetry={filieres.reload} />;

  return (
    <>
      <PageHeader title="Groupes et affectations" subtitle="Créez les groupes de TP et gérez les étudiants des promotions de vos filières." />
      {mesFilieres.length === 0 ? (
        <EmptyState title="Aucune filière attribuée" message="La gestion des groupes est disponible pour les filières dont vous êtes responsable." />
      ) : (
        <>
          <div className="card grid-2">
            <div>
              <label className="label">Filière</label>
              <select className="select" value={selectedFiliereId} onChange={(event) => { setFiliereId(event.target.value); setPromotionId(''); setGroupeId(''); }}>
                {mesFilieres.map((f) => <option key={f.id} value={f.id}>{f.nom}</option>)}
              </select>
            </div>
            <div>
              <label className="label">Promotion</label>
              <select className="select" value={selectedPromotionId} onChange={(event) => { setPromotionId(event.target.value); setGroupeId(''); }}>
                {(promotions.data || []).map((p) => <option key={p.id} value={p.id}>{p.nom} ({p.effectif} étudiants)</option>)}
              </select>
            </div>
          </div>

          {promotions.loading && <Loader />}
          {promotions.error && <ErrorState error={promotions.error} onRetry={promotions.reload} />}
          {promotion && (
            <div className="grid-2">
              <form className="card form" onSubmit={creerGroupe}>
                <h2 style={{ fontSize: 15 }}>Créer un groupe de TP</h2>
                <div>
                  <label className="label">Nom du groupe</label>
                  <input className="input" required maxLength={100} value={nom} onChange={(event) => setNom(event.target.value)} placeholder="Ex. : TP-A" />
                </div>
                {!promotion.groupes_tp_fixes && (
                  <div>
                    <label className="label">Module associé</label>
                    <select className="select" required value={moduleValue} onChange={(event) => setModuleId(event.target.value)}>
                      <option value="">Sélectionner un module</option>
                      {modules.map((module) => <option key={module.id} value={module.id}>{module.intitule}</option>)}
                    </select>
                  </div>
                )}
                <p className="page-sub">
                  {promotion.groupes_tp_fixes
                    ? 'Ces groupes sont communs aux modules de TP.'
                    : 'Ce groupe sera associé au module sélectionné.'}
                </p>
                <button className="btn btn-primary" type="submit" disabled={saving || structure.loading || (!promotion.groupes_tp_fixes && !moduleValue)}>
                  {saving ? 'Création…' : 'Créer le groupe'}
                </button>
              </form>

              <form className="card form" onSubmit={enregistrerAffectations}>
                <h2 style={{ fontSize: 15 }}>Affecter les étudiants</h2>
                <div>
                  <label className="label">Groupe</label>
                  <select className="select" value={selectedGroupeId} onChange={(event) => setGroupeId(event.target.value)}>
                    <option value="">Sélectionner un groupe</option>
                    {groupes.map((g) => <option key={g.id} value={g.id}>{g.nom} ({g.effectif} étudiants)</option>)}
                  </select>
                </div>
                {structure.loading && <Loader />}
                {structure.error && <ErrorState error={structure.error} onRetry={structure.reload} />}
                {selectedGroupeId && etudiants.length === 0 && (
                  <p className="page-sub">Aucun étudiant n’est inscrit dans cette promotion.</p>
                )}
                {selectedGroupeId && etudiants.length > 0 && (
                  <div className="stack" style={{ maxHeight: 260, overflowY: 'auto' }}>
                    {etudiants.map((student) => (
                      <label key={student.id} className="row" style={{ justifyContent: 'flex-start' }}>
                        <input type="checkbox" checked={affectedStudentIds.includes(student.id)} onChange={() => toggleEtudiant(student.id)} />
                        <span>{[student.prenom, student.nom].filter(Boolean).join(' ')}{student.matricule ? ` • ${student.matricule}` : ''}</span>
                      </label>
                    ))}
                  </div>
                )}
                <button className="btn btn-primary" type="submit" disabled={saving || structure.loading || !selectedGroupeId}>
                  {saving ? 'Enregistrement…' : 'Enregistrer les affectations'}
                </button>
              </form>
            </div>
          )}
        </>
      )}
    </>
  );
}
