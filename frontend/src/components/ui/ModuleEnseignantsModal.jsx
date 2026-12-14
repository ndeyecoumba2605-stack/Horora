import React, { useEffect, useMemo, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useToast } from './Toast';
import Modal from './Modal';
import { ErrorState, Loader } from './States';

const TYPES_SEANCE = [
  { key: 'CM', vol: 'volume_cm' },
  { key: 'TD', vol: 'volume_td' },
  { key: 'TP', vol: 'volume_tp' },
];

const nomComplet = (u) => [u.prenom, u.nom].filter(Boolean).join(' ') || `Enseignant n° ${u.id}`;

/**
 * Rattachement des enseignants à un module (table enseignant_module).
 * GET /modules/{id}/enseignants : liste actuelle avec les types (CM/TD/TP).
 * PUT /modules/{id}/enseignants : remplace TOUTE la liste.
 * Seuls les enseignants rattachés pourront être choisis pour une séance de ce module.
 */
export default function ModuleEnseignantsModal({ module, onClose, onSaved }) {
  const toast = useToast();
  const [tous, setTous] = useState([]);
  const [choix, setChoix] = useState({}); // { [enseignantId]: ['CM', 'TD'] }
  const [recherche, setRecherche] = useState('');
  const [chargement, setChargement] = useState(true);
  const [erreurChargement, setErreurChargement] = useState(null);
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState('');
  const [essai, setEssai] = useState(0);

  // Types proposés : ceux qui ont un volume, plus ceux déjà cochés (pour pouvoir les retirer).
  const typesModule = useMemo(() => {
    const dejaCoches = new Set(Object.values(choix).flat());
    return TYPES_SEANCE.filter((t) => Number(module[t.vol]) > 0 || dejaCoches.has(t.key)).map((t) => t.key);
  }, [module, choix]);

  useEffect(() => {
    let actif = true;
    setChargement(true);
    setErreurChargement(null);
    Promise.all([api.get('/enseignants'), api.get(`/modules/${module.id}/enseignants`)])
      .then(([ens, rattaches]) => {
        if (!actif) return;
        setTous(asList(ens.data));
        setChoix(Object.fromEntries(asList(rattaches.data).map((e) => [e.id, e.types || []])));
      })
      .catch((err) => actif && setErreurChargement(err))
      .finally(() => actif && setChargement(false));
    return () => {
      actif = false;
    };
  }, [module.id, essai]);

  const liste = useMemo(() => {
    const q = recherche.trim().toLowerCase();
    const filtres = q
      ? tous.filter((u) => `${u.prenom || ''} ${u.nom || ''} ${u.email || ''}`.toLowerCase().includes(q))
      : tous;
    // Les enseignants déjà rattachés en premier.
    return [...filtres].sort((a, b) => Number(!!choix[b.id]?.length) - Number(!!choix[a.id]?.length));
  }, [tous, recherche, choix]);

  const nbRattaches = Object.values(choix).filter((t) => t.length).length;

  function basculer(id, type) {
    setChoix((c) => {
      const actuels = c[id] || [];
      const suivants = actuels.includes(type) ? actuels.filter((t) => t !== type) : [...actuels, type];
      return { ...c, [id]: TYPES_SEANCE.map((t) => t.key).filter((k) => suivants.includes(k)) };
    });
  }

  function basculerTout(id) {
    setChoix((c) => {
      const actuels = c[id] || [];
      const toutCoche = typesModule.every((t) => actuels.includes(t));
      return { ...c, [id]: toutCoche ? [] : [...typesModule] };
    });
  }

  async function enregistrer() {
    setErreur('');
    setEnvoi(true);
    const enseignants = Object.entries(choix)
      .filter(([, types]) => types.length)
      .map(([id, types]) => ({ enseignant_id: Number(id), types }));
    try {
      await api.put(`/modules/${module.id}/enseignants`, { enseignants });
      toast('Enseignants rattachés', `${module.intitule} : ${enseignants.length} enseignant(s).`, 'success');
      onSaved?.();
      onClose();
    } catch (err) {
      setErreur(apiErrorMessage(err));
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <Modal
      open
      onClose={onClose}
      width={680}
      title={`Enseignants du module « ${module.intitule} »`}
      subtitle="Cochez les types de séance que chaque enseignant peut assurer. Seuls ces enseignants seront proposés lors de la programmation."
    >
      {chargement && <Loader />}
      {erreurChargement && <ErrorState error={erreurChargement} onRetry={() => setEssai((n) => n + 1)} />}
      {!chargement && !erreurChargement && (
        <div className="form">
          <div className="row-between">
            <input
              className="input"
              style={{ maxWidth: 320 }}
              placeholder="Rechercher un enseignant…"
              value={recherche}
              onChange={(e) => setRecherche(e.target.value)}
            />
            <span className={`badge ${nbRattaches ? 'badge-primary' : 'badge-warning'}`}>
              {nbRattaches} enseignant(s) rattaché(s)
            </span>
          </div>

          {!nbRattaches && (
            <div className="alert alert-warning">
              Aucun enseignant n’est rattaché : aucune séance ne pourra être programmée sur ce module.
            </div>
          )}

          <div className="table-wrap" style={{ maxHeight: 380, overflowY: 'auto' }}>
            <table className="edt-table" style={{ minWidth: 0 }}>
              <thead>
                <tr>
                  <th>Enseignant</th>
                  {typesModule.map((t) => <th key={t} style={{ textAlign: 'center', width: 60 }}>{t}</th>)}
                  <th style={{ textAlign: 'center', width: 70 }}>Tous</th>
                </tr>
              </thead>
              <tbody>
                {liste.length === 0 && (
                  <tr><td colSpan={typesModule.length + 2} className="empty">Aucun enseignant trouvé.</td></tr>
                )}
                {liste.map((u) => {
                  const types = choix[u.id] || [];
                  return (
                    <tr key={u.id} style={types.length ? { background: 'var(--primary-light)' } : undefined}>
                      <td>
                        <strong>{nomComplet(u)}</strong>
                        {u.email && <div style={{ fontSize: 11, color: 'var(--muted)' }}>{u.email}</div>}
                      </td>
                      {typesModule.map((t) => (
                        <td key={t} style={{ textAlign: 'center' }}>
                          <input
                            type="checkbox"
                            aria-label={`${nomComplet(u)} — ${t}`}
                            checked={types.includes(t)}
                            onChange={() => basculer(u.id, t)}
                          />
                        </td>
                      ))}
                      <td style={{ textAlign: 'center' }}>
                        <input
                          type="checkbox"
                          aria-label={`${nomComplet(u)} — tous les types`}
                          checked={typesModule.length > 0 && typesModule.every((t) => types.includes(t))}
                          onChange={() => basculerTout(u.id)}
                        />
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          {erreur && <div className="alert alert-error"><strong>Refusé par le serveur :</strong> {erreur}</div>}

          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={onClose}>Annuler</button>
            <button type="button" className="btn btn-primary" disabled={envoi} onClick={enregistrer}>
              {envoi ? 'Enregistrement…' : 'Enregistrer le rattachement'}
            </button>
          </div>
        </div>
      )}
    </Modal>
  );
}
