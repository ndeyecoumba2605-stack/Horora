import React from 'react';
import AppIcon from './AppIcons';
import { addDays, formatDate, startOfWeek } from '../../utils/dates';

export default function WeekNav({ weekStart, onChange }) {
  const debut = startOfWeek(weekStart);
  const fin = addDays(debut, 5);
  return (
    <div className="row">
      <button type="button" className="btn btn-outline btn-sm" onClick={() => onChange(addDays(debut, -7))} aria-label="Semaine précédente">
        <AppIcon name="chevronLeft" size={14} />
      </button>
      <span style={{ fontSize: 12.5, fontWeight: 600 }}>
        Semaine du {formatDate(debut)} au {formatDate(fin)}
      </span>
      <button type="button" className="btn btn-outline btn-sm" onClick={() => onChange(addDays(debut, 7))} aria-label="Semaine suivante">
        <AppIcon name="chevronRight" size={14} />
      </button>
      <button type="button" className="btn btn-soft btn-sm" onClick={() => onChange(startOfWeek(new Date()))}>
        Cette semaine
      </button>
    </div>
  );
}