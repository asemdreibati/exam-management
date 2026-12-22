# Student seating

How the students of each exam are given rooms, when an admin presses
"توزيع الطلاب على القاعات" on the exam program page.

## Where the code lives

| File | Responsibility |
|---|---|
| `app/Http/Controllers/RotationsController.php` → `distributeStudents` | Endpoint behind the button. |
| `app/Services/Seating/StudentSeating.php` | Decides the rooms and saves them (`course_room_rotation`). |
| `app/Services/Seating/ExamSlot.php` | The one rule for "at the same time". The pages for editing an exam's rooms use it too. |

## Rules

1. Exams are seated in course order. Each takes the active rooms that no exam at
   the same time uses, in room order, until all of its students have a seat.
2. Two exams are **at the same time** when their periods overlap, from the start
   of each to its end. An exam that starts the minute another one ends counts as
   well: the room still has to be emptied.
3. A room can be filled in three ways, from the emptiest to the fullest:

   | | Students in the room |
   |---|---|
   | Every other seat | half of `capacity + extra_capacity`, plus one |
   | Ordinary seats | `capacity` |
   | Every seat | `capacity + extra_capacity` |

   Study years 4 and 5 start with every other seat, the others with the ordinary
   seats. An exam with more students than all ordinary seats together (rooms
   122–128 not counted, see [known-issues.md](known-issues.md)) uses every seat.
4. If an exam does not fit, its own rooms are filled further, one step at a time.
5. If exams at the same time still do not all fit, they are arranged anew:
   - By start time, and the largest exam first, each takes the free rooms that
     waste the fewest seats, with every seat used. A small exam no longer sits in
     the hall that a large one needs.
   - Then each exam spreads out again by rules 1 and 3, over the rooms that are
     left. So only the exams that have to are crowded.

   The new arrangement is used when it seats more students. It covers all exams
   that overlap each other, directly or through others in between; all other exams
   keep their rooms.

The arrangement is good, but not always the best possible one: in a building with
few rooms, a sitting that needs more than 80% of all seats can still leave students
out who would fit in another arrangement.

Seating again replaces all earlier seats of the rotation, in one transaction. It
is refused once staff are assigned to the rooms, because removing a room removes
its staff; so is resetting the rooms, and deleting an exam that has staff. Reset
the staff first. `Rotation::changeWithoutStaff` makes this check and the change in
one step, so that two admins cannot get in each other's way.

When an exam still has more students than seats, the rest is seated anyway and a
warning names each such exam with the number of students left out. The program
page keeps showing that number next to the exam ("طلاب بلا مقعد"), to admins only,
as long as seats are missing. The admin then activates more rooms or moves an
exam, resets the rooms and seats again.

## Tests

`tests/Feature/StudentSeatingTest.php` has one test per rule, plus a random
program checked for overfilled and double-booked rooms.

On the existing rotation (67 exams, 662 room bookings) the result is identical to
what the previous implementation had stored, with 7 queries instead of 6,385.
