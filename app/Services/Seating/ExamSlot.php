<?php

namespace App\Services\Seating;

/**
 * When an exam occupies its rooms. Start and end are minutes after midnight.
 */
final class ExamSlot
{
    private function __construct(
        private readonly string $date,
        public readonly int $start,
        private readonly int $end,
    ) {
    }

    /**
     * @param object $exam a course_rotation row: date, time and duration ("H:MM")
     */
    public static function of(object $exam): self
    {
        $start = self::minutes($exam->time);

        return new self($exam->date, $start, $start + self::minutes($exam->duration));
    }

    /**
     * Whether both exams need a room at the same time. An exam that starts the
     * minute another one ends counts too: the room still has to be emptied.
     */
    public function overlaps(self $other): bool
    {
        return $this->date === $other->date
            && $this->start <= $other->end
            && $other->start <= $this->end;
    }

    /**
     * Whether nobody can be at both exams. A member can go from an exam to one that
     * starts the minute it ends; the distribution assigns them that way too.
     */
    public function collidesWith(self $other): bool
    {
        return $this->date === $other->date
            && $this->start < $other->end
            && $other->start < $this->end;
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
