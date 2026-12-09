import React, { useState } from 'react';
import api from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { ErrorState, Loader, PageHeader } from '../../components/ui/States';
import WeekGrid from '../../components/ui/WeekGrid';
import WeekNav from '../../components/ui/WeekNav';
import EventCell from '../../components/ui/EventCell';
import { startOfWeek, weekRange } from '../../utils/dates';

export default function EnseignantEmploiDuTemps() {
  const { user } = useAuth();
  const [weekStart, setWeekStart] = useState(startOfWeek());
  const { data, loading, error, reload } = useApi(
    () => api.get(`/calendrier/enseignants/${user.id}`, { params: weekRange(weekStart) }).then((r) => r.data),
    [user.id, weekStart.getTime()],
  );

  return (
    <>
      <PageHeader
        title="Mon emploi du temps personnel"
        subtitle="Modalité (Présentiel avec salle / En ligne sans salle) et public (Promo complète ou Groupe)."
      />
      <WeekNav weekStart={weekStart} onChange={setWeekStart} />
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && <WeekGrid weekStart={weekStart} items={data} renderItem={(ev) => <EventCell event={ev} />} />}
    </>
  );
}