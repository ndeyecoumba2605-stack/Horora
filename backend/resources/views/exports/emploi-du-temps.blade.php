<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 28px 30px 42px; }
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 9px; }
        .section { page-break-inside: auto; }
        .section + .section { page-break-before: always; }
        .heading { border-bottom: 2px solid #4338ca; padding-bottom: 9px; margin-bottom: 10px; }
        .institution { color: #4338ca; font-size: 10px; font-weight: bold; letter-spacing: 1px; }
        .establishment { color: #475569; font-size: 9px; margin-top: 2px; }
        h1 { font-size: 18px; margin: 8px 0 4px; }
        .status { display: inline-block; padding: 4px 8px; border-radius: 3px; font-weight: bold; color: #fff; background: #64748b; }
        .status.published { background: #15803d; }
        .status.draft { background: #b45309; }
        .metadata { width: 100%; margin: 9px 0 12px; border-collapse: collapse; }
        .metadata td { border: 1px solid #dbe1ea; padding: 5px 7px; width: 25%; }
        .label { color: #64748b; font-size: 8px; }
        .value { font-weight: bold; margin-top: 2px; }
        .planning { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .planning th { background: #1e293b; color: #fff; padding: 6px 3px; font-size: 8px; }
        .planning td { border: 1px solid #cbd5e1; vertical-align: top; padding: 3px; height: 28px; }
        .planning .time { width: 50px; background: #f1f5f9; color: #475569; font-weight: bold; text-align: center; }
        .event { border-left: 3px solid #64748b; border-radius: 2px; padding: 4px; margin-bottom: 3px; line-height: 1.35; background: #f1f5f9; page-break-inside: avoid; }
        .event.cm { background: #eef2ff; border-color: #4f46e5; }
        .event.td { background: #ecfdf5; border-color: #059669; }
        .event.tp { background: #fff7ed; border-color: #ea580c; }
        .event.cancelled { opacity: .65; }
        .event-title { font-weight: bold; }
        .event-detail { color: #334155; font-size: 7.5px; }
        .empty { color: #64748b; text-align: center; padding: 24px !important; }
    </style>
</head>
<body>
@foreach($sections as $section)
    @php
        $promotion = $section['promotion'];
        $edt = $section['edt'];
        $seances = $section['seances'];
        $groups = $seances->flatMap(fn ($seance) => $seance->groupes->pluck('nom'))->unique()->implode(', ');
        $filiere = $edt?->filiere?->nom ?? $promotion?->filiere?->nom ?? 'Non renseignée';
        $semestre = $edt?->semestre ?? 'Non renseigné';
        $annee = $promotion?->annee ?? 'Non renseignée';
        $slots = $seances->map(fn ($seance) => $seance->debut->format('H:i'))
            ->unique()
            ->sort()
            ->values();
        if ($slots->isEmpty()) {
            $slots = collect(['08:00', '10:00', '14:00', '16:00']);
        }
    @endphp
    <div class="section">
        <div class="heading">
            <div class="institution">UNIVERSITÉ AMADOU MAHTAR MBOW</div>
            <div class="establishment">Polytech Diamniadio</div>
            <h1>EMPLOI DU TEMPS</h1>
            @if($edt)
                <span class="status {{ $edt->statut === 'PUBLIE' ? 'published' : 'draft' }}">{{ $edt->statut === 'PUBLIE' ? 'PUBLIÉ' : 'BROUILLON' }}</span>
            @else
                <span class="status">PLANNING PERSONNEL</span>
            @endif
        </div>

        <table class="metadata">
            <tr>
                <td><div class="label">Filière</div><div class="value">{{ $filiere }}</div></td>
                <td><div class="label">Promotion</div><div class="value">{{ $promotion?->nom ?? 'Non renseignée' }}</div></td>
                <td><div class="label">Semestre</div><div class="value">{{ $semestre }}</div></td>
                <td><div class="label">Année universitaire</div><div class="value">{{ $annee }}</div></td>
            </tr>
            <tr>
                <td colspan="2"><div class="label">Groupe(s)</div><div class="value">{{ $groups ?: 'Tous groupes / non applicable' }}</div></td>
                <td colspan="2"><div class="label">Période concernée</div><div class="value">{{ $debut->format('d/m/Y') }} au {{ $fin->format('d/m/Y') }}</div></td>
            </tr>
        </table>

        <table class="planning">
            <thead>
                <tr>
                    <th class="time">Heure</th>
                    @foreach($jours as $jour)
                        <th>{{ ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'][$loop->index] }}<br>{{ $jour->format('d/m') }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($slots as $slot)
                    <tr>
                        <td class="time">{{ $slot }}</td>
                        @foreach($jours as $jour)
                            @php
                                $items = $seances->filter(fn ($seance) =>
                                    $seance->debut->dayOfWeekIso === $jour->dayOfWeekIso
                                    && $seance->debut->format('H:i') === $slot
                                );
                            @endphp
                            <td>
                                @foreach($items as $seance)
                                    @php
                                        $type = strtolower($seance->type_seance ?? '');
                                        $groupNames = $seance->groupes->pluck('nom')->implode(', ');
                                    @endphp
                                    <div class="event {{ in_array($type, ['cm', 'td', 'tp'], true) ? $type : '' }} {{ $seance->statut === 'ANNULEE' ? 'cancelled' : '' }}">
                                        <div class="event-title">{{ $seance->module?->intitule ?? 'Module' }} ({{ $seance->type_seance ?? '—' }})</div>
                                        <div class="event-detail">{{ $seance->debut->format('H:i') }}–{{ $seance->fin->format('H:i') }} • {{ trim(($seance->enseignant?->prenom ?? '') . ' ' . ($seance->enseignant?->nom ?? '')) ?: 'Enseignant non renseigné' }}</div>
                                        <div class="event-detail">{{ $seance->en_ligne ? 'En ligne' : trim(($seance->salle?->numero ?? 'Salle non renseignée') . ($seance->salle?->batiment ? ' • ' . $seance->salle->batiment : '')) }}{{ $groupNames ? ' • ' . $groupNames : '' }}{{ $seance->statut === 'ANNULEE' ? ' • ANNULÉE' : '' }}</div>
                                    </div>
                                @endforeach
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                @if($seances->isEmpty())
                    <tr><td class="empty" colspan="7">Aucune séance sur cette période.</td></tr>
                @endif
            </tbody>
        </table>
    </div>
@endforeach
</body>
</html>
