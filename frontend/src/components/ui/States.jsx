import React from 'react';
import { apiErrorMessage } from '../../services/api';

export function Loader({ label = 'Chargement…' }) {
  return (
    <div className="card state-card">
      <div className="spinner" />
      <p className="page-sub" style={{ marginTop: 12 }}>{label}</p>
    </div>
  );
}

export function ErrorState({ error, onRetry }) {
  const status = error?.response?.status;
  return (
    <div className="card state-card">
      <span className="badge badge-accent">{status ? `Erreur ${status}` : 'Erreur'}</span>
      <h2 style={{ fontSize: 20, marginTop: 10 }}>Chargement impossible</h2>
      <p className="page-sub" style={{ marginTop: 6 }}>{apiErrorMessage(error, 'Le serveur ne répond pas.')}</p>
      {onRetry && (
        <button type="button" className="btn btn-primary" style={{ marginTop: 18 }} onClick={onRetry}>
          Réessayer
        </button>
      )}
    </div>
  );
}

export function EmptyState({ title = 'Aucune donnée', message, action }) {
  return (
    <div className="card state-card">
      <span className="badge badge-primary">État vide</span>
      <h2 style={{ fontSize: 20, marginTop: 10 }}>{title}</h2>
      {message && <p className="page-sub" style={{ marginTop: 6 }}>{message}</p>}
      {action && <div style={{ marginTop: 18 }}>{action}</div>}
    </div>
  );
}

export function PageHeader({ title, subtitle, children }) {
  return (
    <div className="row-between">
      <div>
        <h1>{title}</h1>
        {subtitle && <p className="page-sub">{subtitle}</p>}
      </div>
      {children && <div className="row">{children}</div>}
    </div>
  );
}

export function StatCard({ label, value, color }) {
  return (
    <div className="card">
      <p className="stat-label">{label}</p>
      <p className="font-heading stat-value" style={color ? { color } : undefined}>{value}</p>
    </div>
  );
}