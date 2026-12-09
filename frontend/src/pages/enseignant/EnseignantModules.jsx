import React from 'react';
import api, { asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import ModuleVolumeCard from '../../components/ui/ModuleVolumeCard';

// Retrouve les modules de l'enseignant à partir des emplois du temps publiés.
async function chargerMesModules(userId) {
  const { data: edts } = await api.get('/emplois-du-temps');
  const details = await Promise.all(asList(edts).map((e) => api.get(`/emplois-du-temps/${e.id}`).then((r) => r.data)));

  const paires = new Map(); // "filiere|promotion" -> Set(module_id)
  details.forEach((edt) => {
    (edt.seances || [])
      .filter((s) => Number(s.enseignant_id) === Number(userId))
      .forEach((s) => {
        const key = `${edt.filiere_id}|${s.promotion_id}`;
        if (!paires.has(key)) paires.set(key, new Set());
        paires.get(key).add(Number(s.module_id));
      });
  });

  const resultats = await Promise.all(
    [...paires.entries()].map(async ([key, ids]) => {
      const [filiereId, promotionId] = key.split('|');
      const { data } = await api.get(`/filieres/${filiereId}/modules`, { params: { promotion_id: promotionId } });
      return asList(data).filter((m) => ids.has(Number(m.id))).map((m) => ({ ...m, _key: `${key}|${m.id}`, _promotion: promotionId }));
    }),
  );
  return resultats.flat();
}

export default function EnseignantModules() {
  const { user } = useAuth();
  const { data, loading, error, reload } = useApi(() => chargerMesModules(user.id), [user.id]);

  return (
    <>
      <PageHeader title="Mes modules — Volumes horaires CM, TD et TP" subtitle="Suivi séparé des heures planifiées et restantes par type de séance." />
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !data.length && <EmptyState title="Aucun module" message="Aucune séance publiée ne vous est encore attribuée." />}
      {data && data.length > 0 && (
        <div className="grid-2">
          {data.map((m) => <ModuleVolumeCard key={m._key} module={m} badge={`Promotion n° ${m._promotion}`} />)}
        </div>
      )}
    </>
  );
}