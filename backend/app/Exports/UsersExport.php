<?php

namespace App\Exports;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class UsersExport extends DefaultValueBinder implements FromQuery, WithHeadings, WithMapping, WithTitle, WithEvents, WithColumnFormatting, WithCustomChunkSize, WithCustomValueBinder, ShouldAutoSize
{
    public function __construct(
        private readonly Builder $users,
        private readonly CarbonInterface $generatedAt,
    ) {
    }

    public function query(): Builder
    {
        return $this->users;
    }

    public function headings(): array
    {
        return [
            'ID',
            'Nom',
            'Prénom',
            'Email',
            'Rôle',
            'Matricule',
            'Filière',
            'Promotion',
            'Groupe',
            'Chef de département',
            'Statut du compte',
            'Date de création',
        ];
    }

    public function map($user): array
    {
        /** @var User $user */
        $filiere = $user->promotion?->filiere?->nom
            ?? $user->filieresResponsable->pluck('nom')->implode(', ');

        return [
            $user->id,
            $user->nom,
            $user->prenom,
            $user->email,
            $user->role,
            $user->matricule,
            $filiere,
            $user->promotion?->nom,
            $user->groupes->pluck('nom')->implode(', '),
            $user->est_chef_departement ? 'Oui' : 'Non',
            $user->actif ? 'Actif' : 'Inactif',
            $user->created_at ? Date::dateTimeToExcel($user->created_at) : null,
        ];
    }

    public function title(): string
    {
        return 'Utilisateurs';
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function columnFormats(): array
    {
        return ['L' => 'dd/mm/yyyy hh:mm'];
    }

    public function registerEvents(): array
    {
        $generatedAt = $this->generatedAt;

        return [
            AfterSheet::class => static function (AfterSheet $event) use ($generatedAt): void {
                $sheet = $event->sheet->getDelegate();
                $lastRow = max(3, $sheet->getHighestRow() + 2);

                $sheet->insertNewRowBefore(1, 2);
                $sheet->mergeCells('A1:L1');
                $sheet->mergeCells('A2:L2');
                $sheet->setCellValue('A1', 'HORORA – LISTE DES UTILISATEURS');
                $sheet->setCellValue('A2', 'Exporté le ' . $generatedAt->format('d/m/Y à H:i'));
                $sheet->getStyle('A1:L1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 16, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'FF4338CA']],
                    'alignment' => ['vertical' => 'center'],
                ]);
                $sheet->getStyle('A2:L2')->applyFromArray([
                    'font' => ['italic' => true, 'color' => ['argb' => 'FF475569']],
                    'alignment' => ['vertical' => 'center'],
                ]);
                $sheet->getStyle('A3:L3')->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['argb' => 'FF1E293B']],
                    'alignment' => ['vertical' => 'center', 'wrapText' => true],
                ]);
                $sheet->getStyle('A3:L' . $lastRow)->getAlignment()->setVertical('center');
                $sheet->getRowDimension(1)->setRowHeight(26);
                $sheet->getRowDimension(3)->setRowHeight(24);
                $sheet->setAutoFilter('A3:L' . $lastRow);
                $sheet->freezePane('A4');
            },
        ];
    }
}
