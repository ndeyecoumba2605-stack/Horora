import React, { createContext, useCallback, useContext, useState } from 'react';

const ToastContext = createContext(() => {});
const COLORS = { primary: '#0B7DB0', success: '#2E8B57', warning: '#E69F00', error: '#C0392B' };

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);

  const remove = useCallback((id) => {
    setToasts((list) => list.filter((t) => t.id !== id));
  }, []);

  const showToast = useCallback((title, message, tone = 'primary') => {
    const id = `${Date.now()}-${Math.random()}`;
    setToasts((list) => [...list, { id, title, message, tone }]);
    setTimeout(() => remove(id), 4500);
  }, [remove]);

  return (
    <ToastContext.Provider value={showToast}>
      {children}
      <div className="hz">
        <div className="toast-box">
          {toasts.map((t) => (
            <div key={t.id} className="toast" style={{ borderLeftColor: COLORS[t.tone] || COLORS.primary }}>
              <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
                <div>
                  <div style={{ fontWeight: 700, color: '#1F2937' }}>{t.title}</div>
                  {t.message && <div style={{ color: '#475569', marginTop: 2 }}>{t.message}</div>}
                </div>
                <button type="button" className="toast-close" onClick={() => remove(t.id)}>✕</button>
              </div>
            </div>
          ))}
        </div>
      </div>
    </ToastContext.Provider>
  );
}

export function useToast() {
  return useContext(ToastContext);
}