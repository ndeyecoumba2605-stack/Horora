import React, { useEffect, useRef, useState } from 'react';
import api, { apiErrorMessage } from '../../../services/api';
import { useToast } from '../../../components/ui/Toast';
import { MAX_CARACTERES, dateMessage, estModifie, heureMessage, nomAuteur } from '../../../utils/messagerie';
import PieceJointe from './PieceJointe';
import SondageMessage from './SondageMessage';

/** L'API renvoie le message complet après chaque action : on le reprend tel quel. */
function messageDepuisReponse(ancien, reponse) {
  return reponse && reponse.id === ancien.id ? reponse : ancien;
}

export default function MessageBulle({ message, onChange }) {
  const toast = useToast();
  const [menu, setMenu] = useState(false);
  const [edition, setEdition] = useState(false);
  const [texte, setTexte] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const menuRef = useRef(null);

  const mien = Boolean(message.mien);
  const supprime = Boolean(message.supprime);
  const sondage = String(message.type || '').toUpperCase() === 'SONDAGE';
  const fichiers = message.pieces_jointes || [];
  const actions = !supprime && (message.peut_modifier || message.peut_supprimer);

  // Ferme le menu au clic à l'extérieur.
  useEffect(() => {
    if (!menu) return undefined;
    const fermer = (e) => {
      if (menuRef.current && !menuRef.current.contains(e.target)) setMenu(false);
    };
    document.addEventListener('mousedown', fermer);
    return () => document.removeEventListener('mousedown', fermer);
  }, [menu]);

  function commencerEdition() {
    setTexte(message.contenu || '');
    setEdition(true);
    setMenu(false);
  }

  async function enregistrer() {
    const contenu = texte.trim();
    if (!contenu || contenu === message.contenu) {
      setEdition(false);
      return;
    }
    setEnvoi(true);
    try {
      const { data } = await api.patch(`/messages/${message.id}`, { contenu });
      onChange(messageDepuisReponse({ ...message, contenu, modifie: true }, data));
      setEdition(false);
    } catch (err) {
      toast('Modification impossible', apiErrorMessage(err), 'error');
    } finally {
      setEnvoi(false);
    }
  }

  async function supprimer() {
    setMenu(false);
    if (!window.confirm('Supprimer ce message ? Les autres verront « Message supprimé ».')) return;
    try {
      const res = await api.delete(`/messages/${message.id}`);
      const base = { ...message, supprime: true, contenu: null, pieces_jointes: [], sondage: null, peut_modifier: false, peut_supprimer: false };
      onChange(res.status === 204 ? base : messageDepuisReponse(base, res.data));
    } catch (err) {
      toast('Suppression impossible', apiErrorMessage(err), 'error');
    }
  }

  return (
    <div className={`msg ${mien ? 'msg-mine' : ''}`}>
      <div className="msg-meta">
        <strong>{mien ? 'Moi' : nomAuteur(message)}</strong>
        <span>{heureMessage(dateMessage(message))}</span>
        {estModifie(message) && <span className="msg-edited">modifié</span>}
      </div>

      <div className="msg-row">
        <div className={`msg-bubble ${sondage && !supprime ? 'msg-bubble-poll' : ''}`}>
          {supprime ? (
            <em className="msg-deleted">Message supprimé</em>
          ) : edition ? (
            <div className="msg-edit">
              <textarea
                className="textarea"
                rows={3}
                maxLength={MAX_CARACTERES}
                value={texte}
                autoFocus
                onChange={(e) => setTexte(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
                    e.preventDefault();
                    enregistrer();
                  }
                  if (e.key === 'Escape') setEdition(false);
                }}
              />
              <div className="row" style={{ justifyContent: 'flex-end', marginTop: 6 }}>
                <button type="button" className="btn btn-outline btn-sm" onClick={() => setEdition(false)}>Annuler</button>
                <button type="button" className="btn btn-primary btn-sm" disabled={envoi || !texte.trim()} onClick={enregistrer}>Enregistrer</button>
              </div>
            </div>
          ) : sondage ? (
            <SondageMessage message={message} onMaj={(r) => onChange(messageDepuisReponse(message, r))} />
          ) : (
            <>
              {message.contenu && <p className="msg-text">{message.contenu}</p>}
              {fichiers.length > 0 && (
                <div className="msg-files">
                  {fichiers.map((f) => <PieceJointe key={f.id ?? f.url} fichier={f} />)}
                </div>
              )}
            </>
          )}
        </div>

        {actions && !edition && (
          <div className="msg-menu" ref={menuRef}>
            <button type="button" className="msg-menu-btn" aria-label="Actions sur le message" onClick={() => setMenu((v) => !v)}>⋯</button>
            {menu && (
              <div className="msg-menu-list">
                {message.peut_modifier && !sondage && <button type="button" onClick={commencerEdition}>Modifier</button>}
                {message.peut_supprimer && <button type="button" className="danger" onClick={supprimer}>Supprimer</button>}
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  );
}