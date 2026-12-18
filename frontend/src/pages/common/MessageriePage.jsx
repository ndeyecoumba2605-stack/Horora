import React, { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { usePolling } from '../../hooks/usePolling';
import { useToast } from '../../components/ui/Toast';
import { ErrorState, Loader, PageHeader } from '../../components/ui/States';
import {
  INTERVALLE_ACTUALISATION,
  estGroupePromotion,
  fusionnerMessages,
  heureMessage,
  signalerNonLus,
} from '../../utils/messagerie';
import MessageBulle from './messagerie/MessageBulle';
import ZoneEnvoi from './messagerie/ZoneEnvoi';
import NouvelleConversationModal from './messagerie/NouvelleConversationModal';
import NouveauSondageModal from './messagerie/NouveauSondageModal';

const TAILLE_PAGE = 50;
const ICONES = { RESP_PROF: '👤', GROUPE_PROMO: '👥', DELEGUE_PROF: '🎓' };

const procheDuBas = (el) => !el || el.scrollHeight - el.scrollTop - el.clientHeight < 120;

/**
 * Messagerie (responsable, enseignant, étudiant).
 * Colonne 1 : GET /conversations, actualisé toutes les 5 s.
 * Colonne 2 : GET /conversations/{id}/messages, puis ?apres_id=&depuis= toutes les 5 s.
 * L'actualisation s'arrête quand l'onglet est caché (voir hooks/usePolling.js).
 */
export default function MessageriePage() {
  const toast = useToast();

  // ---- Liste des conversations ----
  const [conversations, setConversations] = useState([]);
  const [liste, setListe] = useState({ loading: true, error: null });
  const listeEnCours = useRef(false);

  // ---- Discussion ouverte ----
  const [actifId, setActifId] = useState(null);
  const [messages, setMessages] = useState([]);
  const [peutEcrire, setPeutEcrire] = useState(false);
  const [disc, setDisc] = useState({ loading: false, error: null });
  const [aPlus, setAPlus] = useState(false);
  const [chargePlus, setChargePlus] = useState(false);

  const [modalConv, setModalConv] = useState(false);
  const [modalSondage, setModalSondage] = useState(false);

  const actifRef = useRef(null); // conversation affichée (évite les réponses en retard)
  const messagesRef = useRef([]);
  const serveurAtRef = useRef(null);
  const pollEnCours = useRef(false);
  const zoneMessages = useRef(null);
  const defilement = useRef(null); // 'bas' | { hauteur, haut } | null

  useEffect(() => {
    messagesRef.current = messages;
  }, [messages]);

  // Défilement : en bas à l'ouverture et aux nouveaux messages, position gardée pour « Charger plus ».
  useLayoutEffect(() => {
    const el = zoneMessages.current;
    const mode = defilement.current;
    defilement.current = null;
    if (!el || !mode) return;
    if (mode === 'bas') el.scrollTop = el.scrollHeight;
    else el.scrollTop = el.scrollHeight - mode.hauteur + mode.haut;
  }, [messages]);

  const chargerListe = useCallback(async () => {
    if (listeEnCours.current) return;
    listeEnCours.current = true;
    try {
      const { data } = await api.get('/conversations');
      setConversations(asList(data));
      setListe({ loading: false, error: null });
    } catch (error) {
      // Erreur au premier chargement seulement ; ensuite on garde la liste affichée.
      setListe((l) => (l.loading ? { loading: false, error } : l));
    } finally {
      listeEnCours.current = false;
    }
  }, []);

  useEffect(() => {
    chargerListe();
  }, [chargerListe]);

  const marquerLu = useCallback(async (id) => {
    try {
      await api.post(`/conversations/${id}/lu`);
      setConversations((l) => l.map((c) => (c.id === id ? { ...c, non_lus: 0 } : c)));
      signalerNonLus();
    } catch {
      // sans conséquence : on réessaiera au prochain message
    }
  }, []);

  const fermerDiscussion = useCallback(() => {
    actifRef.current = null;
    setActifId(null);
    setMessages([]);
    serveurAtRef.current = null;
  }, []);

  // 403 / 404 : la conversation n'est plus accessible (ex. le délégué a changé).
  const accesPerdu = useCallback(
    (err) => {
      const status = err?.response?.status;
      if (status !== 403 && status !== 404) return false;
      toast('Conversation inaccessible', apiErrorMessage(err, 'Vous n’avez plus accès à cette conversation.'), 'warning');
      fermerDiscussion();
      chargerListe();
      return true;
    },
    [toast, fermerDiscussion, chargerListe],
  );

  const ouvrir = useCallback(
    async (id) => {
      actifRef.current = id;
      setActifId(id);
      setMessages([]);
      setAPlus(false);
      setDisc({ loading: true, error: null });
      serveurAtRef.current = null;
      try {
        const { data } = await api.get(`/conversations/${id}/messages`);
        if (actifRef.current !== id) return;
        const recus = asList(data);
        serveurAtRef.current = data.serveur_at;
        setPeutEcrire(Boolean(data.peut_ecrire));
        setAPlus(recus.length >= TAILLE_PAGE);
        defilement.current = 'bas';
        setMessages(fusionnerMessages([], recus));
        setDisc({ loading: false, error: null });
        marquerLu(id);
      } catch (error) {
        if (actifRef.current !== id) return;
        if (!accesPerdu(error)) setDisc({ loading: false, error });
      }
    },
    [marquerLu, accesPerdu],
  );

  async function chargerPlus() {
    const id = actifRef.current;
    const plusPetit = messagesRef.current[0]?.id;
    if (!id || !plusPetit) return;
    setChargePlus(true);
    try {
      const { data } = await api.get(`/conversations/${id}/messages`, { params: { avant_id: plusPetit } });
      if (actifRef.current !== id) return;
      const recus = asList(data);
      setAPlus(recus.length >= TAILLE_PAGE);
      const el = zoneMessages.current;
      defilement.current = el ? { hauteur: el.scrollHeight, haut: el.scrollTop } : null;
      setMessages((l) => fusionnerMessages(l, recus));
    } catch (error) {
      if (!accesPerdu(error)) toast('Chargement impossible', apiErrorMessage(error), 'error');
    } finally {
      setChargePlus(false);
    }
  }

  // Actualisation de la discussion : nouveaux messages + messages modifiés depuis serveur_at.
  const actualiserDiscussion = useCallback(async () => {
    const id = actifRef.current;
    if (!id || !serveurAtRef.current || pollEnCours.current) return;
    pollEnCours.current = true;
    const dernierId = messagesRef.current.length ? messagesRef.current[messagesRef.current.length - 1].id : 0;
    try {
      const { data } = await api.get(`/conversations/${id}/messages`, {
        params: { apres_id: dernierId, depuis: serveurAtRef.current },
      });
      if (actifRef.current !== id) return;
      const nouveaux = asList(data);
      const modifies = Array.isArray(data.modifies) ? data.modifies : [];
      serveurAtRef.current = data.serveur_at;
      setPeutEcrire(Boolean(data.peut_ecrire));
      if (nouveaux.length || modifies.length) {
        if (nouveaux.length && procheDuBas(zoneMessages.current)) defilement.current = 'bas';
        setMessages((l) => fusionnerMessages(l, nouveaux, modifies));
      }
      if (nouveaux.some((m) => !m.mien) && document.visibilityState === 'visible') marquerLu(id);
    } catch (error) {
      accesPerdu(error);
    } finally {
      pollEnCours.current = false;
    }
  }, [marquerLu, accesPerdu]);

  usePolling(() => {
    chargerListe();
    actualiserDiscussion();
  }, INTERVALLE_ACTUALISATION);

  // Remplace un message (modifié, supprimé, vote) par la version renvoyée par l'API.
  const remplacerMessage = useCallback((m) => {
    setMessages((l) => l.map((x) => (x.id === m.id ? m : x)));
  }, []);

  const ajouterMessage = useCallback(
    (m) => {
      if (!m?.id) return;
      defilement.current = 'bas';
      setMessages((l) => fusionnerMessages(l, [m]));
      chargerListe();
    },
    [chargerListe],
  );

  function conversationOuverte(conversation, creee) {
    setModalConv(false);
    if (!conversation?.id) return;
    setConversations((l) => (l.some((c) => c.id === conversation.id) ? l : [conversation, ...l]));
    if (creee) toast('Conversation créée', conversation.titre, 'success');
    ouvrir(conversation.id);
  }

  const actif = conversations.find((c) => c.id === actifId) || null;
  const peutSonder = Boolean(actif && estGroupePromotion(actif) && peutEcrire);

  if (liste.loading) return <Loader label="Chargement de la messagerie…" />;
  if (liste.error) return <ErrorState error={liste.error} onRetry={() => { setListe({ loading: true, error: null }); chargerListe(); }} />;

  return (
    <>
      <PageHeader title="Messagerie" subtitle="Échangez avec les enseignants, les responsables et votre promotion.">
        <button type="button" className="btn btn-primary" onClick={() => setModalConv(true)}>+ Nouvelle conversation</button>
      </PageHeader>

      <div className={`chat ${actifId ? 'chat-open' : ''}`}>
        {/* Colonne 1 : conversations */}
        <aside className="chat-list card card-flush">
          {conversations.length === 0 ? (
            <div className="chat-empty">
              <p style={{ fontWeight: 600 }}>Aucune conversation</p>
              <p className="page-sub">Cliquez sur « Nouvelle conversation » pour écrire à quelqu’un.</p>
            </div>
          ) : (
            conversations.map((c) => (
              <button
                type="button"
                key={c.id}
                className={`chat-item ${c.id === actifId ? 'active' : ''} ${c.non_lus > 0 && c.id !== actifId ? 'unread' : ''}`}
                onClick={() => ouvrir(c.id)}
              >
                <span className="chat-item-icon" aria-hidden="true">{ICONES[c.type] || '💬'}</span>
                <span className="chat-item-body">
                  <span className="chat-item-top">
                    <span className="chat-item-title">{c.titre || 'Conversation'}</span>
                    <span className="chat-item-time">{heureMessage(c.dernier_message?.date)}</span>
                  </span>
                  <span className="chat-item-bottom">
                    <span className="chat-item-last">{c.dernier_message?.contenu || 'Aucun message'}</span>
                    {c.non_lus > 0 && c.id !== actifId && <span className="badge badge-solid">{c.non_lus}</span>}
                  </span>
                </span>
              </button>
            ))
          )}
        </aside>

        {/* Colonne 2 : discussion */}
        <section className="chat-thread card card-flush">
          {!actifId ? (
            <div className="chat-empty">
              <p style={{ fontWeight: 600 }}>Choisissez une conversation</p>
              <p className="page-sub">Les nouveaux messages arrivent automatiquement.</p>
            </div>
          ) : (
            <>
              <header className="chat-head">
                <button type="button" className="btn btn-outline btn-sm chat-back" onClick={fermerDiscussion}>← Retour</button>
                <div style={{ minWidth: 0 }}>
                  <h2 className="chat-title">{actif?.titre || 'Conversation'}</h2>
                  {actif && estGroupePromotion(actif) && (
                    <p className="page-sub">Groupe de promotion{peutEcrire ? '' : ' · lecture et votes uniquement'}</p>
                  )}
                </div>
              </header>

              <div className="chat-messages" ref={zoneMessages}>
                {disc.loading && <div className="spinner" style={{ margin: '30px auto' }} />}
                {disc.error && (
                  <div className="alert alert-error" style={{ margin: 16 }}>
                    {apiErrorMessage(disc.error)}{' '}
                    <button type="button" className="btn btn-outline btn-sm" onClick={() => ouvrir(actifId)}>Réessayer</button>
                  </div>
                )}
                {!disc.loading && aPlus && (
                  <div style={{ textAlign: 'center' }}>
                    <button type="button" className="btn btn-outline btn-sm" disabled={chargePlus} onClick={chargerPlus}>
                      {chargePlus ? 'Chargement…' : 'Charger plus'}
                    </button>
                  </div>
                )}
                {!disc.loading && !disc.error && messages.length === 0 && (
                  <p className="page-sub" style={{ textAlign: 'center', marginTop: 30 }}>Aucun message pour l’instant.</p>
                )}
                {messages.map((m) => <MessageBulle key={m.id} message={m} onChange={remplacerMessage} />)}
              </div>

              {!disc.loading && !disc.error && (peutEcrire ? (
                <ZoneEnvoi
                  key={actifId}
                  conversationId={actifId}
                  onEnvoye={ajouterMessage}
                  onSondage={peutSonder ? () => setModalSondage(true) : null}
                />
              ) : (
                <div className="chat-readonly">Conversation en lecture seule</div>
              ))}
            </>
          )}
        </section>
      </div>

      <NouvelleConversationModal open={modalConv} onClose={() => setModalConv(false)} onOuverte={conversationOuverte} />
      <NouveauSondageModal
        open={modalSondage}
        conversationId={actifId}
        onClose={() => setModalSondage(false)}
        onCree={(m) => {
          setModalSondage(false);
          ajouterMessage(m);
          toast('Sondage publié', 'Les étudiants peuvent voter.', 'success');
        }}
      />
    </>
  );
}