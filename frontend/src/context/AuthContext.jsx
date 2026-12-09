import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';

const API_BASE_URL = import.meta.env.VITE_API_URL || 'http://localhost:8000/api/v1';
const TOKEN_KEY = 'horora_token';
const USER_KEY = 'horora_user';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [token, setToken] = useState(() => sessionStorage.getItem(TOKEN_KEY));
  const [user, setUser] = useState(() => {
    const saved = sessionStorage.getItem(USER_KEY);
    return saved ? JSON.parse(saved) : null;
  });
  const [loading, setLoading] = useState(true);

  const clearSession = useCallback(() => {
    sessionStorage.removeItem(TOKEN_KEY);
    sessionStorage.removeItem(USER_KEY);
    setToken(null);
    setUser(null);
  }, []);

  useEffect(() => {
    let active = true;

    async function fetchMe() {
      const savedToken = sessionStorage.getItem(TOKEN_KEY);
      if (!savedToken) {
        if (active) setLoading(false);
        return;
      }

      try {
        const response = await fetch(`${API_BASE_URL}/auth/me`, {
          method: 'GET',
          headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${savedToken}`,
          },
        });

        if (!response.ok) {
          if (response.status === 401 && active) {
            clearSession();
          }
          return;
        }

        const data = await response.json().catch(() => ({}));
        const currentUser = data.user || data.data || data;

        if (active && currentUser) {
          sessionStorage.setItem(USER_KEY, JSON.stringify(currentUser));
          setUser(currentUser);
          setToken(savedToken);
        }
      } catch {
        // Garde la session locale en cas d'erreur réseau temporaire
      } finally {
        if (active) setLoading(false);
      }
    }

    fetchMe();

    return () => {
      active = false;
    };
  }, [clearSession]);

  const login = useCallback(async ({ email, motDePasse }) => {
    const response = await fetch(`${API_BASE_URL}/auth/login`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify({
        email,
        mot_de_passe: motDePasse,
      }),
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
      const error = new Error(data.message || 'Échec de la connexion.');
      error.status = response.status;
      error.errors = data.errors || null;
      throw error;
    }

    const receivedToken = data.token || data.access_token;
    const receivedUser = data.user || data.data;

    if (receivedToken) {
      sessionStorage.setItem(TOKEN_KEY, receivedToken);
      setToken(receivedToken);
    }

    if (receivedUser) {
      sessionStorage.setItem(USER_KEY, JSON.stringify(receivedUser));
      setUser(receivedUser);
    }

    return receivedUser;
  }, []);

  const logout = useCallback(async () => {
    const currentToken = token || sessionStorage.getItem(TOKEN_KEY);

    if (currentToken) {
      try {
        await fetch(`${API_BASE_URL}/auth/logout`, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${currentToken}`,
          },
        });
      } catch {
        // On nettoie la session locale même si la requête réseau échoue
      }
    }

    clearSession();
  }, [token, clearSession]);

  return (
    <AuthContext.Provider
      value={{
        user,
        token,
        loading,
        isAuthenticated: Boolean(token && user),
        login,
        logout,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  return useContext(AuthContext);
}