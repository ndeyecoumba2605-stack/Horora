import React, { useState } from 'react';
import api from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { CRENEAUX, atTime, toISODate } from '../../utils/dates';
import { TYPE_SALLE } from '../etudiant/EtudiantSalles';

// Salles libres sur un créneau (GET /salles/libres) — Responsable & Administration.
export default function SallesLibresPage() {
  const [date, setDate] = useState(toISODate(new Date()));
  const [creneau, setCreneau] = useState(CRENEAUX[1].label);
  const [type, setType] = useState('');
  const cr = CRENEAUX.find((c) => c.label === creneau);

  const { data, loading, error, reload } = useApi(
    () =>
      api
        .get('/salles/libres', {
          params: {
            debut: atTime(date, cr.debut).toISOString(),
            fin: atTime(date, cr.fin).toISOString(),
            ...(type ? { type } : {}),
          },
        })
        .then((r) => r.data),
    [date, creneau, type],
  );

  return (
    <>
      <PageHeader title="Salles & disponibilité par créneau" subtitle="Les cours programmés « En ligne » ne réservent aucune salle physique.">
        <input className="input select-auto" type="date" value={date} onChange={(e) => setDate(e.target.value)} />
        <select className="select select-auto" value={creneau} onChange={(e) => setCreneau(e.target.value)}>
          {CRENEAUX.map((c) => <option key={c.label} value={c.label}>{c.label}</option>)}
        </select>
        <select className="select select-auto" value={type} onChange={(e) => setType(e.target.value)}>
          <option value="">Tous types</option>
          <option value="SALLE">Salles TD / Cours</option>
          <option value="AMPHI">Amphithéâtres</option>
          <option value="LABO">Laboratoires</option>
        </select>
      </PageHeader>
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !data.length && <EmptyState title="Aucune salle libre" message="Toutes les salles sont occupées sur ce créneau." />}
      {data && data.length > 0 && (
        <div className="grid-3">
          {data.map((s) => (
            <div key={s.id} className="card">
              <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                <strong>{s.numero}</strong>
                <span className="badge badge-success">Disponible</span>
              </div>
              <p style={{ fontSize: 12, color: 'var(--muted)', marginTop: 4 }}>
                {s.batiment || 'Bâtiment —'} • Étage {s.etage ?? '—'} • <strong>{s.capacite} places</strong>
              </p>
              <p style={{ fontSize: 11.5, color: 'var(--primary)', marginTop: 6 }}>
                {TYPE_SALLE[s.type] || s.type}
                {Array.isArray(s.equipements) && s.equipements.length > 0 && ` — ${s.equipements.map((e) => e.libelle || e.nom).filter(Boolean).join(', ')}`}
              </p>
            </div>
          ))}
        </div>
      )}
    </>
  );
}