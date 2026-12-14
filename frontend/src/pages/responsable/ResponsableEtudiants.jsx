import React, { useMemo, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';

const nomComplet = (e) => [e.prenom, e.nom].filter(Boolean).join(' ');

/**
 * Étudiants de la filière du responsable, avec désignation du délégué de classe.
 * GET /filieres/{id}/etudiants?promotion_id=&groupe_id=&actif=
 * PATCH /promotions/{id}/delegue { etudiant_id: 12 | null }
 */
export default function ResponsableEtudiants() {
  const { user } = useAuth();
  const toast = useToast();
  const [filiereId, setFiliereId] = useState('');
  const [promotionId, setPromotionId] = useState('');
  const [groupeId, setGroupeId] = useState('');
  const [actif, setActif] = useState('1');
  const [recherche, setRecherche] = useState('');
  const [envoi, setEnvoi] = useState(null);

  const filieres = useApi(async () => asList((await api.get('/filieres')).data).filter((f) => Number(f.responsable_id) === Number(user.id)), [user.id]);
  const filiere = filiereId || String(filieres.data?.[0]?.id || '');

  const promotions = useApi(
    () => (filiere ? api.get(`/filieres/${filiere}/promotions`).then((r) => asList(r.data)) : Promise.resolve([])),
    [filiere],
  );
  const groupes = useApi(
    () => (promotionId ? api.get(`/promotions/${promotionId}/groupes`).then((r) => asList(r.data)) : Promise.resolve([])),
    [promotionId],
  );

  const etudiants = useApi(() => {
    if (!filiere) return Promise.resolve([]);
    const params = {};
    if (promotionId) params.promotion_id = promotionId;
    if (groupeId) params.groupe_id = groupeId;
    if (actif !== '') params.actif = actif;
    return api.get(`/filieres/${filiere}/etudiants`, { params }).then((r) => asList(r.data));
  }, [filiere, promotionId, groupeId, actif]);

  const liste = useMemo(() => {
    const q = recherche.trim().toLowerCase();
    const tous = etudiants.data || [];
    return q ? tous.filter((e) => `${e.prenom} ${e.nom} ${e.matricule || ''} ${e.email || ''}`.toLowerCase().includes(q)) : tous;
  }, [etudiants.data, recherche]);

  // Délégué actuel de chaque promotion présente dans la liste.
  const delegues = useMemo(
    () => Object.fromEntries((etudiants.data || []).filter((e) => e.delegue).map((e) => [e.promotion_id, e])),
    [etudiants.data],
  );

  async function designer(etudiant, retirer = false) {
    setEnvoi(etudiant.id);
    try {
      await api.patch(`/promotions/${etudiant.promotion_id}/delegue`, { etudiant_id: retirer ? null : etudiant.id });
      toast(
        retirer ? 'Délégué retiré' : 'Délégué désigné',
        retirer ? `${etudiant.promotion} n’a plus de délégué.` : `${nomComplet(etudiant)} est délégué(e) de ${etudiant.promotion}.`,
        'success',
      );
      etudiants.reload();
    } catch (err) {
      toast('Action impossible', apiErrorMessage(err), 'error');
    } finally {
      setEnvoi(null);
    }
  }

  if (filieres.loading) return <Loader />;
  if (filieres.error) return <ErrorState error={filieres.error} onRetry={filieres.reload} />;
  if (!filieres.data.length) return <EmptyState title="Aucune filière" message="Aucune filière ne vous est attribuée." />;

  return (
    <>
      <PageHeader title="Étudiants et délégués" subtitle="Consultez les étudiants de votre filière et désignez le délégué de chaque promotion." />

      <div className="card row" style={{ padding: 14, gap: 8, flexWrap: 'wrap' }}>
        <select className="select select-auto" value={filiere} onChange={(e) => { setFiliereId(e.target.value); setPromotionId(''); setGroupeId(''); }}>
          {filieres.data.map((f) => <option key={f.id} value={f.id}>{f.code ? `${f.code} — ` : ''}{f.nom}</option>)}
        </select>
        <select className="select select-auto" value={promotionId} onChange={(e) => { setPromotionId(e.target.value); setGroupeId(''); }}>
          <option value="">Toutes les promotions</option>
          {(promotions.data || []).map((p) => <option key={p.id} value={p.id}>{p.nom}{p.annee ? ` (${p.annee})` : ''}</option>)}
        </select>
        <select className="select select-auto" value={groupeId} disabled={!promotionId} onChange={(e) => setGroupeId(e.target.value)}>
          <option value="">{promotionId ? 'Tous les groupes de TP' : 'Groupe : choisir une promotion'}</option>
          {(groupes.data || []).map((g) => <option key={g.id} value={g.id}>{g.nom}</option>)}
        </select>
        <select className="select select-auto" value={actif} onChange={(e) => setActif(e.target.value)}>
          <option value="1">Actifs</option>
          <option value="0">Inactifs</option>
          <option value="">Actifs et inactifs</option>
        </select>
        <input className="input" style={{ maxWidth: 240 }} placeholder="Rechercher (nom, matricule)…" value={recherche} onChange={(e) => setRecherche(e.target.value)} />
      </div>

      {Object.values(delegues).length > 0 && (
        <div className="row" style={{ gap: 8, flexWrap: 'wrap' }}>
          {Object.values(delegues).map((d) => (
            <span key={d.promotion_id} className="badge badge-primary">Délégué(e) {d.promotion} : {nomComplet(d)}</span>
          ))}
        </div>
      )}

      {etudiants.loading && <Loader />}
      {etudiants.error && <ErrorState error={etudiants.error} onRetry={etudiants.reload} />}
      {etudiants.data && liste.length === 0 && <EmptyState title="Aucun étudiant" message="Aucun étudiant ne correspond à ces filtres." />}
      {liste.length > 0 && (
        <div className="table-wrap">
          <table className="edt-table" style={{ minWidth: 0 }}>
            <thead>
              <tr>
                <th>Nom</th>
                <th>Prénom</th>
                <th>Matricule</th>
                <th>Promotion</th>
                <th>Groupes</th>
                <th style={{ width: 200 }}>Délégué</th>
              </tr>
            </thead>
            <tbody>
              {liste.map((e) => (
                <tr key={e.id} style={e.actif ? undefined : { opacity: 0.6 }}>
                  <td>
                    <strong>{e.nom}</strong>
                    {!e.actif && <span className="badge badge-neutral" style={{ marginLeft: 6 }}>Inactif</span>}
                  </td>
                  <td>{e.prenom}</td>
                  <td>{e.matricule || '—'}</td>
                  <td>{e.promotion}</td>
                  <td>{(e.groupes || []).map((g) => g.nom).join(', ') || '—'}</td>
                  <td>
                    {e.delegue ? (
                      <div className="row" style={{ gap: 6 }}>
                        <span className="badge badge-success">Délégué</span>
                        <button type="button" className="btn btn-sm btn-outline" disabled={envoi === e.id} onClick={() => designer(e, true)}>Retirer</button>
                      </div>
                    ) : (
                      e.actif && (
                        <button type="button" className="btn btn-sm btn-soft" disabled={envoi === e.id} onClick={() => designer(e)}>
                          {delegues[e.promotion_id] ? 'Désigner à la place' : 'Désigner délégué'}
                        </button>
                      )
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  );
}