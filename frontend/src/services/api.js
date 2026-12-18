import axios from 'axios';

export const API_BASE_URL = import.meta.env.VITE_API_URL || 'http://localhost:8000/api/v1';
const TOKEN_KEY = 'kronos_token';
const USER_KEY = 'kronos_user';

const api = axios.create({
  baseURL: API_BASE_URL,
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
  },
});

// Ajoute automatiquement le jeton Sanctum à chaque requête.
api.interceptors.request.use((config) => {
  const token = sessionStorage.getItem(TOKEN_KEY);
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  // Envoi de fichiers : on retire le Content-Type JSON par défaut pour que le
  // navigateur fixe lui-même multipart/form-data avec la bonne frontière.
  if (typeof FormData !== 'undefined' && config.data instanceof FormData) {
    config.headers.delete?.('Content-Type');
    delete config.headers['Content-Type'];
  }
  return config;
});

// Session expirée : on nettoie et on renvoie vers la connexion.
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      sessionStorage.removeItem(TOKEN_KEY);
      sessionStorage.removeItem(USER_KEY);
      if (window.location.pathname !== '/login') {
        window.location.assign('/login');
      }
    }
    return Promise.reject(error);
  },
);

// Transforme une erreur de l'API Laravel en message lisible.
export function apiErrorMessage(error, fallback = 'Une erreur est survenue.') {
  const status = error?.response?.status;
  // Serveur injoignable ou erreur 500 : jamais de détail technique à l'écran.
  if (!error?.response || status >= 500) {
    return 'Service momentanément indisponible. Réessayez plus tard.';
  }
  const data = error.response.data;
  if (!data) return fallback;
  if (Array.isArray(data.conflits) && data.conflits.length) {
    return data.conflits.map((c) => c.message).join(' ');
  }
  const erreurs = data.erreurs || data.errors;
  if (erreurs && typeof erreurs === 'object') {
    const first = Object.values(erreurs).flat()[0];
    if (first) return first;
  }
  return data.message || fallback;
}

// Certaines routes renvoient { data: [...] } (pagination), d'autres un tableau.
export function asList(payload) {
  if (Array.isArray(payload)) return payload;
  if (Array.isArray(payload?.data)) return payload.data;
  return [];
}

export default api;