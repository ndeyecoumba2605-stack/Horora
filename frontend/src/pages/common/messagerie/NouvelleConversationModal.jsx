import React, { useMemo, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../../services/api';
import { useApi } from '../../../hooks/useApi';
import Modal from '../../../components/ui/Modal';

const TYPES = {
  RESP_PROF: 'Personnes',
  GROUPE_PROMO: 'Groupes de promotion',
  DELEGUE_PROF: 'Enseignants (en tant que délégué)',
};

const libelleContact = (c) => c.libelle || 'Contact';
const detailContact = (c) => (c.type === 'GROUPE_PROMO' ? 'Annonces et sondages, les étudiants lisent et votent' : '');

/**
 * GET /messagerie/contacts puis POST /conversations avec l'objet choisi tel quel.
 * 201 (créée) ou 200 (déjà existante) : on ouvre la conversation reçue.
 */
export default function NouvelleConversationModal({ open, onClose, onOuverte }) {
  const [recherche, setRecherche] = useState('');
  const [choix, setChoix] = useState(null);
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState('');

  const contacts = useApi(
    () => (open ? api.get('/messagerie/contacts').then((r) => asList(r.data)) : Promise.resolve([])),
    [open],
  );

  const groupes = useMemo(() => {
    const q = recherche.trim().toLowerCase();
    const liste = (contacts.data || []).filter((c) => !q || `${libelleContact(c)} ${detailContact(c)}`.toLowerCase().includes(q));
    const parType = new Map();
    for (const c of liste) {
      const titre = TYPES[c.type] || 'Contacts';
      if (!parType.has(titre)) parType.set(titre, []);
      parType.get(titre).push(c);
    }
    return [...parType.entries()];
  }, [contacts.data, recherche]);

  function fermer() {
    setChoix(null);
    setRecherche('');
    setErreur('');
    onClose();
  }

  async function demarrer() {
    if (!choix) return;
    setEnvoi(true);
    setErreur('');
    try {
      const res = await api.post('/conversations', choix);
      const conversation = res.data;
      setChoix(null);
      setRecherche('');
      onOuverte(conversation, res.status === 201);
    } catch (err) {
      setErreur(apiErrorMessage(err, 'Impossible d’ouvrir cette conversation.'));
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <Modal open={open} onClose={fermer} title="Nouvelle conversation" subtitle="Choisissez une personne ou un groupe." width={520}>
      <div className="form">
        <input className="input" placeholder="Rechercher…" value={recherche} onChange={(e) => setRecherche(e.target.value)} autoFocus />

        <div className="contact-list">
          {contacts.loading && <p className="page-sub">Chargement des contacts…</p>}
          {contacts.error && <div className="alert alert-error">{apiErrorMessage(contacts.error)}</div>}
          {!contacts.loading && !contacts.error && groupes.length === 0 && <p className="page-sub">Aucun contact disponible.</p>}
          {groupes.map(([titre, liste]) => (
            <div key={titre}>
              <p className="contact-group">{titre}</p>
              {liste.map((c, i) => {
                const actif = choix === c;
                return (
                  <button
                    type="button"
                    key={`${c.type}-${c.utilisateur_id ?? ''}-${c.promotion_id ?? ''}-${c.enseignant_id ?? ''}-${i}`}
                    className={`contact-item ${actif ? 'active' : ''}`}
                    onClick={() => setChoix(c)}
                  >
                    <span className="avatar">{libelleContact(c).slice(0, 2)}</span>
                    <span style={{ minWidth: 0 }}>
                      <span className="contact-name">{libelleContact(c)}</span>
                      {detailContact(c) && <span className="contact-detail">{detailContact(c)}</span>}
                    </span>
                  </button>
                );
              })}
            </div>
          ))}
        </div>

        {erreur && <div className="alert alert-error">{erreur}</div>}

        <div className="form-actions">
          <button type="button" className="btn btn-outline" onClick={fermer}>Annuler</button>
          <button type="button" className="btn btn-primary" disabled={!choix || envoi} onClick={demarrer}>
            {envoi ? 'Ouverture…' : 'Ouvrir la conversation'}
          </button>
        </div>
      </div>
    </Modal>
  );
}