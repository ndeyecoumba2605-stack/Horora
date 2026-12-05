import React from 'react';

export default function HororaLogo({ className = '' }) {
  return (
    <div className={`horora-logo ${className}`} role="img" aria-label="HORORA">
      <span>HOR</span>
      <svg viewBox="0 0 48 48" className="horora-logo__clock" aria-hidden="true">
        <circle cx="24" cy="24" r="20" fill="none" stroke="#f2b632" strokeWidth="5" />
        <path
          d="M24 12v12l8 5"
          fill="none"
          stroke="#0b4a73"
          strokeWidth="3.5"
          strokeLinecap="round"
          strokeLinejoin="round"
        />
      </svg>
      <span>RA</span>
    </div>
  );
}
