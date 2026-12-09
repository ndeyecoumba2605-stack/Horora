// Jours et créneaux affichés dans les grilles (identiques aux maquettes).
export const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];

export const CRENEAUX = [
  { label: '08:00 - 10:00', debut: '08:00', fin: '10:00' },
  { label: '10:00 - 12:00', debut: '10:00', fin: '12:00' },
  { label: '14:00 - 16:00', debut: '14:00', fin: '16:00' },
  { label: '16:00 - 18:00', debut: '16:00', fin: '18:00' },
];

const pad = (n) => String(n).padStart(2, '0');

export function startOfWeek(date = new Date()) {
  const d = new Date(date);
  d.setHours(0, 0, 0, 0);
  const diff = (d.getDay() + 6) % 7; // lundi = 0
  d.setDate(d.getDate() - diff);
  return d;
}

export function addDays(date, days) {
  const d = new Date(date);
  d.setDate(d.getDate() + days);
  return d;
}

// AAAA-MM-JJ en heure locale (pour les champs date et les filtres API).
export function toISODate(date) {
  const d = new Date(date);
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

// Date + "HH:MM" -> objet Date local.
export function atTime(date, hhmm) {
  const [h, m] = hhmm.split(':').map(Number);
  const d = new Date(date);
  d.setHours(h, m, 0, 0);
  return d;
}

// Plage lundi 00:00 -> dimanche 00:00 au format ISO pour l'API.
export function weekRange(weekStart) {
  const debut = startOfWeek(weekStart);
  const fin = addDays(debut, 7);
  return { debut: debut.toISOString(), fin: fin.toISOString() };
}

export function dayIndex(date) {
  return (new Date(date).getDay() + 6) % 7;
}

// Retourne l'index du créneau qui contient l'heure de début (ou le plus proche).
export function creneauIndex(date) {
  const d = new Date(date);
  const minutes = d.getHours() * 60 + d.getMinutes();
  const toMin = (hhmm) => {
    const [h, m] = hhmm.split(':').map(Number);
    return h * 60 + m;
  };
  const exact = CRENEAUX.findIndex((c) => minutes >= toMin(c.debut) && minutes < toMin(c.fin));
  if (exact !== -1) return exact;
  let best = 0;
  let bestDiff = Infinity;
  CRENEAUX.forEach((c, i) => {
    const diff = Math.abs(minutes - toMin(c.debut));
    if (diff < bestDiff) {
      best = i;
      bestDiff = diff;
    }
  });
  return best;
}

export function formatDate(date) {
  if (!date) return '—';
  return new Date(date).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

export function formatDayShort(date) {
  return new Date(date).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' });
}

export function formatHeure(date) {
  if (!date) return '';
  return new Date(date).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
}

export function formatPlage(debut, fin) {
  return `${formatHeure(debut)} - ${formatHeure(fin)}`;
}

export function formatDateHeure(date) {
  if (!date) return '—';
  return `${formatDate(date)} ${formatHeure(date)}`;
}

export function jourLabel(date) {
  return JOURS[dayIndex(date)] || new Date(date).toLocaleDateString('fr-FR', { weekday: 'long' });
}

export function isSameDay(a, b) {
  return toISODate(a) === toISODate(b);
}

// "2027-01-11" ou "2027-01-11T00:00:00Z" -> objet Date local du lundi.
export function lundiDepuis(valeur) {
  if (!valeur) return null;
  const [a, m, j] = String(valeur).slice(0, 10).split('-').map(Number);
  return new Date(a, m - 1, j);
}

export function libelleSemaine(lundi) {
  if (!lundi) return '';
  return `Semaine du ${formatDate(lundi)} au ${formatDate(addDays(lundi, 5))}`;
}
