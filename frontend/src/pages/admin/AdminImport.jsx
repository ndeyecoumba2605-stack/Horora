import React, { useRef, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { downloadErrorMessage, downloadResponse } from '../../services/download';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import { ErrorState, Loader, PageHeader, StatCard } from '../../components/ui/States';

const MAX_TAILLE = 5 * 1024 * 1024; // 5 Mo
const ORDRE_CONSEILLE = [
  'personnel', 'filières', 'promotions', 'étudiants', 'modules',
  'enseignants et modules', 'groupes', 'années scolaires', 'périodes', 'salles',
];

// Le rapport peut arriver à la racine, dans data ou dans rapport.
const rapportDe = (d) => (d?.rapport && typeof d.rapport === 'object' ? d.rapport : d?.data && !Array.isArray(d.data) ? d.data : d) || {};
const liste = (v) => (Array.isArray(v) ? v : []);
const nombre = (v) => (Array.isArray(v) ? v.length : Number(v) || 0);
const estRequis = (c) => Boolean(c.obligatoire ?? c.requis);
const texteCellule = (v) => (v == null ? '' : typeof v === 'object' ? JSON.stringify(v) : String(v));

function ligneIgnoree(l) {
  if (typeof l !== 'object' || l === null) return { ligne: l, motif: '' };
  return { ligne: l.ligne ?? l.numero ?? '', motif: l.motif ?? l.raison ?? l.message ?? '' };
}

// Tableau générique à partir d'une liste d'objets (aperçu, identifiants).
function TableObjets({ lignes }) {
  if (!lignes.length) return null;
  const colonnes = Array.isArray(lignes[0]) ? lignes[0].map((_, i) => `Colonne ${i + 1}`) : Object.keys(lignes[0]);
  return (
    <div className="table-wrap">
      <table className="data-table">
        <thead><tr>{colonnes.map((c) => <th key={c}>{c}</th>)}</tr></thead>
        <tbody>
          {lignes.map((l, i) => (
            <tr key={i}>
              {(Array.isArray(l) ? l : colonnes.map((c) => l[c])).map((v, j) => <td key={j}>{texteCellule(v)}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function TableErreurs({ erreurs }) {
  if (!erreurs.length) return null;
  return (
    <div className="table-wrap">
      <table className="data-table">
        <thead><tr><th style={{ width: 90 }}>Ligne</th><th>Erreur</th></tr></thead>
        <tbody>
          {erreurs.map((e, i) => (
            <tr key={i}>
              <td>{typeof e === 'object' ? e.ligne ?? '—' : '—'}</td>
              <td style={{ color: 'var(--accent)' }}>{typeof e === 'object' ? e.message ?? texteCellule(e) : String(e)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

// CSV côté navigateur : séparateur ; et BOM pour qu'Excel lise les accents.
function telechargerIdentifiants(identifiants, type) {
  const colonnes = Object.keys(identifiants[0] || {});
  const echapper = (v) => {
    const s = texteCellule(v);
    return /[";\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
  };
  const lignes = [colonnes.join(';'), ...identifiants.map((l) => colonnes.map((c) => echapper(l[c])).join(';'))];
  const blob = new Blob(['\uFEFF', lignes.join('\r\n')], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `identifiants-${type}-${new Date().toISOString().slice(0, 10)}.csv`;
  document.body.appendChild(a);
  a.click();
  a.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function Rapport({ rapport }) {
  const erreurs = liste(rapport.erreurs);
  const ignorees = liste(rapport.ignorees);
  const apercu = liste(rapport.apercu);
  return (
    <div className="stack">
      <div className="grid-4">
        <StatCard label="Lignes lues" value={rapport.total ?? 0} />
        <StatCard label="À créer" value={rapport.a_creer ?? 0} color="var(--success)" />
        <StatCard label="Ignorées (déjà présentes)" value={nombre(rapport.ignorees)} color="#926000" />
        <StatCard label="Erreurs" value={nombre(rapport.erreurs)} color={erreurs.length ? 'var(--accent)' : undefined} />
      </div>

      {erreurs.length > 0 && (
        <div>
          <p className="label">Erreurs à corriger dans le fichier</p>
          <TableErreurs erreurs={erreurs} />
        </div>
      )}

      {ignorees.length > 0 && (
        <details>
          <summary className="label" style={{ cursor: 'pointer' }}>Lignes ignorées ({ignorees.length})</summary>
          <ul style={{ fontSize: 12, margin: '6px 0 0', paddingLeft: 18 }}>
            {ignorees.map((l, i) => {
              const { ligne, motif } = ligneIgnoree(l);
              return <li key={i}>Ligne {ligne}{motif ? ` : ${motif}` : ''}</li>;
            })}
          </ul>
        </details>
      )}

      {apercu.length > 0 && (
        <div>
          <p className="label">Aperçu des premières lignes</p>
          <TableObjets lignes={apercu} />
        </div>
      )}
    </div>
  );
}

function PanneauImport({ type }) {
  const toast = useToast();
  const champ = useRef(null);
  const [fichier, setFichier] = useState(null);
  const [erreurFichier, setErreurFichier] = useState('');
  const [simulation, setSimulation] = useState(null);
  const [resultat, setResultat] = useState(null);
  const [refus, setRefus] = useState(null); // { message, erreurs }
  const [envoi, setEnvoi] = useState(null); // 'simulation' | 'import'

  function choisir(e) {
    const f = e.target.files?.[0] || null;
    setSimulation(null);
    setResultat(null);
    setRefus(null);
    setErreurFichier('');
    if (!f) return setFichier(null);
    const ext = f.name.split('.').pop().toLowerCase();
    if (!['xlsx', 'csv'].includes(ext)) {
      setFichier(null);
      e.target.value = '';
      return setErreurFichier(`« ${f.name} » n’est pas accepté. Choisissez un fichier .xlsx ou .csv.`);
    }
    if (f.size > MAX_TAILLE) {
      setFichier(null);
      e.target.value = '';
      return setErreurFichier(`« ${f.name} » dépasse 5 Mo.`);
    }
    setFichier(f);
  }

  async function envoyer(simuler) {
    const formulaire = new FormData();
    formulaire.append('fichier', fichier);
    formulaire.append('simulation', simuler ? '1' : '0');
    setEnvoi(simuler ? 'simulation' : 'import');
    setRefus(null);
    try {
      const { data } = await api.post(`/imports/${type.type}`, formulaire);
      const rapport = rapportDe(data);
      if (simuler) {
        setSimulation(rapport);
      } else {
        setResultat(rapport);
        setSimulation(null);
        toast('Import terminé', `${type.libelle} : données enregistrées.`, 'success');
      }
    } catch (err) {
      const d = err?.response?.data;
      const rapport = rapportDe(d);
      if (err?.response?.status === 422 && Array.isArray(rapport.erreurs)) {
        setRefus({ message: d?.message || 'Import refusé : le fichier contient des erreurs.', erreurs: rapport.erreurs, code: d?.code });
        if (simuler) setSimulation(null);
      } else {
        setRefus({ message: apiErrorMessage(err, 'Le fichier n’a pas pu être lu.'), erreurs: [] });
      }
    } finally {
      setEnvoi(null);
    }
  }

  function importer() {
    const n = simulation?.a_creer ?? 0;
    if (!window.confirm(`Importer ${n} ligne${n > 1 ? 's' : ''} dans « ${type.libelle} » ? Cette action enregistre les données.`)) return;
    envoyer(false);
  }

  const peutImporter = Boolean(simulation?.valide) && Number(simulation?.a_creer) > 0;
  const identifiants = liste(resultat?.identifiants);

  return (
    <div className="import-body">
      <div className="import-file">
        <input ref={champ} type="file" accept=".xlsx,.csv" onChange={choisir} className="input" style={{ maxWidth: 360 }} />
        <button type="button" className="btn btn-soft" disabled={!fichier || envoi} onClick={() => envoyer(true)}>
          {envoi === 'simulation' ? 'Vérification…' : 'Vérifier le fichier'}
        </button>
        <button type="button" className="btn btn-primary" disabled={!peutImporter || envoi} onClick={importer} title={peutImporter ? '' : 'Vérifiez d’abord un fichier sans erreur'}>
          {envoi === 'import' ? 'Import…' : 'Importer'}
        </button>
      </div>
      <p className="field-hint">Fichier .xlsx ou .csv, 5 Mo au plus. La vérification n’enregistre rien.</p>
      {erreurFichier && <div className="alert alert-error">{erreurFichier}</div>}

      {refus && (
        <div className="stack">
          <div className="alert alert-error">
            <strong>{refus.message}</strong>
            {refus.code === 'IMPORT_REFUSE' && <div>Rien n’a été enregistré. Corrigez les lignes ci-dessous puis réessayez.</div>}
          </div>
          <TableErreurs erreurs={refus.erreurs} />
        </div>
      )}

      {simulation && (
        <>
          <div className={`alert ${peutImporter ? 'alert-info' : 'alert-warning'}`}>
            {peutImporter
              ? `Simulation réussie : ${simulation.a_creer} ligne(s) seront créées. Cliquez sur Importer pour enregistrer.`
              : simulation.valide
                ? 'Rien de nouveau à importer : toutes les lignes existent déjà.'
                : 'Le fichier contient des erreurs : corrigez-les puis vérifiez à nouveau.'}
          </div>
          <Rapport rapport={simulation} />
        </>
      )}

      {resultat?.importe && (
        <div className="stack">
          <div className="alert alert-info">
            <strong>Import réussi.</strong> {resultat.crees ?? resultat.a_creer ?? 0} ligne(s) créée(s), {nombre(resultat.ignorees)} ignorée(s) sur {resultat.total ?? 0}.
          </div>
          {identifiants.length > 0 && (
            <div className="stack">
              <div className="alert alert-warning">
                <strong>Notez ces mots de passe maintenant.</strong> Ils ne s’afficheront qu’une seule fois. Téléchargez le fichier et transmettez-les aux personnes concernées.
              </div>
              <div>
                <button type="button" className="btn btn-accent" onClick={() => telechargerIdentifiants(identifiants, type.type)}>
                  Télécharger les identifiants (CSV)
                </button>
              </div>
              <TableObjets lignes={identifiants} />
            </div>
          )}
        </div>
      )}
    </div>
  );
}

/**
 * Importation de données (administrateur).
 * GET /imports/types · GET /imports/{type}/modele?format=xlsx|csv · POST /imports/{type} (fichier, simulation)
 */
export default function AdminImport() {
  const toast = useToast();
  const [actif, setActif] = useState(null);
  const types = useApi(() => api.get('/imports/types').then((r) => asList(r.data)), []);

  async function modele(type, format) {
    try {
      const res = await api.get(`/imports/${type.type}/modele`, { params: { format }, responseType: 'blob' });
      downloadResponse(res, `modele-${type.type}.${format}`);
    } catch (err) {
      toast('Téléchargement impossible', await downloadErrorMessage(err, 'Le modèle n’a pas pu être téléchargé.'), 'error');
    }
  }

  if (types.loading) return <Loader />;
  if (types.error) return <ErrorState error={types.error} onRetry={types.reload} />;

  return (
    <>
      <PageHeader title="Importer des données" subtitle="Remplissez un modèle Excel ou CSV, vérifiez-le, puis importez-le." />

      <div className="alert alert-info" style={{ marginTop: 16 }}>
        <strong>Ordre conseillé :</strong> {ORDRE_CONSEILLE.join(' → ')}.
        <br />
        Dans une cellule, séparez les éléments d’une liste (équipements, types…) par <code>|</code>, par exemple <code>CM|TD</code>.
        Les lignes déjà présentes sont ignorées : vous pouvez réimporter un fichier sans créer de doublons.
      </div>

      <div className="stack" style={{ marginTop: 16, gap: 14 }}>
        {(types.data || []).map((t, i) => {
          const colonnes = liste(t.colonnes);
          const ouvert = actif === t.type;
          return (
            <div key={t.type} className={`import-type ${ouvert ? 'active' : ''}`}>
              <div className="import-type-head">
                <div className="row" style={{ alignItems: 'flex-start', flexWrap: 'nowrap', gap: 12 }}>
                  <span className="import-step">{i + 1}</span>
                  <div>
                    <h2>{t.libelle}</h2>
                    {t.description && <p className="page-sub">{t.description}</p>}
                  </div>
                </div>
                <div className="row">
                  <button type="button" className="btn btn-outline btn-sm" onClick={() => modele(t, 'xlsx')}>Modèle Excel</button>
                  <button type="button" className="btn btn-outline btn-sm" onClick={() => modele(t, 'csv')}>Modèle CSV</button>
                  <button type="button" className={`btn btn-sm ${ouvert ? 'btn-outline' : 'btn-primary'}`} onClick={() => setActif(ouvert ? null : t.type)}>
                    {ouvert ? 'Fermer' : 'Importer un fichier'}
                  </button>
                </div>
              </div>

              {colonnes.length > 0 && (
                <details className="import-details">
                  <summary>Colonnes attendues ({colonnes.length})</summary>
                  <div style={{ padding: '0 18px 16px' }}>
                    <div className="table-wrap">
                      <table className="data-table">
                        <thead><tr><th>Colonne</th><th>Obligatoire</th><th>Description</th><th>Exemple</th></tr></thead>
                        <tbody>
                          {colonnes.map((c) => (
                            <tr key={c.nom}>
                              <td><code>{c.nom}</code></td>
                              <td>{estRequis(c) ? <span className="badge badge-accent">Oui</span> : <span className="badge badge-neutral">Non</span>}</td>
                              <td>{c.description}</td>
                              <td>{c.exemple != null && c.exemple !== '' ? <code>{texteCellule(c.exemple)}</code> : '—'}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  </div>
                </details>
              )}

              {ouvert && <PanneauImport key={t.type} type={t} />}
            </div>
          );
        })}
      </div>
    </>
  );
}