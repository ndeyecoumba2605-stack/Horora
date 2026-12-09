import React from 'react';
import { CRENEAUX, JOURS, addDays, creneauIndex, dayIndex, formatDayShort, startOfWeek } from '../../utils/dates';

/**
 * Grille Créneaux x Jours (Lundi -> Samedi) des maquettes.
 * - items : éléments ayant une date de début (getStart)
 * - renderItem(item) : contenu d'une case occupée
 * - renderEmpty(jourIndex, creneauIndex, date) : contenu d'une case vide (optionnel)
 * - cellStyle(jourIndex, creneauIndex) : style de fond (optionnel)
 */
export default function WeekGrid({ weekStart, items = [], getStart = (i) => i.start, renderItem, renderEmpty, cellStyle }) {
  const debut = startOfWeek(weekStart);
  const fin = addDays(debut, 7);

  const cells = {};
  items.forEach((item) => {
    const start = new Date(getStart(item));
    if (start < debut || start >= fin) return;
    const d = dayIndex(start);
    if (d > 5) return; // dimanche non affiché
    const key = `${d}|${creneauIndex(start)}`;
    (cells[key] = cells[key] || []).push(item);
  });

  return (
    <div className="table-wrap">
      <table className="edt-table">
        <thead>
          <tr>
            <th style={{ width: 125 }}>Créneau</th>
            {JOURS.map((j, i) => (
              <th key={j}>
                {j} <span style={{ fontWeight: 500, color: 'var(--muted)' }}>{formatDayShort(addDays(debut, i))}</span>
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {CRENEAUX.map((cr, ci) => (
            <tr key={cr.label}>
              <td className="slot">{cr.label}</td>
              {JOURS.map((j, di) => {
                const list = cells[`${di}|${ci}`] || [];
                const style = cellStyle ? cellStyle(di, ci) : undefined;
                if (!list.length && !renderEmpty) {
                  return <td key={j} className="empty" style={style}>—</td>;
                }
                return (
                  <td key={j} style={style}>
                    <div className="stack" style={{ gap: 6 }}>
                      {list.map((item, idx) => (
                        <React.Fragment key={item.id ?? idx}>{renderItem(item)}</React.Fragment>
                      ))}
                      {renderEmpty && renderEmpty(di, ci, addDays(debut, di), list.length > 0)}
                    </div>
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}