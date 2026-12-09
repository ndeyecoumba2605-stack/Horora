import React from 'react';
import { useAuth } from '../../context/AuthContext';
import { roleLabel } from '../../config/roles';

export default function ProfilPage() {
  const { user } = useAuth();
  const lignes = [
    ['Nom', [user?.prenom, user?.nom].filter(Boolean).join(' ')],
    ['E-mail', user?.email],
    ['Rôle', roleLabel(user?.role)],
    ['Matricule', user?.matricule],
    ['Statut du compte', user?.actif === false ? 'Désactivé' : 'Actif'],
  ].filter(([, v]) => v);

  return (
    <div className="card" style={{ maxWidth: 640 }}>
      <h1>Mon profil</h1>
      <p className="page-sub" style={{ marginTop: 2 }}>Informations de votre compte HORORA.</p>
      <div className="stack" style={{ marginTop: 18 }}>
        {lignes.map(([label, value]) => (
          <div key={label} className="item-box">
            <span style={{ fontSize: 12, fontWeight: 600, color: 'var(--muted)' }}>{label}</span>
            <strong style={{ fontSize: 13 }}>{value}</strong>
          </div>
        ))}
      </div>
      {user?.est_chef_departement && <span className="badge badge-warning" style={{ marginTop: 12 }}>Chef de département</span>}
    </div>
  );
}