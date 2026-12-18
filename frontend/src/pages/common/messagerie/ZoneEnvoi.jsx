import React, { useRef, useState } from 'react';
import api, { apiErrorMessage } from '../../../services/api';
import { EXTENSIONS_AUTORISEES, MAX_CARACTERES, MAX_FICHIERS, tailleLisible, verifierFichiers } from '../../../utils/messagerie';

const ACCEPT = EXTENSIONS_AUTORISEES.map((e) => `.${e}`).join(',');

/**
 * Zone d'envoi : Entrée envoie, Maj+Entrée saute une ligne, 2000 caractères au plus,
 * 3 pièces jointes au plus (5 Mo chacune). Envoi en FormData (contenu, fichiers[]).
 */
export default function ZoneEnvoi({ conversationId, onEnvoye, onSondage }) {
  const [texte, setTexte] = useState('');
  const [fichiers, setFichiers] = useState([]);
  const [erreurs, setErreurs] = useState([]);
  const [envoi, setEnvoi] = useState(false);
  const inputFichier = useRef(null);
  const zoneTexte = useRef(null);

  function ajouterFichiers(e) {
    const { acceptes, erreurs: refus } = verifierFichiers([...e.target.files], fichiers.length);
    setFichiers((l) => [...l, ...acceptes]);
    setErreurs(refus);
    e.target.value = '';
  }

  async function envoyer() {
    const contenu = texte.trim();
    if ((!contenu && fichiers.length === 0) || envoi) return;
    // Dernier contrôle avant l'envoi (au cas où).
    const { erreurs: refus } = verifierFichiers(fichiers, 0);
    if (refus.length) {
      setErreurs(refus);
      return;
    }
    const formulaire = new FormData();
    if (contenu) formulaire.append('contenu', contenu);
    fichiers.forEach((f) => formulaire.append('fichiers[]', f));

    setEnvoi(true);
    setErreurs([]);
    try {
      const { data } = await api.post(`/conversations/${conversationId}/messages`, formulaire);
      setTexte('');
      setFichiers([]);
      onEnvoye(data);
      zoneTexte.current?.focus();
    } catch (err) {
      setErreurs([apiErrorMessage(err, 'Le message n’a pas pu être envoyé.')]);
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <div className="composer">
      {fichiers.length > 0 && (
        <div className="composer-files">
          {fichiers.map((f, i) => (
            <span key={`${f.name}-${i}`} className="composer-file">
              📎 {f.name} <small>{tailleLisible(f.size)}</small>
              <button type="button" aria-label={`Retirer ${f.name}`} onClick={() => setFichiers((l) => l.filter((_, j) => j !== i))}>✕</button>
            </span>
          ))}
        </div>
      )}
      {erreurs.length > 0 && (
        <div className="alert alert-error" role="alert">
          {erreurs.map((m) => <div key={m}>{m}</div>)}
        </div>
      )}

      <div className="composer-row">
        <button
          type="button"
          className="icon-btn"
          title={`Joindre un fichier (${MAX_FICHIERS} au plus, 5 Mo chacun)`}
          aria-label="Joindre un fichier"
          disabled={fichiers.length >= MAX_FICHIERS || envoi}
          onClick={() => inputFichier.current?.click()}
        >
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
            <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48" />
          </svg>
        </button>
        <input ref={inputFichier} type="file" multiple accept={ACCEPT} hidden onChange={ajouterFichiers} />

        {onSondage && (
          <button type="button" className="btn btn-soft btn-sm" onClick={onSondage} disabled={envoi}>
            Créer un sondage
          </button>
        )}

        <textarea
          ref={zoneTexte}
          className="textarea composer-input"
          rows={1}
          placeholder="Écrire un message…  (Entrée pour envoyer, Maj+Entrée pour aller à la ligne)"
          maxLength={MAX_CARACTERES}
          value={texte}
          onChange={(e) => setTexte(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
              e.preventDefault();
              envoyer();
            }
          }}
        />
        <button type="button" className="btn btn-primary" disabled={envoi || (!texte.trim() && fichiers.length === 0)} onClick={envoyer}>
          {envoi ? 'Envoi…' : 'Envoyer'}
        </button>
      </div>
      <div className={`composer-count ${texte.length >= MAX_CARACTERES ? 'full' : ''}`}>{texte.length} / {MAX_CARACTERES}</div>
    </div>
  );
}