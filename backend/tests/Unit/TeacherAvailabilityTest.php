<?php

namespace Tests\Unit;

use App\Models\Disponibilite;
use App\Support\Api\TeacherAvailability;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TeacherAvailabilityTest extends TestCase
{
    #[Test]
    public function it_respects_the_requested_modality(): void
    {
        $availability = new Disponibilite([
            'nature' => 'DISPONIBLE',
            'modalite' => 'EN_LIGNE',
            'jour_semaine' => 1,
            'heure_debut' => '09:00:00',
            'heure_fin' => '11:00:00',
        ]);

        self::assertFalse(TeacherAvailability::allows(
            new Collection([$availability]),
            Carbon::parse('2026-03-02 09:00:00'),
            Carbon::parse('2026-03-02 10:00:00'),
            'CM',
            false
        ));
    }

    #[Test]
    public function it_allows_an_online_tp_when_the_teacher_is_available_online(): void
    {
        $availability = new Disponibilite([
            'nature' => 'DISPONIBLE',
            'modalite' => 'EN_LIGNE',
            'jour_semaine' => 1,
            'heure_debut' => '09:00:00',
            'heure_fin' => '11:00:00',
        ]);

        self::assertTrue(TeacherAvailability::allows(
            new Collection([$availability]),
            Carbon::parse('2026-03-02 09:00:00'),
            Carbon::parse('2026-03-02 10:00:00'),
            'TP',
            true
        ));
    }

    #[Test]
    public function an_overlapping_declared_unavailability_overrides_a_available_slot(): void
    {
        $availabilities = new Collection([
            new Disponibilite([
                'nature' => 'DISPONIBLE',
                'modalite' => 'LES_DEUX',
                'jour_semaine' => 1,
                'heure_debut' => '09:00:00',
                'heure_fin' => '11:00:00',
            ]),
            new Disponibilite([
                'nature' => 'INDISPONIBLE',
                'date_debut' => '2026-03-02',
                'date_fin' => '2026-03-02',
                'heure_debut' => '09:30:00',
                'heure_fin' => '10:30:00',
            ]),
        ]);

        self::assertFalse(TeacherAvailability::allows(
            $availabilities,
            Carbon::parse('2026-03-02 09:00:00'),
            Carbon::parse('2026-03-02 10:00:00'),
            'CM',
            false
        ));
    }
}
