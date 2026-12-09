import React from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../../context/AuthContext';
import { homePathFor } from '../../config/roles';

export default function NotFoundPage() {
  const { user } = useAuth();
  return (
    <div className="card state-card">
      <span className="badge badge-neutral">Erreur 404</span>
      <h2 style={{ fontSize: 20, marginTop: 10 }}>Page introuvable</h2>
      <p className="page-sub" style={{ marginTop: 6 }}>Cette adresse n’existe pas dans HORORA.</p>
      <Link to={homePathFor(user?.role)} className="btn btn-primary" style={{ marginTop: 18 }}>Retour à mon accueil</Link>
    </div>
  );
}