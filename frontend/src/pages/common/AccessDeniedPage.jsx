import React from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../../context/AuthContext';
import { homePathFor, roleLabel } from '../../config/roles';

export default function AccessDeniedPage() {
  const { user } = useAuth();
  return (
    <div className="card state-card">
      <span className="badge badge-accent">Erreur 403 • Route protégée</span>
      <h2 style={{ fontSize: 20, marginTop: 10 }}>Accès refusé</h2>
      <p className="page-sub" style={{ marginTop: 6 }}>
        Votre rôle actuel (<strong>{roleLabel(user?.role)}</strong>) n’est pas autorisé à consulter cet écran.
      </p>
      <Link to={homePathFor(user?.role)} className="btn btn-primary" style={{ marginTop: 18 }}>
        Retour à mon accueil
      </Link>
    </div>
  );
}