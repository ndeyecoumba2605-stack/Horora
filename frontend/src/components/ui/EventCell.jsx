import React from 'react';
import LienVisio from './LienVisio';
import { cibleLabel, isPromoComplete, lieuLabel, moduleLabel, typeSeance } from '../../utils/seances';

// Case d'emploi du temps (vue étudiant / enseignant), même rendu que les maquettes.
export default function EventCell({ event, showEnseignant = false }) {
  const online = Boolean(event.enLigne);
  const cancelled = event.statut === 'ANNULEE';
  return (
    <div className={`ev ${online ? 'online' : ''} ${cancelled ? 'cancelled' : ''}`}>
      <div className="ev-head">
        <strong style={{ color: 'var(--primary)' }}>{typeSeance(event) || 'Séance'}</strong>
        <span style={{ fontSize: 10, fontWeight: 700 }}>{isPromoComplete(event) ? 'PROMO' : 'GRP'}</span>
      </div>
      <div className="ev-title">{moduleLabel(event)}</div>
      <div className="ev-sub">{cibleLabel(event)}</div>
      {showEnseignant && event.enseignant && <div className="ev-sub">{event.enseignant.nom}</div>}
      <div className="ev-sub" style={{ fontWeight: 600, color: online ? 'var(--success)' : 'var(--ink)' }}>
        {lieuLabel(event)}
      </div>
      {online && !cancelled && <LienVisio lien={event.lienVisio} compact />}
      {cancelled && <span className="badge badge-accent" style={{ marginTop: 4 }}>Annulée</span>}
    </div>
  );
}