<?php

namespace Tests\Feature;

use App\Exports\ObservationsExport;
use App\Models\Rotation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\DistributionScenario;
use Tests\TestCase;

/**
 * The Excel file of a rotation's observations.
 */
class ObservationsExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_room_is_listed_with_its_staff_in_exam_order(): void
    {
        $scenario = (new DistributionScenario())
            ->course('Physics', '2024-01-11', '09:00:00', ['R1'])
            ->course('Algebra', '2024-01-10', '11:00:00', ['R1', 'R2'])
            ->course('History', '2024-01-10', '09:00:00', ['R2'], '2:00')
            ->member('Head', 5)->member('Secretary', 5)->member('Observer 1', 5)->member('Observer 2', 5);
        $rotation = $scenario->build();
        $this->assign($scenario, $rotation, 'Algebra', 'R1', ['Head' => 'RoomHead', 'Secretary' => 'Secertary', 'Observer 1' => 'Observer', 'Observer 2' => 'Observer']);
        $this->assign($scenario, $rotation, 'History', 'R2', ['Observer 2' => 'Observer']);

        $header = ['عدد الطلاب بالقاعة', 'المراقبون', 'أمناء السر', 'رئيس القاعة', 'القاعة'];
        $this->assertSame([
            ['عدد المتقدمين للمقرر : 30', 'الوقت :09:00:00', 'المدة : 2:00', 'المقرر : History', 'التاريخ :2024-01-10'],
            $header,
            [30, 'Observer 2', '', '', 'R2'],
            ['عدد المتقدمين للمقرر : 30', 'الوقت :11:00:00', 'المدة : 1:30', 'المقرر : Algebra', 'التاريخ :2024-01-10'],
            $header,
            [30, 'Observer 1 - Observer 2', 'Secretary', 'Head', 'R1'],
            [30, '', '', '', 'R2'],
            ['عدد المتقدمين للمقرر : 30', 'الوقت :09:00:00', 'المدة : 1:30', 'المقرر : Physics', 'التاريخ :2024-01-11'],
            $header,
            [30, '', '', '', 'R1'],
        ], (new ObservationsExport($rotation))->collection()->all());
    }

    public function test_the_number_of_queries_does_not_grow_with_the_rotation(): void
    {
        $rotation = DistributionScenario::random(1, 'large')->build();

        DB::enableQueryLog();
        $rows = (new ObservationsExport($rotation))->collection();

        $this->assertGreaterThan(400, $rows->count());
        $this->assertCount(2, DB::getQueryLog());
    }

    public function test_a_name_is_never_run_as_a_formula(): void
    {
        $scenario = (new DistributionScenario())->course('Algebra', '2024-01-10', '09:00:00', ['=1+1'])->member('=2+2', 5);
        $rotation = $scenario->build();
        $this->assign($scenario, $rotation, 'Algebra', '=1+1', ['=2+2' => 'Observer']);

        $file = tempnam(sys_get_temp_dir(), 'export');
        file_put_contents($file, Excel::raw(new ObservationsExport($rotation), \Maatwebsite\Excel\Excel::XLSX));
        $sheet = IOFactory::load($file, 0, [IOFactory::READER_XLSX])->getActiveSheet();
        unlink($file);

        $this->assertSame([DataType::TYPE_NUMERIC, 30], [$sheet->getCell('A3')->getDataType(), $sheet->getCell('A3')->getValue()]);
        $this->assertSame([DataType::TYPE_STRING, '=2+2'], [$sheet->getCell('B3')->getDataType(), $sheet->getCell('B3')->getValue()]);
        $this->assertSame([DataType::TYPE_STRING, '=1+1'], [$sheet->getCell('E3')->getDataType(), $sheet->getCell('E3')->getValue()]);
    }

    private function assign(DistributionScenario $scenario, Rotation $rotation, string $course, string $room, array $roles): void
    {
        foreach ($roles as $member => $role) {
            DB::table('course_room_rotation_user')->insert([
                'rotation_id' => $rotation->id, 'course_id' => $scenario->courseId($course),
                'room_id' => DB::table('rooms')->where('room_name', $room)->value('id'),
                'user_id' => $scenario->userId($member), 'roleIn' => $role,
            ]);
        }
    }
}
