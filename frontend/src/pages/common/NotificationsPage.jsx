import React from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { formatDateHeure } from '../../utils/dates';

export default function NotificationsPage() {
  const toast = useToast();
  const { data, loading, error, reload } = useApi(() => api.get('/notifications').then((r) => asList(r.data)));

  async function marquerLue(n) {
    if (n.lue) return;
    try {
      await api.post(`/notifications/${n.id}/lue`, { lue: true });
      reload();
    } catch (e) {
      toast('Erreur', apiErrorMessage(e), 'error');
    }
  }

  async function toutMarquer() {
    const nonLues = (data || []).filter((n) => !n.lue);
    await Promise.allSettled(nonLues.map((n) => api.post(`/notifications/${n.id}/lue`, { lue: true })));
    reload();
  }

  return (
    <>
      <PageHeader title="Centre de notifications" subtitle="Publications d’emplois du temps, demandes et alertes.">
        <button type="button" className="btn btn-primary" onClick={toutMarquer} disabled={!data?.some((n) => !n.lue)}>
          Tout marquer comme lu
        </button>
      </PageHeader>
      {loading && <Loader />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && !data.length && <EmptyState title="Aucune notification" message="Vous êtes à jour." />}
      {data && data.length > 0 && (
        <div className="card card-flush">
          {data.map((n) => (
            <div
              key={n.id}
              onClick={() => marquerLue(n)}
              className="list-row"
              style={{ background: n.lue ? '#fff' : 'rgba(227, 241, 248, 0.45)', cursor: n.lue ? 'default' : 'pointer' }}
            >
              <div>
                <div className="row">
                  <strong style={{ fontSize: 13.5 }}>{n.type || 'Notification'}</strong>
                  <span className="badge badge-neutral">{n.canal}</span>
                </div>
                <p style={{ fontSize: 12.5, color: '#475569', marginTop: 4 }}>{n.message}</p>
                <span style={{ fontSize: 11, color: 'var(--muted)' }}>{formatDateHeure(n.date_envoi)}</span>
              </div>
              {!n.lue && <span className="badge badge-accent">Nouveau</span>}
            </div>
          ))}
        </div>
      )}
    </>
  );
}