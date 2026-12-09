import React from 'react';
import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { homePathFor } from '../config/roles';
import AccessDeniedPage from '../pages/common/AccessDeniedPage';

function FullPageLoader() {
  return (
    <div className="hz" style={{ minHeight: '100vh', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
      <div className="spinner" />
    </div>
  );
}

// 1) Il faut être connecté : sinon retour à /login.
export function RequireAuth() {
  const { isAuthenticated, loading } = useAuth();
  const location = useLocation();

  if (!isAuthenticated && loading) return <FullPageLoader />;
  if (!isAuthenticated) {
    return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  }
  return <Outlet />;
}

// 2) Il faut avoir l'un des rôles autorisés : sinon écran « Accès refusé ».
//    L'utilisateur n'a de toute façon jamais le lien dans son menu.
export function RequireRole({ roles }) {
  const { user } = useAuth();
  if (!user || !roles.includes(user.role)) {
    return <AccessDeniedPage />;
  }
  return <Outlet />;
}

// 3) "/" renvoie chacun vers l'accueil de SON espace.
export function RoleHomeRedirect() {
  const { user } = useAuth();
  return <Navigate to={homePathFor(user?.role)} replace />;
}

// 4) Déjà connecté ? On ne réaffiche pas la page de connexion.
export function RedirectIfAuthenticated({ children }) {
  const { isAuthenticated, user } = useAuth();
  if (isAuthenticated) return <Navigate to={homePathFor(user?.role)} replace />;
  return children;
}