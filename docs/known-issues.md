# Known issues

Two kinds of issue are listed here:

- [Open defects](#open-defects): things that are wrong and should be fixed.
- [Distribution](#distribution) and
  [elsewhere](#elsewhere-in-the-application): behaviour that is limited or
  questionable but **kept as is on purpose** (decision of 2026-10-04).

## Open defects

Found on 2026-12-22 by installing the system from scratch on MariaDB and using
it in a browser, then confirmed by a second, independent run. None is fixed yet.
"Existing data" says whether the one real rotation available (67 exams in 21
days) is affected.

### Blocks normal work

1. **A new installation cannot be used.** The seeders are empty and no page
   creates a first admin or a faculty. With an admin inserted by hand, every
   page still fails until a rotation exists, including the page that creates
   one, because the layout reads the latest rotation. Deleting the only rotation
   causes the same.
2. **A session may be refused or get the wrong year.** A new rotation always
   gets the current calendar year, and each of the three fixed names can be used
   once a year. When January's session is created in December, it is refused if
   this year's first-semester rotation was created in the same calendar year;
   otherwise it is stored with the old year. Neither can be corrected later
   (`RotationsController::create` and `store`).
3. **A rotation cannot be edited.** `RotationsController::update` starts with a
   live `dd()`. Behind it, the submitted faculty id is used as a validation rule,
   and the year is required although the form never sends it. The edit button is
   commented out.
4. **After the distribution, the interface cannot move or add one exam** without
   resetting the rooms and every staff assignment. The course page shows date,
   time and duration as read-only.
5. **A forgotten password cannot be reset by anyone**, admin included. The only
   way out is deleting and re-creating the account. The last admin can also
   delete their own account, which leaves nobody who can manage the system.

### Wrong results reported as success

6. **Students can be left without a seat.** `distributeStudents` never checks
   that everyone was seated and always reports success. It happens when the rooms
   free at that time are too small, and also in an empty building: exams of
   study years 4 and 5 use half of each room even when that is not enough (90
   students, 90 free seats, 55 seated). Only the exam's own edit page shows it.
   *Existing data:* all 18,896 exam places have a seat, because the rooms hold 1,043
   and the busiest sitting needs 854.
7. **Two overlapping exams can be seated in the same rooms.** The check looks
   back only as far as the current exam's own duration, so it misses a longer
   exam that is still running (three hours from 09:00, one hour from 11:00).
   *Existing data:* not affected; its exams last 1:00 or 1:30.
8. **Replacing a member is not checked.** The room page accepts someone who is
   on duty elsewhere at that time, who objected to the exam, who teaches it, or
   whose account is deactivated.
9. **The distribution of students can wipe the staff.** It detaches all rooms
   first, which deletes the staff assigned to them. The button disappears after
   the distribution, but a page left open in another tab still works.
10. **The course page shows the date of another rotation** once a course belongs
    to more than one (`courses/show.blade.php` reads `rotationsProgram[0]`).
11. **The exam program table puts courses under the wrong study year** when year
    1, 2 or 3 has two or more exams on the same date. The objection pages use the
    same table. *Existing data:* not affected.
12. **Exam dates are not checked against the rotation** on the server. A limit in
    the browser covers most cases but needs jQuery from Google's CDN.

### Limits that show with real use

13. **The Excel export is slow** and gets slower with every rotation: 22 seconds
    and 6,104 queries for the existing rotation. Rooms without staff are missing
    from the file.
14. **Only the newest rotation is visible.** Creating the next one hides the
    current one from members' home page and menu.
15. **Deleting a member, room or course deletes it from past rotations**, and
    nothing records who changed an assignment.
16. **Room ids 122–128 are hard-coded as guest rooms** in `Stock`. They count
    neither in the totals on the home page nor in the largest exam that can be
    added, while seating does use them. In another faculty they are ordinary rooms.
17. **Objections are accepted after the distribution**, and nobody is told.
18. **There is no import.** The classes in `app/Imports` are stubs, so users,
    courses and rooms are entered one by one.
19. **The interface is only partly Arabic.** Every page declares `lang="en"` and
    none is right-to-left as a whole. Members' schedules have raw column names as
    headings and are wider than a phone screen.
20. **Most write actions have no test.** Of the application's 29 POST, PATCH and
    DELETE routes, 4 are tested on their success path and 22 are never requested.

## Distribution

Changing any of these changes who gets assigned, so it needs a decision, a rule
test and re-recorded snapshots (see "Changing the behaviour" in
[distribution.md](distribution.md)).

### 1. Exactly one person per role per room

Each room gets one room head, one secretary and one observer. The course →
room edge in the network has capacity 1 for every role. The distribution
cannot give a large room two or more observers; an admin can add them by hand
on the room page. (The README used to say "2 observers per room"; that was
never what the code did.)

*Possible fix:* give rooms an "observers needed" count (for example from
capacity or student numbers) and use it as the course → room capacity for
the observer role.

### 2. Fairness relies on heuristics

Max-flow fills as many seats as possible but has no notion of a balanced
load. Spreading work comes from three selection heuristics inherited from
the original code (postponing members already taken, the "first room"
rule, rerouting), described in [distribution.md](distribution.md#the-solver).
They are hard to reason about, and their outcome depends on node order:
members with the most objections first, courses with the most objections
first.

*Possible fix:* min-cost flow with increasing costs per extra assignment
for the same member, or one network with role phases. Either gives an
explicit, testable objective.

### 3. Two definitions of "same time"

- The **network** groups courses on the same date whose exams **overlap**,
  using each exam's own duration, including chains of overlaps. Nobody is
  assigned twice within a group.
- **Saving** copies staff between courses that share a room when the other
  course **starts** within *this* course's duration before or after its
  start (from `Stock::getDisabledAndJoiningRoomsAndCommonCoursesWithTime`).
  This window ignores the other course's duration and is not symmetric.

So two courses can be "at the same time" for one step and not for the
other. In practice this only matters for rooms shared by courses with
different start times.

*Possible fix:* use the overlap groups for both steps.

### 4. One exclusion blocks a whole same-time group

A member who objects to (or, as a doctor, teaches) one course of a
same-time group is kept out of every course in that group. That is what
stops the flow from routing them into the excluded course. The objection
form already records objections for every course at the same date and time,
so this mostly matches what members ask for. But with overlapping exams at
different times it excludes more than they asked.

*Possible fix:* per-member course edges instead of shared group nodes, as
in the single-network design.

### 5. Copying staff into shared rooms: first match wins

When courses around the same time share a room, the members already placed
there for one course are copied to the others with nobody there. Once a
course with members is found, every later course sharing the room is
treated as staffed, even if it is not. The result depends on the program's
database order.

### 6. A role with no assignable member stops the whole distribution

If no room head (or secretary, or observer) can be assigned at all, nothing
is saved and the admin gets a warning. If only *some* seats cannot be
filled, the distribution is saved with those seats empty and reports success.
The admin's home page then lists rooms with a missing role, but only for the
newest rotation and only rooms with fewer than three people.

*Possible fix:* report unfilled seats in the result of each distribution.

### 7. The order of exams at the same time is not fixed

`RotationData` sorts exams by date and time only, as the original queries did.
The database may return exams of the same sitting in any order, and that order
influences who is assigned. On MariaDB, repeated runs in one database nearly
always agree, but a rebuilt copy of the same data often gives another result.
The tests run on SQLite and do not show this.

*Possible fix:* add the id as the last sort key in every query that feeds the
engine.

## Elsewhere in the application

- **Role names are hard-coded Arabic strings** (`دكتور`, `رئيس شعبة الامتحانات`,
  `عميد`, …) compared in controllers, middleware and views. The admin check
  is centralised in `User::isAdmin()`; the rest is not.
- **`Secertary` is misspelled in stored data** (`course_room_rotation_user.roleIn`).
  Renaming it needs a data migration.
- **Views run queries inline** (for example `Rotations/ExamProgram/show.blade.php`
  and the `Stock` helpers it calls), so some pages issue many queries.
- **`Stock` time arithmetic** adds two `strtotime()` timestamps. That only
  works while `config/app.php` uses the `UTC` timezone.
- **Destructive actions are GET links.** `rotations.initExamProgram`,
  `initRoomsInAllCourses` and `initUsersObservationsInAllCourses` delete a
  rotation's program, rooms or observations on a plain GET request, so they
  have no CSRF protection and a crafted link opened by an admin would wipe
  data. They should become POST/DELETE forms.
- **Student distribution** (`RotationsController::distributeStudents`) has no
  tests. Its defects are items 6, 7 and 9 of the [open defects](#open-defects).
