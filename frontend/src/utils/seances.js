// Outils pour les événements renvoyés par /calendrier/* (SeancePayload::evenement).

export function typeSeance(event) {
  if (event?.type_seance) return event.type_seance;
  const match = /\((CM|TD|TP)\)\s*$/.exec(event?.title || '');
  return match ? match[1] : null;
}

export function moduleLabel(event) {
  if (event?.module?.intitule) return event.module.intitule;
  return (event?.title || 'Séance').replace(/\s*\((CM|TD|TP)\)\s*$/, '');
}

export function lieuLabel(event) {
  if (event?.enLigne || event?.en_ligne) return 'En ligne (sans salle)';
  if (event?.salle?.numero) {
    const type = event.salle.type === 'LABO' ? 'Laboratoire' : event.salle.type === 'AMPHI' ? 'Amphithéâtre' : 'Salle';
    return `${type} ${event.salle.numero}`;
  }
  return 'Salle à définir';
}

export function cibleLabel(event) {
  if (Array.isArray(event?.groupes) && event.groupes.length) {
    return event.groupes.map((g) => g.nom).join(', ');
  }
  return 'Promo complète';
}

export function isPromoComplete(event) {
  return !(Array.isArray(event?.groupes) && event.groupes.length);
}

export function statutBadge(statut) {
  switch (statut) {
    case 'CONFIRMEE':
      return { label: 'Prévue', className: 'badge-success' };
    case 'ANNULEE':
      return { label: 'Annulée', className: 'badge-accent' };
    case 'EN_ATTENTE':
      return { label: 'En attente', className: 'badge-warning' };
    default:
      return { label: statut || '—', className: 'badge-neutral' };
  }
}

export function demandeStatutBadge(statut) {
  switch (statut) {
    case 'ACCEPTEE':
      return 'badge-success';
    case 'REFUSEE':
      return 'badge-accent';
    default:
      return 'badge-warning';
  }
}

export function demandeTypeLabel(type) {
  return type === 'ANNULATION' ? 'Annulation' : type === 'CHANGEMENT' ? 'Changement de créneau' : type;
}