// Disponibilités d'un enseignant :
// - DISPONIBLE sans dates  = grille type, valable toutes les semaines ;
// - DISPONIBLE avec dates  = valable seulement sur cette période (prioritaire) ;
// - INDISPONIBLE           = absence sur une période (date_debut -> date_fin).
import { toISODate } from './dates';

const jourISO = (v) => (v ? String(v).slice(0, 10) : null);

export function estValideLe(dispo, date) {
  const d = toISODate(date);
  const debut = jourISO(dispo.date_debut);
  const fin = jourISO(dispo.date_fin);
  return (!debut || debut <= d) && (!fin || fin >= d);
}

export function estPonctuelle(dispo) {
  return Boolean(dispo.date_debut);
}

// Disponibilité qui s'applique à une date et un créneau (la ponctuelle passe avant la grille type).
export function dispoPourCreneau(dispos, date, creneau) {
  const jour = ((new Date(date).getDay() + 6) % 7) + 1; // 1 = lundi
  const candidates = (dispos || []).filter(
    (d) =>
      d.nature === 'DISPONIBLE' &&
      Number(d.jour_semaine) === jour &&
      String(d.heure_debut).slice(0, 5) === creneau.debut &&
      estValideLe(d, date),
  );
  return candidates.find(estPonctuelle) || candidates.find((d) => !estPonctuelle(d)) || null;
}

export function indispoPourDate(dispos, date) {
  return (dispos || []).find((d) => d.nature === 'INDISPONIBLE' && estValideLe(d, date)) || null;
}
