import React, { useState } from 'react';
import api, { apiErrorMessage } from '../../../services/api';
import { useToast } from '../../../components/ui/Toast';

const libelleOption = (o) => o.libelle ?? '';
const votesOption = (o) => Number(o.votes ?? 0);

/**
 * Message de type SONDAGE : question, options, barres de résultat,
 * vote (radio ou cases à cocher), retrait du vote et clôture.
 * `onMaj(reponse)` reçoit la réponse de l'API pour mettre le message à jour.
 */
export default function SondageMessage({ message, onMaj }) {
  const toast = useToast();
  const [envoi, setEnvoi] = useState(false);
  const sondage = message.sondage || {};
  const options = sondage.options || [];
  const total = Number(sondage.total_votants ?? 0);
  const mesVotes = (sondage.mes_votes || []).map(Number);
  const multiple = Boolean(sondage.choix_multiple);
  const ferme = Boolean(sondage.ferme);
  const peutVoter = !ferme && !message.supprime;

  async function voter(optionIds) {
    setEnvoi(true);
    try {
      const { data } = await api.post(`/messages/${message.id}/vote`, { option_ids: optionIds });
      onMaj(data);
    } catch (err) {
      toast('Vote impossible', apiErrorMessage(err), 'error');
    } finally {
      setEnvoi(false);
    }
  }

  function choisir(optionId) {
    if (!multiple) {
      if (mesVotes.length === 1 && mesVotes[0] === optionId) return;
      voter([optionId]);
      return;
    }
    voter(mesVotes.includes(optionId) ? mesVotes.filter((id) => id !== optionId) : [...mesVotes, optionId]);
  }

  async function cloturer() {
    if (!window.confirm('Clore ce sondage ? Plus personne ne pourra voter.')) return;
    setEnvoi(true);
    try {
      const { data } = await api.post(`/messages/${message.id}/cloturer`);
      onMaj(data);
      toast('Sondage clos', 'Les résultats sont définitifs.', 'success');
    } catch (err) {
      toast('Clôture impossible', apiErrorMessage(err), 'error');
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <div className="poll">
      <div className="poll-head">
        <span className="badge badge-primary">Sondage</span>
        {multiple && <span className="badge badge-neutral">Choix multiple</span>}
        {ferme ? (
          <span className="badge badge-accent">Clos</span>
        ) : (
          sondage.cloture_at && (
            <span className="badge badge-warning">
              Jusqu’au {new Date(sondage.cloture_at).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' })}
            </span>
          )
        )}
      </div>
      <p className="poll-question">{message.contenu}</p>

      <div className="poll-options">
        {options.map((o) => {
          const votes = votesOption(o);
          const pct = total > 0 ? Math.round((votes / total) * 100) : 0;
          const coche = mesVotes.includes(Number(o.id));
          return (
            <label key={o.id} className={`poll-option ${coche ? 'mine' : ''} ${peutVoter ? '' : 'readonly'}`}>
              <div className="poll-option-line">
                {peutVoter && (
                  <input
                    type={multiple ? 'checkbox' : 'radio'}
                    name={`sondage-${message.id}`}
                    checked={coche}
                    disabled={envoi}
                    onChange={() => choisir(Number(o.id))}
                  />
                )}
                <span className="poll-option-label">{libelleOption(o)}</span>
                <span className="poll-option-count">{votes} · {pct} %</span>
              </div>
              <div className="progress-track"><div className="progress-fill" style={{ width: `${pct}%` }} /></div>
            </label>
          );
        })}
      </div>

      <div className="poll-foot">
        <span>{total} votant{total > 1 ? 's' : ''}</span>
        <div className="row">
          {peutVoter && mesVotes.length > 0 && (
            <button type="button" className="btn btn-outline btn-sm" disabled={envoi} onClick={() => voter([])}>
              Retirer mon vote
            </button>
          )}
          {!ferme && sondage.peut_cloturer && (
            <button type="button" className="btn btn-danger-soft btn-sm" disabled={envoi} onClick={cloturer}>
              Clore le sondage
            </button>
          )}
        </div>
      </div>
    </div>
  );
}