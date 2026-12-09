import React from 'react';

function VolumeBlock({ label, hint, total, restant }) {
  if (!total) return null;
  const programme = Math.max(0, total - (restant ?? total));
  const pct = Math.min(100, Math.round((programme / total) * 100));
  const full = programme >= total;
  return (
    <div className="vol-box">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', fontSize: 12, marginBottom: 6, gap: 8 }}>
        <span style={{ fontWeight: 700 }}>
          Volume {label} <span style={{ fontWeight: 500, color: 'var(--muted)' }}>({hint})</span>
        </span>
        <strong style={{ color: full ? 'var(--accent)' : 'var(--primary)' }}>{programme} h / {total} h</strong>
      </div>
      <div className="progress-track"><div className={`progress-fill ${full ? 'full' : ''}`} style={{ width: `${pct}%` }} /></div>
      <div style={{ fontSize: 11, color: '#475569', marginTop: 6 }}>
        Restant à planifier : <strong>{Math.max(0, restant ?? total)} h</strong>
      </div>
      {full && <p style={{ fontSize: 11, fontWeight: 600, color: 'var(--accent)', marginTop: 4 }}>Volume horaire {label} atteint.</p>}
    </div>
  );
}

// Carte module avec volumes CM / TD / TP séparés (données de ModulePayload).
export default function ModuleVolumeCard({ module, badge }) {
  const r = module.heures_restantes || {};
  const total = (module.volume_cm || 0) + (module.volume_td || 0) + (module.volume_tp || 0);
  return (
    <div className="card" style={{ padding: 16, display: 'flex', flexDirection: 'column', gap: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 8 }}>
        <div>
          {badge && <span className="badge badge-primary">{badge}</span>}
          <h3 style={{ fontSize: 15, fontWeight: 700, marginTop: 4 }}>{module.intitule}</h3>
          <p style={{ fontSize: 12, color: 'var(--muted)' }}>Durée d’une séance : <strong>{module.duree_seance} h</strong></p>
        </div>
        <span className="badge badge-neutral">Total : {total} h</span>
      </div>
      <VolumeBlock label="CM" hint="Promo complète" total={module.volume_cm} restant={r.cm} />
      <VolumeBlock label="TD" hint="Promo / groupes" total={module.volume_td} restant={r.td} />
      <VolumeBlock label="TP" hint="Par groupe • labo" total={module.volume_tp} restant={r.tp} />
    </div>
  );
}