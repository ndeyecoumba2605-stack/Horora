import React, { useState } from 'react';
import api from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import { ErrorState, Loader, PageHeader } from '../../components/ui/States';
import WeekGrid from '../../components/ui/WeekGrid';
import WeekNav from '../../components/ui/WeekNav';
import EventCell from '../../components/ui/EventCell';
import { startOfWeek, weekRange } from '../../utils/dates';
import { downloadErrorMessage, downloadResponse } from '../../services/download';

export default function EnseignantEmploiDuTemps() {
  const { user } = useAuth();
  const toast = useToast();
  const [weekStart, setWeekStart] = useState(startOfWeek());
  const [exportingPdf, setExportingPdf] = useState(false);
  const { data, loading, error, reload } = useApi(
    () => api.get(`/calendrier/enseignants/${user.id}`, { params: weekRange(weekStart) }).then((r) => r.data),
    [user.id, weekStart.getTime()],
  );

  async function telechargerPdf() {
    setExportingPdf(true);
    try {
      const response = await api.get('/exports/emplois-du-temps/pdf', {
        params: weekRange(weekStart),
        responseType: 'blob',
      });
      downloadResponse(response, 'HORORA_Emploi_du_temps.pdf');
      toast('Téléchargement prêt', 'Votre emploi du temps a été exporté en PDF.', 'success');
    } catch (err) {
      toast('Export PDF impossible', await downloadErrorMessage(err, 'Le téléchargement a échoué.'), 'error');
    } finally {
      setExportingPdf(false);
    }
  }

  return (
    <>
      <PageHeader
        title="Mon emploi du temps personnel"
        subtitle="Modalité (Présentiel avec salle / En ligne sans salle) et public (Promo complète ou Groupe)."
      >
        <button type="button" className="btn btn-outline" onClick={telechargerPdf} disabled={exportingPdf}>
          {exportingPdf ? 'Génération…' : 'Télécharger PDF'}
        </button>
      </PageHeader>
      <WeekNav weekStart={weekStart} onChange={setWeekStart} />
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && <WeekGrid weekStart={weekStart} items={data} renderItem={(ev) => <EventCell event={ev} />} />}
    </>
  );
}