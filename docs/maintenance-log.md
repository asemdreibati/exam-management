# Maintenance log: security, correctness and performance pass

**Period:** September–October 2026
**Branch:** `claude/blissful-keller-aipojo`, based on `new` at `478eb2a`
**Imported from:** `aliabodaraa/Exam_Managment_` (history kept; original authors unchanged)

This log records what was changed, why, and what it means for the people
running and using the system. Each item lists its commit. For how the
distribution works now, see [distribution.md](distribution.md). Known
limitations kept on purpose are in [known-issues.md](known-issues.md).

Sections 1–7 cover the first pass. Later work is added as dated entries
under [Later entries](#later-entries).

## Summary

- Closed privilege escalation and account takeover holes in user management.
- Fixed seven correctness bugs, four of them in the distribution
  (doctors observing their own course, objections leaking through shared
  time slots, missed overlaps, unstable sorting).
- Rewrote the distribution engine and the save step. On a real rotation they
  produce **identical results** with **18 queries instead of ~26,850**
  (about 4.2 s → 0.2 s on SQLite, more on MySQL over a network).
- Added a test suite where there was none: 267 tests covering access rules,
  distribution rules, invariants, the endpoint, and 226 recorded scenarios.
- Removed personal data from the repository's current files.

## 1. Security

| Commit | Change | Why |
|---|---|---|
| `4c47e17` | Removed `data/*.sql` and ignored `data/*.sql`. | The dumps held real staff names, emails and password hashes, publicly. |
| `55061ef` | `AdminAccess` reads the route user safely; admin check moved to `User::isAdmin()` (`User::ADMIN_TEMPORARY_ROLES`). Unauthorized requests get 403 instead of 404. | Non-admins opening courses, rooms or rotations pages hit an "undefined index" error. |
| `c8c4c54` | New `adminOnly` middleware on create/delete/activate user, teaching courses and bulk observation reset. `adminAccess` (own account or admin) on profile edit/update and on rotation objections. | Any logged-in user could create, delete or deactivate accounts, change teaching assignments, reset everyone's quota, and edit other users' profiles and objections. |
| `b2fe73b` | `UsersController::store/update` save only whitelisted fields. Non-admins can change only their email and username. Passwords change only through old/new/confirm on your own account, checked with `Hash::check`. | `temporary_role` and `password` were mass-assignable from the request, so any user could make themselves admin or overwrite another user's password. |
| `6e5d2a2` | `UserAuthorizationTest` (and a working `UserFactory`, SQLite test config). | Locks in the rules above. |

## 2. Correctness

| Commit | Change | Why |
|---|---|---|
| `27daba6` | `.env.example` has an empty `APP_KEY`. | `APP_KEY=cp .env.example .env` stopped the app from booting. |
| `e824882` | Restored the Spatie permission tables migration under its original name. | It was never committed; deleting a user failed on a fresh database. Existing databases skip it. |
| `67ec2ec` | Objection buttons on the exam program page pass the user. | Rendering the page threw a missing-parameter error. |
| `1c426ca` | Saving a distribution runs in one transaction. | A failure part-way left a half-saved distribution. |
| `06cb910` | Sort comparators return `<=>`. | Boolean comparators are deprecated and unreliable; results unchanged on PHP 8. |
| `7f1dbb4` | Doctors are excluded from the courses they teach. | The helper returned a nested array, so the exclusion never matched. |
| `698c2b0` | A member who objects to (or teaches) one course of a same-time group is kept out of the whole group. | The flow could route them into that course through another course in the group; this happened in 13 of 25 random test scenarios. |
| `05cb026` | Overlapping exams are grouped by tracking the group's latest end time. | Only neighbouring exams were compared, so an exam overlapping a non-adjacent one could double-book a member. |
| `28c713d` | Distributing a rotation that already has assignments is refused with a warning. | It failed with a 500 on duplicate rows. |
| `7224f24` | `composer.json` requires PHP `^8.1`. | The code needs 8.1 (enums, readonly properties); the old constraint allowed installing on PHP 7.3/8.0. Lock file: same package versions. |

## 3. Distribution engine and performance

The work kept the original behaviour exactly, apart from the fixes above,
and proved it at every step.

| Commit | Step |
|---|---|
| `a8708ae` | Extracted the three role passes from the controller into a `MembersDistributor` service. Added `MaxFlow::resetState()` because the algorithm kept state in static properties. |
| `6c6355d` | Renamed the original engine to `LegacyMaxFlowMembersDistributor`; added realistic (`large`) and contention-heavy (`tight`) test scenarios. |
| `c44df7a` | Added the optimized engine (`RotationData`, `RoleNetworkBuilder`, `FlowNetwork`, `AugmentingPathSolver`, `SelectionState`). A parity test required identical output to the original on 228 scenarios, including ones exercising rerouting and the first-room rule. |
| `bc1ade0` | Switched the app to the optimized engine. |
| `f59e313` | Moved the original save code into `LegacyDistributionWriter`; added endpoint tests. |
| `1f30eee` | Added the bulk `DistributionWriter`; a parity test required identical saved rows on 53 scenarios, most of which copy members into shared rooms. |
| `1a2c77d` | Switched to the bulk writer; dropped the 6-minute `max_execution_time` override. |
| `40cbebf` | Recorded the original implementation's results for 226 scenarios as fixtures (`DistributionSnapshotTest`). The original and the optimized code both match them. |
| `07f3bde` | Removed the original implementation (`app/Http/Controllers/MaxFlow`, the legacy classes and parity tests); the role enum is now `App\Services\Distribution\MemberRole`. |

### Measurements

Real rotation 30 (67 courses, 662 course rooms, 28 rooms), in-memory SQLite.
The real data was used only locally for this measurement; it was not committed.

| | Original | Now | Output |
|---|---|---|---|
| Distribute | 3.10 s, 15,121 queries | 0.19 s, 12 queries | identical |
| Save | 1.14 s, 11,732 queries | 0.02 s, 6 queries | identical rows |

Pure SQL time was a few percent of the original total; the rest was
Eloquent overhead per query and matrix scans. On MySQL every one of the
~26,850 queries also paid a network round trip.

### Why not port to another language

Discussed during the work: rewriting in NestJS, Spring or C++ would not have
fixed any of the problems above, which were missing authorization, logic
bugs, and queries inside loops. The problem is small (a few hundred nodes);
PHP solves it in milliseconds once the data is loaded up front.

## 4. What users will notice

- Distribution finishes in about a second instead of minutes.
- Non-admins get **403** on admin pages and actions (previously 404, or a
  crash, or the action succeeded).
- Non-admins can no longer change their own role, quota, faculty or
  property through the profile form.
- Doctors are no longer assigned to observe exams of courses they teach.
- Members are no longer placed in a course they objected to, nor in two
  overlapping exams.
- Running the distribution twice shows a warning instead of an error page;
  reset the observations first.

The last three points can change who is assigned compared with earlier
runs; those earlier assignments broke the rules.

## 5. Actions needed outside the code

1. **Change the exposed passwords.** The SQL dumps with password hashes are
   still in the git history of both this repository and
   `aliabodaraa/Exam_Managment_`. Everyone in them should change their password.
2. **Purge the dumps from history**, keeping all commit authors (corrected
   2026-12-22). Every published branch holds them, not only `new`, so all
   branches must be rewritten together. In a fresh clone, with `git-filter-repo`
   2.47 or newer:
   ```
   git filter-repo --sensitive-data-removal --invert-paths --path data
   git log --oneline --all -- data        # must print nothing
   git push --force --mirror origin
   ```
   Stop if the first command reports an error: `--mirror` deletes branches on
   GitHub that the clone does not have.
   - Then ask GitHub Support to remove the cached views of the old commits;
     until they do, anyone who knows a commit hash can still open it. Give them
     the "First Changed Commit(s)" the tool printed, never the data itself.
   - Delete every old clone and clone again. Pushing from an old clone brings
     the dumps back.
   - Commit hashes change, including those in this log.
     `.git/filter-repo/commit-map` lists old and new hashes.
   - `aliabodaraa/Exam_Managment_` held the same dumps when this copy was made in
     October and needs the same.

   Making the repository private until this is done stops further exposure.
   The steps were rehearsed on a local copy: no dump left on either branch,
   authors and current files unchanged.
3. **Deploy on PHP 8.2 or newer** (Laravel 12; see
   [upgrade-laravel-12.md](upgrade-laravel-12.md)).
4. **Run `php artisan migrate`.** Existing databases already have the
   permission tables, so the restored migration is skipped.
5. **Check one real distribution in production** (or a copy) for timing and results.

## 6. Follow-ups

- ~~**Upgrade Laravel.**~~ Done 2026-10-04: Laravel 12 (see below).
- **Rooms with several observers.** The model gives exactly one person per
  role per room.
- **Distribution behaviour** (rooms with several observers, explicit
  fairness, one definition of "same time"): kept as is for now by decision
  of 2026-10-04 and documented in [known-issues.md](known-issues.md).
- **Explicit fairness and priorities.** A single network with role phases,
  or min-cost flow, could replace the heuristics with a clear objective.
  That is a deliberate behaviour change, done by re-recording the snapshots
  (see distribution.md).
- **Unify the two "same time" definitions** used by the network and by the
  shared-room step.
- **Clean up remaining controller code** (`Stock`, views with inline queries).

## 7. Running the tests

```
composer install
cp .env.example .env && php artisan key:generate
vendor/bin/phpunit
```

Tests use in-memory SQLite and need no database server. Every push also runs them
on GitHub, with several versions of PHP and on MySQL and MariaDB; see the
[README](../README.md#-installation-and-development).

## Later entries

A commit cannot name itself, so an entry gets its commit with the next change of
this file. Until then, `git log -S "<title>" -- docs/maintenance-log.md` finds it.

### 2026-10-04: documentation rule and known issues

Commit: `9895904`

- Added `CLAUDE.md` with the working rules for this repository. Every change
  is documented as part of the change: a maintenance-log entry, updates to
  the docs it affects, and a commit message that explains why.
- Added [known-issues.md](known-issues.md). By decision, the distribution
  behaviour stays as it is for now: one person per role per room, heuristic
  fairness, two definitions of "same time", group-wide exclusions, and
  "first match wins" when copying staff into shared rooms. Each item lists
  a possible fix.
- Decided: upgrade to Laravel 12 (PHP 8.2+). The SQL dumps stay in the git
  history for now; the owner will purge them (steps in section 5).

### 2026-10-04: pages that crashed on Linux; page smoke tests

Commit: `2c5b871`

- `RotationsController` loaded `rotations.index`, `rotations.create` and
  `rotations.edit`, but the folder is `resources/views/Rotations`. That works
  on case-insensitive filesystems (Windows, macOS) and crashes on Linux
  servers. The view names now match the folder.
- Removed the `rooms.show` route and `RoomsController::show()`: the view never
  existed and nothing linked to it, so the route could only return an error.
- Added `PageSmokeTest`: every page renders for an admin on a rotation with a
  saved distribution, the observations export downloads, and login works
  with username or email (and rejects a wrong password). It is the baseline
  for the Laravel upgrade.
- Found while listing routes: three "reset" actions delete data on a GET
  request. Added to [known-issues.md](known-issues.md).

### 2026-10-04: removed laravelcollective/html

Commit: `e7340d6`

- The package is abandoned and has no release for current Laravel. It was used
  only for four delete forms (`layouts/partials/popUpDelete`,
  `users/edit_user_courses`, `courses/add_user_courses`). They are now plain
  Blade forms with `@csrf` and `@method('DELETE')`, posting to the same routes.
- The teaching-course delete form passed its route parameters nested one level
  too deep. The plain form passes `['user' => …, 'course' => …]` directly.
- Covered by a new smoke test asserting the delete forms point at the delete
  routes. No visible change for users.

### 2026-10-04: removed unused Livewire

Commit: `1c6de0e`

- `livewire/livewire` 2 was installed for one `Search` component that rendered
  a view that does not exist; its route and Blade include were commented out.
  Removed the component, the commented lines and the package, so it doesn't
  have to be carried through the Laravel upgrade. No visible change.

### 2026-10-04: upgraded to Laravel 12

Commit: `8e72cc3`

- Laravel 8.83 → **12.69**, PHP requirement **8.2+**. `composer audit` went from
  78 advisories to none. Full details and deployment steps are in
  [upgrade-laravel-12.md](upgrade-laravel-12.md).
- Replaced `fruitcake/laravel-cors` with Laravel's built-in CORS middleware,
  moved to Spatie Permission 6 (middleware namespace, default config, migration
  refreshed under the same name), and Sanctum 4.
- Passwords use the `hashed` cast instead of a mutator that always re-hashed,
  so framework code that stores an existing hash can no longer hash it twice and
  lock users out. A test checks that existing production hashes (bcrypt cost
  10) still log in and survive saving the user.
- Tests moved to PHPUnit 11 (static data providers, attributes).
- **Operators:** run on PHP 8.2+, clear `bootstrap/cache/*.php` after deploying,
  then `php artisan optimize:clear`. No database changes.

### 2026-10-04: controller class names match their files

Commit: `d2573b6`

- `roomsController` and `rotationsController` are now `RoomsController` and
  `RotationsController`, matching their filenames. Composer's optimized
  autoloader skipped them with a PSR-4 warning; they only loaded because PHP
  class names are case-insensitive. No visible change.

### 2026-12-22: corrections to the Laravel 12 upgrade

Commits: `1e73478`, `29944b3`, `334a0fc`

Found by installing the project from scratch on PHP 8.3 and MariaDB. Details in
[upgrade-laravel-12.md](upgrade-laravel-12.md#corrections-2026-12-22).

- **The project could not be installed on PHP 8.2 or 8.3**, although the docs
  said 8.2+. The lock file had been resolved on PHP 8.4 and held seven packages
  that need a newer PHP. `composer.json` now sets `config.platform.php` to 8.2.0
  and the lock file is updated within the same version constraints
  (Laravel 12.69 → 12.77).
- **Security updates.** `composer audit` listed 86 advisories published since
  October in 14 packages; after the update it lists none.
- **The rooms page crashed on Linux** ("class App\Models\room not found"): one
  import had the wrong letter case. The page smoke test had missed it, so
  `ClassNameCaseTest` now checks the spelling of every reference to an
  application class.
- **`php artisan migrate` failed on the existing database**: it has the
  permission tables but no record of their migration (added in `e824882`, whose
  entry above wrongly says such databases skip it). The migration now does
  nothing when the tables exist, and a test covers it.
- Checked: the full test suite on PHP 8.3; the migrations and every page on a
  local copy of the existing database; the documented production deployment
  in a clean copy on MariaDB 10.11; on PHP 8.2, that every application file
  parses and the application boots (the suite itself was not run on 8.2).
- **Operators:** run `composer install`, `php artisan migrate` and
  `php artisan optimize:clear`. The migration only adds its own record.

### 2026-12-22: readiness review and open defects

Commit: `28e5c0f`

- Used the whole system in a browser from an empty database (create rooms,
  courses and a rotation, seat students, choose and distribute members, export),
  had a second, independent run try to disprove the findings, and recorded what
  was confirmed as [open defects](known-issues.md#open-defects). None of them was
  fixed at that point. The entries below do that, and the list shows what is open.
- Corrected statements in the docs that turned out to be wrong: an admin can add
  extra observers by hand; missing roles are listed on the admin's home page;
  the result of a distribution is not guaranteed to be the same on every
  database; and the steps for purging the SQL dumps (section 5), which would have
  left them in the history of the other branch.
- Test coverage of `app/`, without the snapshot scenarios: 63% of lines overall,
  93% of the distribution engine, 49% of the controllers.

### 2026-12-22: pages work without a rotation

Commit: `3f943cf`

- Every page failed until a rotation existed, including the page that creates
  one, because the menu read the latest rotation without checking for it.
  Deleting the only rotation had the same effect. The menu, home page, user list
  and profile now work without one, and an admin's home page says what to do
  first: add rooms and courses, then a rotation.
- `NoRotationYetTest` opens every page that does not belong to a rotation, as an
  admin and as a member, with no rotation in the database.

### 2026-12-22: departments and admin tools no longer tied to one database

Commit: `0a1ccb6`

- The user forms offered three fixed departments with ids 1, 2 and 3. Where
  those ids do not exist, choosing one ended in a database error. The forms now
  list the departments in the database, as the course forms already did, and
  "none" can be chosen again. An unknown department or faculty is refused with a
  message.
- The user list showed the activation switch and the "set observations" form
  only to an account called `admin` or to the dean, while the server allowed
  every admin. Every admin now sees them.
- **Users will notice** department names as they are stored, not the three short
  names the form used to show.

### 2026-12-22: setup command for a new installation

Commit: `5f2ae58`

- `php artisan exam:setup` creates the faculty, its departments and the first
  admin. Until now all three had to be inserted in the database by hand. It asks
  for each value; `--faculty`, `--department`, `--username` and `--email` answer
  in advance. The password is typed hidden, or generated and shown once when left
  empty. It refuses to run when an admin already exists.
- `FirstRunTest` goes from an empty database to the first rotation through the
  same pages an admin uses.
- **Operators:** nothing to do on an existing installation.

### 2026-12-22: the last admin stays

Commit: `bebae25`

- Deleting the last admin, or changing their temporary role to one without
  admin rights, is refused with a message. Either used to leave a system nobody
  could manage, with no way back except the database.

### 2026-12-22: rotations with any name and year, and editing them

Commit: `b7f9dbf`

- A new rotation always got the current calendar year and one of three fixed
  names. January's session created in December was therefore refused or stored
  under the old year. The name is now free text (the three names are
  suggestions) and the year is a field, filled in from the start date. A name can
  still be used only once a year, and a year can hold any number of rotations.
- Editing works again. `update` still held a debugging `dd()`, a validation rule
  that could never pass, and a year field the browser did not send; the edit
  button had been commented out. New dates are refused when they would leave
  exams of the program outside the rotation.
- Both forms share `Rotations/form_fields.blade.php` and `RotationRequest`.
- **Users will notice** the edit button in the list of rotations, and that the
  start date may now be in the past.

### 2026-12-22: every student gets a seat when the building has one

Commit: `2816345`

- Seating moved from the controller to `app/Services/Seating` and is described in
  [seating.md](seating.md). Its rules stay as they were, except:
  - Students were left out although there were free seats. An exam of year 4 or 5
    used half of each room even when that was not enough (90 students, 90 free
    seats, 55 seated), and an early exam could spread over all rooms while the
    next one at the same time got none. Rooms are now used fuller when students
    would otherwise have no seat, and only then.
  - Two overlapping exams could get the same room: the check missed a longer exam
    that was still running, and refused rooms whose exam was already over. It now
    compares the full periods of both exams. The pages for editing an exam's rooms
    use the same rule.
  - The old seats are replaced in one transaction, so a failure cannot leave a
    half-seated rotation.
- Removed helpers nothing called: `Stock::isAvailableRoom`,
  `Stock::getDisabledUsersInSpesificCourse`, `Stock::getUsersInSpecificRotation`.
- Checked on a local copy of the existing data: both rotations get exactly the
  seats they already had, with 7 queries instead of 6,385 (5.1 s → 0.02 s). On 600
  random programs, no room is double-booked and the students without a seat drop
  from 98,698 to 81,359 (these programs are overcrowded on purpose).

### 2026-12-22: exams without enough seats are named

Commit: `6c66d2e`

- The distribution of students always reported success, even with students left
  without a seat. It now warns, naming each exam and how many are left out, and
  says what to do.

### 2026-12-22: rooms with staff are not removed by accident

Commit: `5d608b0`

- Seating the students again, or resetting the rooms, deleted every staff
  assignment with them. Both buttons are hidden once staff are assigned, but a
  page left open in another tab still sent the request. The server now refuses
  and asks to reset the staff first.

### 2026-12-22: a new exam is checked before it enters the program

Commit: `f6fa8e0`

- Only the course name, duplicates and the largest number of students were
  checked, so an exam could be added outside the rotation, without students or
  without a time. The server now checks every field, shows the message next to it
  and keeps what was entered.
- The date field is limited to the rotation by the page itself. The script that
  did it only worked after a click and with jQuery loaded; it is deleted.

### 2026-12-22: the Excel file of observations is fast and complete

Commit: `5506b12`

- The export looked up every name separately and searched all assignments again
  for every room, including rooms of other rotations. It now needs 2 queries
  instead of 6,103, and 0.4 s instead of 45 s for the existing rotation (measured
  one after the other on the same machine).
- **Users will notice** that rooms nobody is assigned to are now in the file, with
  empty staff cells. They were left out, so a missing assignment could not be
  seen there.
- Compared cell by cell with the previous file of the existing rotation: same
  layout, styles, rooms, students and names. Only exams held at the same time
  can come in another order; they are now always in course order.
- Removed an unfinished export of a single day: no route led to it and its class
  does not exist.

### 2026-12-22: names in the Excel file cannot run as formulas

Commit: `c4d796f`

- Members can change their own user name, and a name such as `=HYPERLINK(…)` was
  written to the observations file as a formula, which Excel runs on the
  computer of the admin who opens it. Text starting with `=` now stays text.

### 2026-12-22: exams appear under their own study year

Commit: `b9a39bc`

- Two exams of the same year on one day shifted every later exam of that day one
  column to the right, on the exam program page and both objection pages. The
  table now has one cell per study year, which can hold several exams, sorted by
  time. The objection pages share their form.
- The delete button of an exam without rooms was shown to members, who got a 403
  when using it. Only admins see it now.
- On the objection pages a click on a course name selects it, as the checkbox
  does.
- The program page loaded every staff assignment of the rotation several times
  just to decide which buttons to show; it now asks the database a yes/no
  question once.

### 2026-12-22: the page of an exam shows its own date and all its rooms

Commit: `beda9cf`

- It showed the date and time of the first rotation the course ever belonged to.
  From the second rotation on, that was the wrong exam.
- Rooms without staff were missing from the page, and a course with no staff at
  all gave an empty page. Every room is listed now, so an admin can open an
  unstaffed one and assign somebody.
- A course that is not in the rotation gives a 404 instead of a page with
  another rotation's data.

### 2026-12-22: assignments can be changed on the last day of a rotation

Commit: `0396858`

- The edit and reset buttons disappeared on the morning of the last exam day, so
  an observer who fell ill that day could not be replaced. A rotation now counts
  as over from the day after its end date.

### 2026-12-22: missing seats stay visible in the exam program

Commit: `f13b96e`

- The warning after seating disappears with the next click, and later nothing
  showed that some students have no seat. The program page now shows admins
  "طلاب بلا مقعد" with the number next to each such exam, until there are enough
  seats. It also covers rooms changed by hand afterwards.

### 2026-12-22: limit on failed logins, and a reason on the form

Commit: `e594277`

- Passwords could be guessed without any limit: 100 wrong ones in 22 seconds were
  all accepted for checking. Five failures in a minute now block that account for
  the rest of the minute, for the address they came from. One address can send
  the form 60 times a minute. See [accounts.md](accounts.md).
- A wrong password returned an empty form without a word. The form now says why
  and keeps the username.
- "Remember me" (its checkbox is commented out) wrote a cookie that Laravel could
  not read. The helper is replaced by Laravel's own setting, 30 days as before,
  in `config/auth.php`.
- Signing in now goes through Laravel's own `Auth::attempt`. If `BCRYPT_ROUNDS`
  is ever changed, each password is re-hashed at the next login; with the present
  setting stored passwords stay as they are.
- **Operators:** behind a reverse proxy, set its address in `TrustProxies`, or all
  visitors share one limit.

### 2026-12-22: changing a password is checked and says what went wrong

Commit: `ea48480`

- The password had to be changed inside the profile form. Leaving one of its
  three fields empty saved the profile, reported success and kept the old
  password. It has its own form now, below the profile, with an error at the
  field concerned.
- New passwords need at least 8 characters, also for accounts an admin creates.
  Until now one character was enough. Existing passwords keep working.
- The fields showed the password while typing, and a space at its start or end
  was removed before saving but not when signing in. Both are fixed.
- The cancel link of the profile form was not closed, so everything after it
  would have been part of the link.

### 2026-12-22: a new password signs out the other devices

Commit: `3f82bad`

- Somebody already signed in with a stolen password stayed in after its owner
  changed it. Sessions now end with their next click once the password of the
  account has changed; only the one that changed it stays open.
- **Operators:** nothing to do. Sessions open at the time of the update continue.

### 2026-12-22: a forgotten password can be replaced

Commit: `f0056f9`

- Nobody could help a member who forgot their password; the account had to be
  deleted, which also deletes its past observations. Admins now set a new one at
  the end of the member's "تعديل" page, and the login page says whom to ask.
- `php artisan exam:reset-password <username or email>` does the same on the
  server, for an admin nobody else can help.
- **Users will notice** the password form on the page of every account they may
  edit. Admins need the current password only for their own.

### 2026-12-22: resets cannot be triggered by a link

Commit: `688b10e`

- Resetting the program, the rooms or the staff of a rotation was a plain link. A
  page elsewhere, or a message with that address, could have wiped a rotation as
  soon as a signed-in admin opened it. The three are now forms with Laravel's
  protection against that (CSRF), and opening the address does nothing.
- The three confirmation dialogs were copies of each other and are one now,
  `layouts/partials/popUpReset.blade.php`. No visible change.

### 2026-12-22: what an inactive member can do

Commit: `e85b053`

- The docs called `users.is_active` a deactivated account. It only says whether a
  member takes part in invigilation; an inactive member is meant to sign in and is
  told so on the home page. Corrected in [distribution.md](distribution.md) and
  [known-issues.md](known-issues.md); explained in [accounts.md](accounts.md).

### 2026-12-22: tests run on GitHub with every push

Commits: `1eb3053`, `2321100`

- `.github/workflows/tests.yml` runs all tests on PHP 8.2, 8.3, 8.4 and 8.5 with
  SQLite, and with PHP 8.3 on MySQL 8.4 and on MariaDB 10.4, the server of the
  existing installation. Until now they ran only by hand, on whatever PHP was
  installed. The wrong PHP requirement of October went unnoticed for that reason.
- The first run found two defects that only MySQL shows; they are the next two
  entries.
- `phpunit.mysql.xml` runs the tests on a MySQL or MariaDB server, in a database
  called `exam_tests`. The name is fixed because the tests empty the database.
  The 226 recorded distributions are left out there; see
  [known-issues.md](known-issues.md#7-the-order-of-exams-at-the-same-time-is-not-fixed).

### 2026-12-22: the database can be created on MySQL 8.4

Commit: `36fa9c7`

- `php artisan migrate` stopped halfway on MySQL 8.4 (error 6125). Two foreign keys
  refer to columns that were unique only in another order, which MySQL refuses
  since that version. MariaDB and older MySQL versions accept it. The migrations
  create the missing unique keys now.
- **Operators:** run `php artisan migrate` after updating. It adds the two keys to
  an existing database, which works without them but could not be moved to
  MySQL 8.4: loading its dump there stopped with the same error. On a copy of the
  existing database, the distribution returned the same result before and after.

### 2026-12-22: the distribution finds heads of rooms and secretaries on MySQL

Commit: `65209fb`

- On MySQL, distributing the members always ended with the warning that there are
  not enough heads of rooms, and the users page listed everybody as an observer.
  The boxes ticked for a member are stored as JSON and were looked up by comparing
  the text, which only works on MariaDB, where JSON is plain text. The existing
  installation uses MariaDB and was not affected.
- `Rotation::roomHeads()` and `Rotation::secretaries()` are the only definition of
  these two roles now. On MariaDB they return the same members in the same order as
  before, on the existing data and on 40 random rotations.
- The users page works these lists out once instead of once per member.

### 2026-12-22: password hashes no longer reach the browser

Commit: `0fb010f`

- The page of a room in the exam program carried the complete users table in its
  source, for its member search: password hashes, "remember me" tokens and email
  addresses. Only admins can open that page, but a saved copy or the cache of a
  shared computer was enough to get them. It holds names and ids now.
- A test opens every page and fails if one contains a password hash or a token.
- **Operators:** the passwords have to be changed anyway because of the published
  dumps (see "Actions needed outside the code"); do it after this update.

### 2026-12-22: no warning on PHP 8.5

Commit: `9a7b6e7`

- `config/database.php` used a constant that PHP 8.5 deprecates. The configuration
  is read before Laravel handles errors, so on a server that displays them the
  warning would have been printed above every page. The new name is used there.
- The tests now name the source of a deprecation instead of only counting it.

### 2026-12-22: pages no longer ask for files that do not exist

Commit: `aaf0ded`

- Every page asked for a stylesheet and a picture that are not in the project, and
  the login page for a second copy of its stylesheet. The server starts the whole
  application to answer each of these with "not found", so every page cost two or
  three extra requests. No visible change.

### 2026-12-22: no names of another faculty in a new installation

Commit: `e4fa00f`

- The first admin of a new installation got a misspelled Latakia as their city,
  because that was the default of the column. It is empty now. Existing databases
  keep their default; every form asks for the city anyway.
- The dialog with the names of all members was titled with one particular faculty.
  It shows the faculty of the installation.

### 2026-12-22: the delete button of the members table works

Commit: `a599eb6`

- The button "حذف" in the table of the members page only darkened the page. The
  page contains a second dialog for the same member, in the list of all names, and
  the browser opened that one inside its closed parent. The dialogs of the list
  have names of their own now, so members can be deleted from both places. The
  original code had the same fault.
- With an odd number of members, the list of names showed one of them twice.
- A test checks on every page that each button opens exactly one dialog.

### 2026-12-22: "رئيس قاعة" spelled correctly in the observations

Commit: `d60b237`

- The table of a member's own observations said "رئيس فاعة".

### 2026-12-22: no script errors for visitors who are not signed in

Commit: `24ad466`

- The scripts of the page frame looked for a button and an indicator that only
  signed-in users have, and stopped with two errors on the start page. No visible
  change; the console of the browser is clean now.

### 2026-12-22: changing a room by hand is safe

Commit: `1da5229`

Found with the first tests of this page; the faults are as old as the page.

- **Changing the staff or the students of a room also changed earlier rotations.**
  The number of students was written to every rotation in which the exam was in the
  same room. Existing data: 14 such pairs of exam and room.
- **Replacing a member failed with an error** when the room was shared with another
  exam and a third exam took place elsewhere at the same time, or when an earlier
  rotation had the same exam in the same room. Half of the change was saved, so
  the two exams in one room had different staff.
- **Adding an exam to a room of another exam** without ticking a head removed the
  staff of both.
- The change is now one transaction for all exams in the room at that time, and
  touches nothing else. The number of students has to be between 1 and the places
  in the room, and nobody can have two roles in it; otherwise the page says so.
- **Operators:** numbers of students in earlier rotations that were changed this
  way cannot be recovered from the database, only from a backup.

### 2026-12-22: rooms and courses are checked when they are changed too

Commit: `3705442`

- Editing had weaker rules than creating. A course could take the name of another
  one, although exams are added to the program by name; an empty name ended in an
  error page. Creating and editing use the same rules now, with messages in Arabic.
- The places of a room were checked as text, so "-5" was accepted. They have to be
  whole numbers between 1 and 1000, the extra places between 0 and 1000.
- A room without extra places could not be edited without inventing a number for
  them (22 of the 28 rooms in the existing data).
- After a refusal, the forms keep the year, the semester and the departments. They
  used to jump back to the first year, which was easy to save by mistake.

### 2026-12-22: the courses a member teaches are really saved

Commit: `aae668e`

The distribution keeps doctors away from the exams of the courses they teach, so
a course that is missing here puts a doctor into the exam of their own course.

- **A mistyped course name was answered with "created successfully"**, and nothing
  was saved. The page now says that the course is not in the list.
- Adding a course a second time, and saving the page with no box ticked, ended in
  an error page. Both are answered with a message now.
- A course without "theory" or "practice" was left unchanged without a word. The
  page asks for one of them, or to remove the course with its delete button.
- **Admins:** check the courses of the doctors once. A name that was mistyped in
  the past was never stored.

### 2026-12-22: choosing the rooms of an exam touches only the rooms that change

Commit: `fc639a6`

- Saving the page deleted all rooms of the exam, with their staff, and wrote them
  again. If a room had been deleted in the meantime, the request failed in between
  and the exam lost its rooms, students and staff.
- Only rooms that are added or given up are written now, in one transaction. A
  room that no longer exists is ignored.
- The message for a page without a chosen room asked for a course; it asks for a
  room now.

### 2026-12-22: objections are not lost any more

Commit: `b37608e`

- **Changing objections could delete all of them.** The old ones were removed
  before the new ones were checked. If one of the exams had left the program since
  the page was opened, the member saw an error page and had no objections left, so
  the distribution could put them where they cannot come.
- Submitting the first form a second time, for example after the "back" button,
  ended in an error page. The new objections are added to the earlier ones now.
- **Members:** after the first form, the page with the saved objections opens. It
  used to show an empty form again.
- **Admins:** a member who reports an error page while changing objections before
  this date should check their list.

### 2026-12-22: the list of initial members is saved completely or not at all

Commit: `0206453`

- Changing the list deleted it first and saved the members one by one. If one of
  them had been deleted since the page was opened, an error page followed and the
  rest of the list was missing. The list decides who can become head of a room or
  secretary, so the distribution would have had too few of them.
- Submitting the first form twice ended in an error page. The later list replaces
  the earlier one now.

### 2026-12-22: an exam that gets a used room also gets its staff

Commit: `6ea59be`

- When a room that another exam uses at the same time was ticked in the list of
  rooms, the page of that room showed no staff for the new exam. Saving the number
  of students there removed the staff of the other exam. The exam now gets the
  members who are in the room, so the page shows them and saving keeps them.

### 2026-12-22: the page of a room lists everybody who is in it

Commit: `f70dde5`

- The page always left out the first user account, on the assumption that it
  belongs to the head of the exam division. If that person invigilated, they were
  missing on the page, and saving any change removed them from the room. The page
  now leaves out whoever is head of the exam division today, unless they are in the
  room. Existing data: the first user is the head of the division and has never
  been assigned to a room, so nothing was lost there.

### 2026-12-22: the number of students in a room is checked against current data

Commit: `f760752`

- The page of a room offers only possible numbers, but they may be outdated when
  two admins work at the same time. When saving, the number may not exceed the
  places that other exams leave free at that time, nor the students of the exam who
  have no seat in another room. Otherwise the page says how many are possible.

### 2026-12-22: every action that changes data has a test

Commit: `1e1222d`

- A comparison of all routes with the requests of the test suite showed 16 actions
  that were never tested on their success path. The entries above come from
  testing them; resetting rooms, deleting an exam or a rotation, and setting the
  number of observations needed no change.

### 2026-12-22: nobody is put in two rooms at once by hand

Commit: `e8a3b0d`

- The page of a room already disabled members who are in another room at that time,
  but a page that was opened earlier could still save one. The server checks it now
  and names the members.
- In a program without breaks between the exams, a member can be assigned to one
  exam and to the next one that starts when it ends. The page showed such a member
  as ticked but disabled, and saving removed them from the room. They can be kept
  or chosen now. Existing data: no such case, the sittings have breaks.
- New section [Changes by hand](distribution.md#changes-by-hand) with the rules for
  these pages. Still open in known issue 8: objections, own courses and inactive
  members.

### 2026-12-22: an exam with staff is not deleted, and two admins can act at once

Commit: `e266426`

- The button for deleting an exam disappears once its rooms have staff, but a page
  that was opened earlier could still delete the exam and its staff. The server
  refuses now, as it does for the rooms: reset the staff first.
- Two admins who distributed, seated or reset at the same moment often got an error
  page, although one of the two changes had been saved. The second one now waits for
  the first and gets the right message.
- Checked with two signed-in admins who send their requests at the same moment, on
  MySQL 8.4 and MariaDB: an error page in 31 of 64 tries before, in none of 96 now.

### 2026-12-22: crowded sittings get the rooms that fit best

Commit: `21fa6d4`

- "Every student gets a seat when the building has one" (above) was not quite true.
  With a hall of 100 and a room of 10, an exam of 10 could take the hall, and 90
  students of the next exam had no seat. And one crowded sitting in the morning
  packed the exams of the afternoon too, when others linked them.
- Exams that do not all fit are now arranged by start time, the largest first, in
  the rooms that waste the fewest seats, and then spread out again as far as they
  can (rule 5 in [seating.md](seating.md)). Sittings that fit without this keep
  their rooms: both existing rotations get exactly the seats they had.
- Measured on random programs in which everybody can have a seat, counting how often
  students were left out all the same:

  | | Programs | Before | Now |
  |---|---|---|---|
  | One sitting in 28 rooms, needs 90% of the seats | 1,127 | 50 | 0 |
  | One sitting in 28 rooms, needs 95% of the seats | 911 | 405 | 0 |
  | One sitting in 8 rooms, needs 85% of the seats | 9,367 | 3,450 | 20 |
  | A day with 6 to 14 exams in 10 rooms | 4,851 | 1,592 | 71 |

### 2026-12-22: a doctor on the list of members can be switched on

Commit: `bcf4480`

- Switching a doctor on in the users list also puts them on the list of members of
  the newest rotation, as a head of a room. If they were on it already, the button
  ended in an error page and never worked. Now their entry is updated.

### 2026-12-22: the label of the new password belongs to its field

Commit: `e0747ac`

- The form for changing a password and its first field had the same id. A click on
  "كلمة المرور الجديدة" now goes to the field, and screen readers read it out.

### 2026-12-22: a switched-off room stays in its exams until it is unticked

Commit: `e3c5ca2`

- The page with the rooms of an exam showed a warning sign instead of a box for a
  room that is switched off. If the exam used that room, saving the page removed it
  with its students and staff, although the admin had only added another room. The
  room keeps its ticked box now, next to the sign.

### 2026-12-22: docs brought in line with the code

Commit: `7be4d9c`

- The table in [accounts.md](accounts.md#who-may-do-what) said that members see only
  their own data. Every member can see the email address, role and assignments of all
  others, also as an Excel file, as in the original application.
- **For the faculty to decide:** whether members should see that. accounts.md says
  what to change if not.
- Every entry of this log names its commit now. Closed known issue 20 and added the
  scripts that need the Internet.

### 2026-12-22: check of the whole application after these changes

- Walked through the application in a browser, from an empty database to an empty
  one: setup, rooms, courses, members, rotation, exams, seats, objections, staff,
  replacing an observer, Excel file, resets, deleting. All 45 steps work, with the
  same result on MySQL 8.4 and MariaDB 10.11 and without script errors.
- All tests pass, here and on GitHub (PHP 8.2 to 8.5, SQLite, MySQL 8.4 and MariaDB
  10.4): 279, and 226 recorded distributions on SQLite. The recorded distributions
  did not change in this round.
- **Not done:** an independent security test. It should come before the application
  can be reached from the Internet.
