import React, { useState } from 'react';
import api from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import { ErrorState, Loader, PageHeader } from '../../components/ui/States';
import WeekGrid from '../../components/ui/WeekGrid';
import WeekNav from '../../components/ui/WeekNav';
import EventCell from '../../components/ui/EventCell';
import { JOURS, addDays, dayIndex, formatPlage, isSameDay, startOfWeek, weekRange } from '../../utils/dates';
import { cibleLabel, lieuLabel, moduleLabel, typeSeance } from '../../utils/seances';
import { downloadErrorMessage, downloadResponse } from '../../services/download';

export default function EtudiantEmploiDuTemps() {
  const { user } = useAuth();
  const toast = useToast();
  const [weekStart, setWeekStart] = useState(startOfWeek());
  const [vue, setVue] = useState('SEMAINE');
  const [jour, setJour] = useState(Math.min(dayIndex(new Date()), 5));
  const [exportingPdf, setExportingPdf] = useState(false);

  const { data, loading, error, reload } = useApi(
    () => api.get(`/calendrier/etudiants/${user.id}`, { params: weekRange(weekStart) }).then((r) => r.data),
    [user.id, weekStart.getTime()],
  );

  const dateJour = addDays(weekStart, jour);
  const seancesJour = (data || []).filter((s) => isSameDay(s.start, dateJour));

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
      <PageHeader title="Mon emploi du temps" subtitle="Lecture seule • CM (promo complète) et TD/TP de votre groupe.">
        <button type="button" className="btn btn-outline" onClick={telechargerPdf} disabled={exportingPdf}>
          {exportingPdf ? 'Génération…' : 'Télécharger PDF'}
        </button>
        <button type="button" className={`btn ${vue === 'JOUR' ? 'btn-primary' : 'btn-outline'}`} onClick={() => setVue('JOUR')}>Vue Jour</button>
        <button type="button" className={`btn ${vue === 'SEMAINE' ? 'btn-primary' : 'btn-outline'}`} onClick={() => setVue('SEMAINE')}>Grille Semaine</button>
      </PageHeader>

      <WeekNav weekStart={weekStart} onChange={setWeekStart} />

      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}

      {data && vue === 'SEMAINE' && (
        <WeekGrid weekStart={weekStart} items={data} renderItem={(ev) => <EventCell event={ev} />} />
      )}

      {data && vue === 'JOUR' && (
        <div className="card">
          <div className="row" style={{ marginBottom: 12 }}>
            {JOURS.map((j, i) => (
              <button key={j} type="button" className={`btn btn-sm ${i === jour ? 'btn-primary' : 'btn-outline'}`} onClick={() => setJour(i)}>{j}</button>
            ))}
          </div>
          <div className="stack">
            {seancesJour.length === 0 && <p className="page-sub">Aucun cours ce {JOURS[jour].toLowerCase()}.</p>}
            {seancesJour.map((s) => (
              <div key={s.id} style={{ padding: 14, borderRadius: 10, background: 'var(--primary-light)', borderLeft: '4px solid var(--primary)' }}>
                <span className="badge badge-primary">{typeSeance(s)} • {cibleLabel(s)}</span>
                <p style={{ fontWeight: 700, marginTop: 4 }}>{formatPlage(s.start, s.end)} — {moduleLabel(s)}</p>
                <p style={{ fontSize: 12 }}>{lieuLabel(s)}{s.enseignant ? ` • ${s.enseignant.nom}` : ''}</p>
              </div>
            ))}
          </div>
        </div>
      )}
    </>
  );
}