import React, { useState } from 'react';
import api, { apiErrorMessage } from '../../../services/api';
import Modal from '../../../components/ui/Modal';

const MIN_OPTIONS = 2;
const MAX_OPTIONS = 8;

// Champ datetime-local (heure locale) -> ISO 8601 avec fuseau, compris par Laravel.
const versDateApi = (v) => (v ? new Date(v).toISOString() : null);

/**
 * POST /conversations/{id}/sondages
 * { question, options: [..], choix_multiple, cloture_at }
 */
export default function NouveauSondageModal({ open, conversationId, onClose, onCree }) {
  const [question, setQuestion] = useState('');
  const [options, setOptions] = useState(['', '']);
  const [multiple, setMultiple] = useState(false);
  const [cloture, setCloture] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState('');

  function reinitialiser() {
    setQuestion('');
    setOptions(['', '']);
    setMultiple(false);
    setCloture('');
    setErreur('');
  }

  function fermer() {
    reinitialiser();
    onClose();
  }

  const remplies = options.map((o) => o.trim()).filter(Boolean);
  const doublons = new Set(remplies.map((o) => o.toLowerCase())).size !== remplies.length;
  const valide = question.trim() && remplies.length >= MIN_OPTIONS && remplies.length <= MAX_OPTIONS && !doublons;

  async function envoyer(e) {
    e.preventDefault();
    if (!valide) return;
    if (cloture && new Date(cloture) <= new Date()) {
      setErreur('La date limite doit être dans le futur.');
      return;
    }
    setEnvoi(true);
    setErreur('');
    try {
      const { data } = await api.post(`/conversations/${conversationId}/sondages`, {
        question: question.trim(),
        options: remplies,
        choix_multiple: multiple,
        cloture_at: versDateApi(cloture),
      });
      reinitialiser();
      onCree(data);
    } catch (err) {
      setErreur(apiErrorMessage(err, 'Le sondage n’a pas pu être créé.'));
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <Modal open={open} onClose={fermer} title="Créer un sondage" subtitle="Les étudiants du groupe pourront voter." width={520}>
      <form className="form" onSubmit={envoyer}>
        <div>
          <label className="label" htmlFor="sondage-question">Question</label>
          <input id="sondage-question" className="input" maxLength={300} value={question} onChange={(e) => setQuestion(e.target.value)} placeholder="Ex. : Quel créneau pour le rattrapage ?" required />
        </div>

        <div>
          <label className="label">Options ({MIN_OPTIONS} à {MAX_OPTIONS})</label>
          <div className="stack">
            {options.map((o, i) => (
              <div key={i} className="row" style={{ flexWrap: 'nowrap' }}>
                <input
                  className="input"
                  maxLength={120}
                  value={o}
                  placeholder={`Option ${i + 1}`}
                  onChange={(e) => setOptions((l) => l.map((x, j) => (j === i ? e.target.value : x)))}
                />
                <button
                  type="button"
                  className="btn btn-outline btn-sm"
                  disabled={options.length <= MIN_OPTIONS}
                  onClick={() => setOptions((l) => l.filter((_, j) => j !== i))}
                  aria-label={`Retirer l’option ${i + 1}`}
                >
                  ✕
                </button>
              </div>
            ))}
          </div>
          <button
            type="button"
            className="btn btn-soft btn-sm"
            style={{ marginTop: 8 }}
            disabled={options.length >= MAX_OPTIONS}
            onClick={() => setOptions((l) => [...l, ''])}
          >
            + Ajouter une option
          </button>
          {doublons && <p className="field-hint error">Deux options sont identiques.</p>}
        </div>

        <label className="row" style={{ fontSize: 13 }}>
          <input type="checkbox" checked={multiple} onChange={(e) => setMultiple(e.target.checked)} /> Choix multiple
        </label>

        <div>
          <label className="label" htmlFor="sondage-cloture">Date limite (facultative)</label>
          <input id="sondage-cloture" type="datetime-local" className="input" value={cloture} onChange={(e) => setCloture(e.target.value)} />
        </div>

        {erreur && <div className="alert alert-error">{erreur}</div>}

        <div className="form-actions">
          <button type="button" className="btn btn-outline" onClick={fermer}>Annuler</button>
          <button type="submit" className="btn btn-primary" disabled={!valide || envoi}>{envoi ? 'Envoi…' : 'Publier le sondage'}</button>
        </div>
      </form>
    </Modal>
  );
}