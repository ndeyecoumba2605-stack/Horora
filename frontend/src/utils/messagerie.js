import { API_BASE_URL } from '../services/api';

// Limites des pièces jointes (identiques au backend).
export const MAX_FICHIERS = 3;
export const MAX_TAILLE_FICHIER = 5 * 1024 * 1024; // 5 Mo
export const EXTENSIONS_AUTORISEES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'];
export const MAX_CARACTERES = 2000;
export const INTERVALLE_ACTUALISATION = 5000;

// Prévient le menu (AppLayout) qu'il doit recompter les messages non lus.
export const EVENEMENT_NON_LUS = 'kronos:messagerie-non-lus';
export function signalerNonLus() {
  window.dispatchEvent(new Event(EVENEMENT_NON_LUS));
}

export function extension(nom = '') {
  const i = nom.lastIndexOf('.');
  return i >= 0 ? nom.slice(i + 1).toLowerCase() : '';
}

export function tailleLisible(octets) {
  if (octets == null || Number.isNaN(Number(octets))) return '';
  const n = Number(octets);
  if (n < 1024) return `${n} o`;
  if (n < 1024 * 1024) return `${Math.round(n / 1024)} Ko`;
  return `${(n / (1024 * 1024)).toFixed(1).replace('.', ',')} Mo`;
}

/**
 * Contrôle côté navigateur des fichiers choisis.
 * Retourne { acceptes, erreurs } ; `dejaChoisis` = nombre de fichiers déjà en attente.
 */
export function verifierFichiers(fichiers, dejaChoisis = 0) {
  const acceptes = [];
  const erreurs = [];
  for (const f of fichiers) {
    const ext = extension(f.name);
    if (!EXTENSIONS_AUTORISEES.includes(ext)) {
      erreurs.push(`« ${f.name} » : type de fichier interdit (.${ext || '?'}). Types acceptés : ${EXTENSIONS_AUTORISEES.join(', ')}.`);
    } else if (f.size > MAX_TAILLE_FICHIER) {
      erreurs.push(`« ${f.name} » est trop gros (${tailleLisible(f.size)}). Taille maximale : 5 Mo.`);
    } else if (dejaChoisis + acceptes.length >= MAX_FICHIERS) {
      erreurs.push(`« ${f.name} » n’a pas été ajouté : ${MAX_FICHIERS} fichiers au plus par message.`);
    } else {
      acceptes.push(f);
    }
  }
  return { acceptes, erreurs };
}

// Adresse d'un fichier renvoyée par l'API : absolue, /api/... ou relative à l'API.
export function adresseFichier(url, inline = false) {
  if (!url) return null;
  let adresse = url;
  if (url.startsWith('/api/')) {
    adresse = `${new URL(API_BASE_URL).origin}${url}`;
  }
  if (inline) adresse += `${adresse.includes('?') ? '&' : '?'}inline=1`;
  return adresse;
}

export function estImage(fichier) {
  if (fichier?.est_image != null) return Boolean(fichier.est_image);
  const mime = fichier?.mime || fichier?.type_mime || '';
  if (mime) return mime.startsWith('image/');
  return ['jpg', 'jpeg', 'png', 'webp'].includes(extension(fichier?.nom || fichier?.nom_original || ''));
}

export function nomFichier(fichier) {
  return fichier?.nom || fichier?.nom_original || fichier?.name || 'fichier';
}

export function nomAuteur(message) {
  const a = message?.auteur;
  if (a && typeof a === 'object') return a.nom || 'Utilisateur';
  return a || 'Utilisateur';
}

// « 14:05 » aujourd'hui, « 12/12 14:05 » sinon.
export function heureMessage(date) {
  if (!date) return '';
  const d = new Date(date);
  if (Number.isNaN(d.getTime())) return '';
  const heure = d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
  const aujourdHui = new Date();
  if (d.toDateString() === aujourdHui.toDateString()) return heure;
  return `${d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' })} ${heure}`;
}

export function estModifie(message) {
  if (message?.supprime) return false;
  return Boolean(message?.modifie ?? message?.modifie_at ?? message?.edited_at);
}

// Types renvoyés par l'API : RESP_PROF, GROUPE_PROMO, DELEGUE_PROF.
export function estGroupePromotion(conversation) {
  return conversation?.type === 'GROUPE_PROMO';
}

export const dateMessage = (m) => m?.date ?? m?.created_at ?? null;

// Ajoute / remplace des messages par id, en gardant l'ordre croissant des id.
export function fusionnerMessages(actuels, nouveaux = [], modifies = []) {
  const parId = new Map(actuels.map((m) => [m.id, m]));
  for (const m of nouveaux) {
    if (m && m.id != null) parId.set(m.id, m);
  }
  // Un message modifié n'est remplacé que s'il est déjà affiché.
  for (const m of modifies) {
    if (m && parId.has(m.id)) parId.set(m.id, m);
  }
  return [...parId.values()].sort((a, b) => Number(a.id) - Number(b.id));
}