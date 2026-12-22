<?php

namespace App\Exports;

use App\Models\Rotation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithBackgroundColor;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Every room of every exam with its staff, in the order the exams are held.
 * Each exam has two header rows, then one row per room.
 */
class ObservationsExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithBackgroundColor, WithCustomValueBinder, WithStyles
{
    public function __construct(private readonly Rotation $rotation)
    {
    }

    public function collection(): Collection
    {
        $staff = $this->staffNames();

        return $this->examRooms()->groupBy('course_id')->flatMap(fn (Collection $rooms) => [
            $this->examHeader($rooms->first()),
            ['عدد الطلاب بالقاعة', 'المراقبون', 'أمناء السر', 'رئيس القاعة', 'القاعة'],
            ...$rooms->map(fn (object $room) => [
                $room->num_student_in_room,
                $this->names($staff, $room, 'Observer'),
                $this->names($staff, $room, 'Secertary'),
                $this->names($staff, $room, 'RoomHead'),
                $room->room_name,
            ]),
        ])->values();
    }

    private function examHeader(object $exam): array
    {
        return [
            "عدد المتقدمين للمقرر : $exam->students_number",
            "الوقت :$exam->time",
            "المدة : $exam->duration",
            "المقرر : $exam->course_name",
            "التاريخ :$exam->date",
        ];
    }

    private function examRooms(): Collection
    {
        return DB::table('course_room_rotation')
            ->join('course_rotation', fn ($join) => $join
                ->on('course_rotation.rotation_id', '=', 'course_room_rotation.rotation_id')
                ->on('course_rotation.course_id', '=', 'course_room_rotation.course_id'))
            ->join('courses', 'courses.id', '=', 'course_room_rotation.course_id')
            ->join('rooms', 'rooms.id', '=', 'course_room_rotation.room_id')
            ->where('course_room_rotation.rotation_id', $this->rotation->id)
            ->orderBy('course_rotation.date')
            ->orderBy('course_rotation.time')
            ->orderBy('courses.id')
            ->orderBy('rooms.id')
            ->get([
                'course_room_rotation.course_id', 'course_room_rotation.room_id', 'num_student_in_room', 'room_name',
                'course_name', 'students_number', 'date', 'time', 'duration',
            ]);
    }

    /**
     * @return array<string, string[]> user names per "course-room-role"
     */
    private function staffNames(): array
    {
        return DB::table('course_room_rotation_user')
            ->join('users', 'users.id', '=', 'user_id')
            ->where('rotation_id', $this->rotation->id)
            ->orderBy('user_id')
            ->get(['course_id', 'room_id', 'roleIn', 'username'])
            ->mapToGroups(fn (object $row) => ["$row->course_id-$row->room_id-$row->roleIn" => $row->username])
            ->toArray();
    }

    private function names(array $staff, object $room, string $role): string
    {
        return implode(' - ', $staff["$room->course_id-$room->room_id-$role"] ?? []);
    }

    /**
     * Members choose their own user name. Text starting with "=" stays text, so
     * that opening the file never runs it as a formula.
     */
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value) && str_starts_with($value, '=')) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function backgroundColor(): string
    {
        return 'eeeeee';
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
            'A:E' => ['font' => ['size' => 14]],
        ];
    }
}
