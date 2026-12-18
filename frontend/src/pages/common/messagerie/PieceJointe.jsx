import React, { useEffect, useState } from 'react';
import api from '../../../services/api';
import { downloadErrorMessage } from '../../../services/download';
import { useToast } from '../../../components/ui/Toast';
import { adresseFichier, estImage, nomFichier, tailleLisible } from '../../../utils/messagerie';

// Les fichiers sont protégés par le jeton : on les récupère avec axios (blob)
// puis on fabrique une adresse locale avec URL.createObjectURL.
async function chargerBlob(fichier, inline) {
  const { data } = await api.get(adresseFichier(fichier.url, inline), { responseType: 'blob' });
  return data;
}

function Miniature({ fichier }) {
  const url = fichier.url;
  const [src, setSrc] = useState(null);
  const [erreur, setErreur] = useState(false);

  useEffect(() => {
    let actif = true;
    let adresse = null;
    chargerBlob({ url }, true)
      .then((blob) => {
        if (!actif) return;
        adresse = URL.createObjectURL(blob);
        setSrc(adresse);
      })
      .catch(() => actif && setErreur(true));
    return () => {
      actif = false;
      if (adresse) URL.revokeObjectURL(adresse);
    };
  }, [url]);

  if (erreur) return <span className="msg-file-error">Image indisponible</span>;
  if (!src) return <div className="msg-thumb msg-thumb-loading" />;
  return (
    <a href={src} target="_blank" rel="noreferrer" title={nomFichier(fichier)}>
      <img className="msg-thumb" src={src} alt={nomFichier(fichier)} />
    </a>
  );
}

export default function PieceJointe({ fichier }) {
  const toast = useToast();
  const [chargement, setChargement] = useState(false);
  const nom = nomFichier(fichier);

  async function telecharger() {
    setChargement(true);
    try {
      const blob = await chargerBlob(fichier, false);
      const adresse = URL.createObjectURL(blob);
      const lien = document.createElement('a');
      lien.href = adresse;
      lien.download = nom;
      document.body.appendChild(lien);
      lien.click();
      lien.remove();
      window.setTimeout(() => URL.revokeObjectURL(adresse), 1000);
    } catch (err) {
      toast('Téléchargement impossible', await downloadErrorMessage(err, 'Le fichier est introuvable.'), 'error');
    } finally {
      setChargement(false);
    }
  }

  return (
    <div className="msg-file">
      {estImage(fichier) && <Miniature fichier={fichier} />}
      <button type="button" className="msg-file-btn" onClick={telecharger} disabled={chargement}>
        <span aria-hidden="true">📎</span>
        <span className="msg-file-name">{nom}</span>
        {fichier.taille != null && <span className="msg-file-size">{tailleLisible(fichier.taille)}</span>}
        <span className="msg-file-action">{chargement ? '…' : 'Télécharger'}</span>
      </button>
    </div>
  );
}