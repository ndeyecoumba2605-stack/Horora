import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { ErrorState, Loader } from '../../components/ui/States';
import { formatDate } from '../../utils/dates';

const jour = (iso) => (iso ? formatDate(new Date(`${String(iso).slice(0, 10)}T12:00:00`)) : '—');

/**
 * Années scolaires par promotion (administrateur).
 * GET /annees-scolaires?promotion_id= · POST /annees-scolaires · PATCH /annees-scolaires/{id}
 * Une seule année OUVERTE par promotion. Les séances et séries sont bornées par ces dates.
 */
export default function AnneesScolaires() {
  const toast = useToast();
  const [ouverture, setOuverture] = useState(null); // promotion pour laquelle on ouvre une année
  const [form, setForm] = useState({ libelle: '', date_debut: '', date_fin_estimee: '' });
  const [finEditee, setFinEditee] = useState({}); // { [anneeId]: 'AAAA-MM-JJ' }
  const [erreurs, setErreurs] = useState({}); // { [anneeId | 'nouvelle']: message }
  const [envoi, setEnvoi] = useState(null);

  const data = useApi(async () => {
    const filieres = asList((await api.get('/filieres')).data);
    const promotions = (
      await Promise.all(
        filieres.map((f) => api.get(`/filieres/${f.id}/promotions`).then((r) => asList(r.data).map((p) => ({ ...p, filiere: f }))).catch(() => [])),
      )
    ).flat();
    const annees = (
      await Promise.all(promotions.map((p) => api.get('/annees-scolaires', { params: { promotion_id: p.id } }).then((r) => asList(r.data))))
    ).flat();
    return { promotions, annees };
  });

  function ouvrir(promotion) {
    setErreurs({});
    setForm({ libelle: promotion.annee || '', date_debut: '', date_fin_estimee: '' });
    setOuverture(promotion);
  }

  async function creer(e) {
    e.preventDefault();
    setEnvoi('nouvelle');
    setErreurs({});
    try {
      const corps = { promotion_id: ouverture.id, date_debut: form.date_debut, date_fin_estimee: form.date_fin_estimee };
      if (form.libelle.trim()) corps.libelle = form.libelle.trim();
      await api.post('/annees-scolaires', corps);
      toast('Année ouverte', `${ouverture.nom} : ${form.libelle || ouverture.annee || ''}`, 'success');
      setOuverture(null);
      data.reload();
    } catch (err) {
      setErreurs({ nouvelle: apiErrorMessage(err) });
    } finally {
      setEnvoi(null);
    }
  }

  async function modifier(annee, changements, message) {
    setEnvoi(annee.id);
    setErreurs((x) => ({ ...x, [annee.id]: '' }));
    try {
      await api.patch(`/annees-scolaires/${annee.id}`, changements);
      toast(message, `${annee.promotion} • ${annee.libelle}`, 'success');
      setFinEditee((x) => ({ ...x, [annee.id]: undefined }));
      data.reload();
    } catch (err) {
      // Ex. : « 3 séance(s) sont programmées après cette date. »
      setErreurs((x) => ({ ...x, [annee.id]: apiErrorMessage(err) }));
    } finally {
      setEnvoi(null);
    }
  }

  return (
    <section className="card stack" style={{ marginBottom: 16 }}>
      <div>
        <h2 style={{ fontSize: 15 }}>Années scolaires</h2>
        <p className="page-sub">
          Une année ouverte par promotion. Les séances et les séries ne peuvent pas sortir de ses dates.
        </p>
      </div>
      {data.loading && <Loader />}
      {data.error && <ErrorState error={data.error} onRetry={data.reload} />}
      {data.data && data.data.promotions.length === 0 && <p className="page-sub">Aucune promotion. Créez d’abord une filière et ses promotions.</p>}
      {data.data && data.data.promotions.length > 0 && (
        <div className="card card-flush">
          {data.data.promotions.map((p) => {
            const annees = data.data.annees.filter((a) => Number(a.promotion_id) === Number(p.id));
            const ouverte = annees.find((a) => a.statut === 'OUVERTE');
            return (
              <div key={p.id} className="list-row" style={{ alignItems: 'flex-start' }}>
                <div style={{ minWidth: 220 }}>
                  <strong>{p.nom}</strong>
                  <p className="page-sub">{p.filiere.code || p.filiere.nom}{p.annee ? ` • ${p.annee}` : ''}</p>
                </div>
                <div className="stack" style={{ flex: 1, gap: 8 }}>
                  {annees.length === 0 && <span className="badge badge-warning" style={{ alignSelf: 'flex-start' }}>Aucune année ouverte</span>}
                  {annees.map((a) => {
                    const fin = finEditee[a.id] ?? a.date_fin_estimee;
                    return (
                      <div key={a.id} className="stack" style={{ gap: 4 }}>
                        <div className="row" style={{ gap: 8 }}>
                          <span className={`badge ${a.statut === 'OUVERTE' ? 'badge-success' : 'badge-neutral'}`}>
                            {a.libelle} • {a.statut === 'OUVERTE' ? 'Ouverte' : 'Clôturée'}
                          </span>
                          <span style={{ fontSize: 12 }}>du {jour(a.date_debut)} au</span>
                          <input
                            className="input"
                            type="date"
                            style={{ width: 160 }}
                            value={fin}
                            min={a.date_debut}
                            onChange={(e) => setFinEditee((x) => ({ ...x, [a.id]: e.target.value }))}
                          />
                          {fin !== a.date_fin_estimee && (
                            <button type="button" className="btn btn-sm btn-primary" disabled={envoi === a.id} onClick={() => modifier(a, { date_fin_estimee: fin }, 'Date de fin modifiée')}>
                              Enregistrer la fin
                            </button>
                          )}
                          {a.statut === 'OUVERTE' ? (
                            <button type="button" className="btn btn-sm btn-outline" disabled={envoi === a.id} onClick={() => modifier(a, { statut: 'CLOTUREE' }, 'Année clôturée')}>
                              Clôturer
                            </button>
                          ) : (
                            !ouverte && (
                              <button type="button" className="btn btn-sm btn-outline" disabled={envoi === a.id} onClick={() => modifier(a, { statut: 'OUVERTE' }, 'Année rouverte')}>
                                Rouvrir
                              </button>
                            )
                          )}
                        </div>
                        {erreurs[a.id] && <div className="alert alert-error">{erreurs[a.id]}</div>}
                      </div>
                    );
                  })}
                </div>
                {!ouverte && (
                  <button type="button" className="btn btn-sm btn-soft" onClick={() => ouvrir(p)}>+ Ouvrir une année</button>
                )}
              </div>
            );
          })}
        </div>
      )}

      <Modal open={Boolean(ouverture)} onClose={() => setOuverture(null)} title="Ouvrir une année scolaire" subtitle={ouverture ? `${ouverture.nom} • ${ouverture.filiere.nom}` : ''}>
        <form className="form" onSubmit={creer}>
          <div>
            <label className="label">Libellé (AAAA-AAAA)</label>
            <input className="input" pattern="\d{4}-\d{4}" placeholder="2026-2027" value={form.libelle} onChange={(e) => setForm({ ...form, libelle: e.target.value })} />
          </div>
          <div className="grid-2">
            <div>
              <label className="label">Début</label>
              <input className="input" type="date" required value={form.date_debut} onChange={(e) => setForm({ ...form, date_debut: e.target.value })} />
            </div>
            <div>
              <label className="label">Fin estimée</label>
              <input className="input" type="date" required min={form.date_debut || undefined} value={form.date_fin_estimee} onChange={(e) => setForm({ ...form, date_fin_estimee: e.target.value })} />
            </div>
          </div>
          {erreurs.nouvelle && <div className="alert alert-error">{erreurs.nouvelle}</div>}
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={() => setOuverture(null)}>Annuler</button>
            <button type="submit" className="btn btn-primary" disabled={envoi === 'nouvelle'}>{envoi === 'nouvelle' ? 'Enregistrement…' : 'Ouvrir l’année'}</button>
          </div>
        </form>
      </Modal>
    </section>
  );
}