# Accounts and signing in

## Who may do what

| Account | Rights | Decided by |
|---|---|---|
| Admin | Everything | `temporary_role` is `رئيس شعبة الامتحانات` or `عميد` (`User::isAdmin()`) |
| Member | Change: own name, email, password and objections. See: the exam program, and of all members the email, role, city and observations, also as an Excel file | every other account |

The middleware `adminOnly` lets only admins through. `adminAccess` also lets a
member act on their own account, when the address contains their `{user}`.

That members see each other comes from the original application. To end it, put the
routes `users.index`, `users.show`, `users.profile`, `users.observations`,
`users.search` and `observations.export` behind `adminAccess` in `routes/web.php`;
members can then still open their own pages. The link "المستخدمين" in the menu has
to be hidden from them as well.

The last admin cannot be deleted or lose the admin role.

"Active" (`users.is_active`) says whether a member takes part in invigilation: only
active members are observers in a new distribution. It is **not** a lock, and an
inactive member can still sign in.

## Signing in

- With the username or the email.
- Five wrong passwords in a minute block that account for the rest of the minute,
  for the address they came from only, so nobody can lock out a colleague from
  elsewhere. Different spellings that the database treats as one username, and
  the email, count together (`LoginRequest`).
- One address can send the form 60 times a minute, for all accounts together
  (`routes/web.php`).

Both limits use the address of the visitor. Behind a reverse proxy or load
balancer, set its address in `app/Http/Middleware/TrustProxies.php`; otherwise all
visitors look like one address and share one limit.

## Passwords

- At least 8 characters, wherever one is chosen: a new account, a change, and
  `php artisan exam:setup` (`Password::defaults()`).
- Members change their own at the end of their "تعديل" page, with the current one.
- A member who forgot theirs asks an admin, who sets a new one on the member's
  "تعديل" page and passes it on in person. The system sends no emails.
- An admin nobody else can help runs this on the server. It asks for the password,
  or generates one when left empty:
  ```
  php artisan exam:reset-password <username or email>
  ```
- A new password ends all sessions of that account on other devices with their
  next click (`AuthenticateSession`). The session that changed it stays open.

## Tests

`LoginTest`, `PasswordTest` and `UserAuthorizationTest` in `tests/Feature`.
