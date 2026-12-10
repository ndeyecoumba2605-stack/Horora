import React, { useEffect, useState } from 'react';
import api, { apiErrorMessage } from '../../services/api';
import { useToast } from './Toast';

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
export default function ModuleVolumeCard({ module, badge, editable = false, onSaved }) {
  const toast = useToast();
  const [volumes, setVolumes] = useState({});
  const r = module.heures_restantes || {};
  const total = (module.volume_cm || 0) + (module.volume_td || 0) + (module.volume_tp || 0);

  useEffect(() => {
    setVolumes(Object.fromEntries((module.volumes_par_groupe || []).map((group) => [
      group.groupe_id,
      {
        volume_cm: group.volume_cm_prevu,
        volume_td: group.volume_td_prevu,
        volume_tp: group.volume_tp_prevu,
      },
    ])));
  }, [module.volumes_par_groupe]);

  async function enregistrerVolumes(event, groupId) {
    event.preventDefault();
    try {
      await api.patch(`/modules/${module.id}/groupes/${groupId}/volumes`, volumes[groupId]);
      const group = (module.volumes_par_groupe || []).find((item) => item.groupe_id === groupId);
      toast('Volumes mis à jour', group?.groupe_nom || `Groupe ${groupId}`, 'success');
      onSaved?.();
    } catch (error) {
      toast('Erreur', apiErrorMessage(error), 'error');
    }
  }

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
      <VolumeBlock label="CM" hint="Par groupe" total={module.volume_cm} restant={r.cm} />
      <VolumeBlock label="TD" hint="Par groupe" total={module.volume_td} restant={r.td} />
      <VolumeBlock label="TP" hint="Par groupe" total={module.volume_tp} restant={r.tp} />
      {(module.volumes_par_groupe || []).map((group) => {
        const draft = volumes[group.groupe_id] || {};
        return (
          <section key={group.groupe_id} className="card" style={{ padding: 12 }}>
            <h4 style={{ fontSize: 13, marginBottom: 8 }}>
              {group.groupe_nom} <span style={{ color: 'var(--muted)', fontWeight: 500 }}>({group.effectif} étudiants)</span>
            </h4>
            <p style={{ fontSize: 11, color: 'var(--muted)', marginBottom: 8 }}>
              CM {group.volume_cm_programme} h programmées · {group.volume_cm_restant} h restantes
              {' | '}TD {group.volume_td_programme} h programmées · {group.volume_td_restant} h restantes
              {' | '}TP {group.volume_tp_programme} h programmées · {group.volume_tp_restant} h restantes
            </p>
            {editable && (
              <form className="form" onSubmit={(event) => enregistrerVolumes(event, group.groupe_id)}>
                <div className="grid-3">
                  {['cm', 'td', 'tp'].map((type) => (
                    <label key={type} className="label">
                      Volume {type.toUpperCase()} (h)
                      <input
                        className="input"
                        type="number"
                        min="0"
                        required
                        value={draft[`volume_${type}`] ?? 0}
                        onChange={(event) => setVolumes((current) => ({
                          ...current,
                          [group.groupe_id]: {
                            ...current[group.groupe_id],
                            [`volume_${type}`]: Number(event.target.value),
                          },
                        }))}
                      />
                    </label>
                  ))}
                </div>
                <button type="submit" className="btn btn-sm btn-outline">Enregistrer les volumes</button>
              </form>
            )}
          </section>
        );
      })}
    </div>
  );
}