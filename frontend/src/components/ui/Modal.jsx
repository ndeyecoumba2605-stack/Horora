import React from 'react';

export default function Modal({ open, title, subtitle, onClose, children, width = 580 }) {
  if (!open) return null;
  return (
    <div
      className="hz-modal-backdrop"
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onClose?.();
      }}
    >
      <div className="modal-card" style={{ maxWidth: width }} role="dialog" aria-modal="true">
        {title && <h3 className="modal-title">{title}</h3>}
        {subtitle && <p style={{ fontSize: 12.5, color: 'var(--muted)', marginTop: 4 }}>{subtitle}</p>}
        {children}
      </div>
    </div>
  );
}