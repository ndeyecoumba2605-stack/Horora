<?php

namespace Tests\Unit;

use App\Models\Module;
use App\Support\Api\GroupVolumeAccounting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GroupVolumeAccountingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('module_groupe_volume', function (Blueprint $table) {
            $table->unsignedBigInteger('module_id');
            $table->unsignedBigInteger('groupe_id');
            $table->unsignedInteger('volume_cm');
            $table->unsignedInteger('volume_td');
            $table->unsignedInteger('volume_tp');
        });
        Schema::create('groupe', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->unsignedBigInteger('promotion_id');
            $table->unsignedInteger('effectif');
        });
        Schema::create('occupation', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('module_id');
            $table->unsignedBigInteger('promotion_id');
            $table->string('type');
            $table->string('statut');
            $table->string('type_seance');
            $table->dateTime('debut');
            $table->dateTime('fin');
        });
        Schema::create('seance_groupe', function (Blueprint $table) {
            $table->unsignedBigInteger('occupation_id');
            $table->unsignedBigInteger('groupe_id');
        });

        DB::table('groupe')->insert([
            ['id' => 1, 'nom' => 'G1', 'promotion_id' => 5, 'effectif' => 20],
            ['id' => 2, 'nom' => 'G2', 'promotion_id' => 5, 'effectif' => 20],
            ['id' => 3, 'nom' => 'G3', 'promotion_id' => 5, 'effectif' => 20],
        ]);
        foreach ([1, 2, 3] as $groupId) {
            DB::table('module_groupe_volume')->insert([
                'module_id' => 10,
                'groupe_id' => $groupId,
                'volume_cm' => 10,
                'volume_td' => 8,
                'volume_tp' => 6,
            ]);
        }
        DB::table('occupation')->insert([
            ['id' => 100, 'module_id' => 10, 'promotion_id' => 5, 'type' => 'SEANCE', 'statut' => 'CONFIRMEE', 'type_seance' => 'CM', 'debut' => '2026-03-02 09:00:00', 'fin' => '2026-03-02 11:00:00'],
            ['id' => 101, 'module_id' => 10, 'promotion_id' => 5, 'type' => 'SEANCE', 'statut' => 'CONFIRMEE', 'type_seance' => 'TD', 'debut' => '2026-03-03 09:00:00', 'fin' => '2026-03-03 10:00:00'],
        ]);
        DB::table('seance_groupe')->insert(['occupation_id' => 101, 'groupe_id' => 2]);
    }

    #[Test]
    public function it_tracks_whole_promotion_and_group_sessions_without_summing_group_quotas(): void
    {
        $module = new Module;
        $module->id = 10;
        $module->volume_cm = 10;
        $module->volume_td = 8;
        $module->volume_tp = 6;

        $summary = GroupVolumeAccounting::summaries(new Collection([$module]), 5)[10];

        self::assertSame(2.0, $summary['heures_programmees']['cm']);
        self::assertSame([2.0, 2.0, 2.0], array_column($summary['volumes_par_groupe'], 'volume_cm_programme'));
        self::assertSame([0.0, 1.0, 0.0], array_column($summary['volumes_par_groupe'], 'volume_td_programme'));
    }

    #[Test]
    public function it_returns_remaining_hours_for_selected_groups_and_the_whole_promotion(): void
    {
        $module = new Module;
        $module->id = 10;
        $module->volume_cm = 10;
        $module->volume_td = 8;
        $module->volume_tp = 6;

        self::assertSame(8.0, GroupVolumeAccounting::remainingForTargets($module, 5, 'CM', [1]));
        self::assertSame(8.0, GroupVolumeAccounting::remainingForTargets($module, 5, 'CM', []));
        self::assertSame(7.0, GroupVolumeAccounting::remainingForTargets($module, 5, 'TD', [2]));
        self::assertSame(7.0, GroupVolumeAccounting::remainingForTargets($module, 5, 'TD', []));
    }
}
