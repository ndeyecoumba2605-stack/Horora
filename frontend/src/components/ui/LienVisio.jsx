import React, { useState } from 'react';

// Lien de visioconférence d'une séance en ligne : s'ouvre dans un nouvel onglet.
export default function LienVisio({ lien, copier = false, compact = false }) {
  const [copie, setCopie] = useState(false);

  // N'accepte que les liens https créés par le serveur.
  if (!lien || !/^https:\/\//.test(lien)) return null;

  async function copierLien() {
    try {
      await navigator.clipboard.writeText(lien);
      setCopie(true);
      setTimeout(() => setCopie(false), 2000);
    } catch {
      window.prompt('Copiez ce lien :', lien);
    }
  }

  return (
    <span className="row" style={{ gap: 6, flexWrap: 'wrap' }}>
      <a
        href={lien}
        target="_blank"
        rel="noopener noreferrer"
        className={compact ? 'badge badge-success' : 'btn btn-primary'}
        style={compact ? { textDecoration: 'none', marginTop: 4 } : undefined}
        onClick={(e) => e.stopPropagation()}
      >
        Rejoindre le cours
      </a>
      {copier && (
        <button type="button" className="btn btn-soft" onClick={copierLien}>
          {copie ? 'Lien copié' : 'Copier le lien'}
        </button>
      )}
    </span>
  );
}