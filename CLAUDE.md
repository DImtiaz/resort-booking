# Hotel Booking Management System — Saint Martin's Island

> Project notes (added during Phase 0)
> - Framework: the spec below says Laravel 12; the project was created on **Laravel 13** (current release, Livewire starter kit with Livewire 4 + Flux, Pest 5). Laravel 12 is out of bug-fix support. Same coding conventions apply.
> - Database: **MariaDB 12.x** (dev: 12.3.2 via DBngin on macOS + Herd). Production is Windows + Laragon — install the same MariaDB 12.x there.
> - Tests run on in-memory SQLite (phpunit.xml). Locking (`lockForUpdate`) is a no-op on SQLite, so double-booking logic must also be checked by overlap queries, not by locks alone.
> - Work phase by phase (see PHASES at the bottom). After each phase: tests pass → commit → stop and summarise.

## Testing rules
- `php artisan test` — fast default suite on in-memory SQLite. Excludes the `mariadb` group.
- `php artisan test --group=mariadb` — tests in `tests/MariaDB/` against a real MariaDB database
  `hotel_booking_test` (`DB_TEST_DATABASE` in .env, connection `mariadb_testing`). Base class `Tests\MariaDbTestCase`
  refuses any database whose name does not end in `_test`.
- **The `mariadb` group MUST pass before every commit that touches bookings** (booking models/migrations,
  BookingService, RentCalculator, overlap/availability queries, locking, payments on bookings).
  Put locking/overlap/concurrency tests in `tests/MariaDB/`.
- One-time setup: `CREATE DATABASE hotel_booking_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`

## Conventions (decided in Phase 1)
- Dates are immutable: the app uses `CarbonImmutable` (AppServiceProvider). Always write `$d = $d->addDay()`, never rely on mutation.
- Date-only columns (`check_in`, `check_out`, `booking_nights.night_date`, `paid_on`) use `App\Casts\DateOnly` so they are stored as `Y-m-d`.
  Laravel's `date` cast stores a time part on SQLite, which breaks the overlap comparison.
- Money: unsigned integers in whole taka. No decimals.
- Enums in `app/Enums`: `Role`, `BookingStatus`, `BookingSource`, `PaymentMethod`.
- Data model: `bookings` → `booking_rooms` (one row per room) → `booking_nights` (final rent for each night, `is_weekend`, `is_custom`).
  Booking total = sum of its nights. Overlap rule lives in `Booking::scopeOverlapping()`; `scopeActive()` = not cancelled.
- Settings: key/value table with JSON values, `Setting::get()/set()`, defaults in `Setting::DEFAULTS`. `weekend_days` uses ISO days (5 = Fri, 6 = Sat).
- Booking numbers: `HB-00042` = `Booking::numberFor($id)`, assigned automatically after insert (race-free, never reused).
- **Double-booking protection has two layers:**
  1. App level: `BookingService` locks room rows (`SELECT ... FOR UPDATE`, sorted by id) in a transaction and checks the
     overlap rule. **The lock must be the transaction's first read**: under REPEATABLE READ a plain read before it fixes an
     older snapshot that can miss a booking another user just committed. Do any preparatory reads before `DB::transaction`.
  2. DB level: `booking_nights` stores `room_id`, `night_date` and `active_flag` (1 = confirmed, NULL = cancelled) with
     `UNIQUE (room_id, night_date, active_flag)`. NULLs never collide, so cancelled nights don't block. `BookingNight` fills
     `room_id`/`active_flag` on create; `Booking` recomputes `active_flag` whenever `status` changes (`syncNightFlags()`);
     `BookingRoom` moves its nights if its `room_id` changes. Restoring a cancelled booking whose room was re-booked
     throws `UniqueConstraintViolationException` — catch it in the service and show a friendly error.
  Never insert/update `booking_nights` in a way that bypasses these (no raw bulk inserts without `room_id` + `active_flag`).
- **Deleting bookings: hard delete + snapshot (no soft deletes).** Only the owner can delete. `Booking::deleting` writes an
  `activity_logs` row (`action = deleted`) whose `changes.before` holds `Booking::snapshot()`: booking fields, guest, rooms with
  per-night rents, persons, payments, photo paths, total and paid. Rooms, nights, persons, photos rows and payments cascade.
  Queries never need `withTrashed()`; the activity log is the only record of a deleted booking.
- `DatabaseSeeder` seeds demo rooms/bookings only when `APP_ENV` is not production.

## Conventions (decided in Phase 2)
- **Authorization:** owner-only areas are Gates in `AppServiceProvider::configureGates()`: `view-money`, `manage-users`,
  `manage-rooms`, `manage-settings`, `view-activity-log`, `manage-backups`. Model rules are Policies in `app/Policies`
  (Booking: only owner `delete`; Payment: only owner `update`/`delete`; Room: only owner `create`/`update`; User: owner only).
  Protect routes with `->middleware('can:...')` AND call `$this->authorize()` inside Livewire actions; hide UI with `@can`.
  Money totals in lists/dashboards/reports must sit inside `@can('view-money')`.
- **Inactive users:** blocked at login (`FortifyServiceProvider::configureAuthentication`) and logged out on their next
  request (`EnsureUserIsActive` middleware). Owners cannot demote or deactivate themselves.
- **Auth features:** registration, password reset, email verification and passkeys are disabled (offline, plain-HTTP LAN).
  The owner creates users and resets passwords on the Users page. 2FA is still available. Password rule: min 8 chars, no
  online `uncompromised()` check.
- **Language:** `SetLocale` middleware uses user `locale` → session `locale` (login page toggle) → `APP_LOCALE` (bn).
  `POST /locale/{bn|en}` switches. Our strings live in PHP group files with identical keys in `lang/en/*.php` and
  `lang/bn/*.php` (`app`, `nav`, `enums`, `users`, ...); a test checks the keys match. `lang/bn.json` only translates the
  starter kit's built-in English strings. Enum labels: `$enum->label()`, select options: `Enum::options()`.
- **Formatting:** `format_money()`, `format_number()`, `format_date()` (app/helpers.php → `App\Support\Format`). Bangla
  gets Bangla digits; numbers use lakh grouping (1,25,000).
- **Validation:** Livewire Form objects in `app/Livewire/Forms` play the role of Form Requests (rules + attribute names).
  Use classic Form Requests for plain controllers (e.g. PDF/download endpoints).
- **Activity log:** `App\Services\ActivityLogger::log($action, $model, $description, $before, $after)` stores only changed
  fields. Never log password values.
- **Pages** are Livewire 4 single-file components in `resources/views/pages/**/⚡name.blade.php`, routed with
  `Route::livewire('url', 'pages::folder.name')`. Test with `Livewire::test('pages::folder.name')`.
- **Layout/nav:** `partials/nav-items.blade.php` lists all menu items; an item appears once its route exists and the
  user passes its gate. Phones get a fixed bottom bar (`partials/mobile-bottom-nav.blade.php`) with a big "New booking"
  button. Brand name comes from `Setting::get('hotel_name')`.
- **Fonts:** bundled from npm (`@fontsource/instrument-sans`, `@fontsource/noto-sans-bengali`) via `resources/css/app.css`.
  Never use the Vite `bunny()` font plugin or any font CDN. Test users default to `en` (factory); real users to `bn`.

## Conventions (decided in Phase 3)
- **Lang file names must not equal a single-word UI string** (macOS/Windows filesystems are case-insensitive:
  `lang/en/settings.php` made `__('Settings')` return an array). Hotel settings strings therefore live in `lang/*/hotel.php`.
  A test in `LocaleTest` fails on any such clash.
- **Numeric Livewire form fields are untyped** (`public $general_rent = ''`) so validation sees raw input; a typed `int`
  property silently truncates `1500.5` to `1500` before `integer` validation runs.
- **Images:** `App\Services\ImageService` resizes with Intervention Image (GD) and stores on the private `local` disk
  (`storage/app/private`). No `storage:link`/public disk (symlinks need admin rights on Windows). Files are served by
  authenticated routes (e.g. `hotel-logo`).
- Rooms are disabled, never deleted (bookings reference them). Disabled rooms/types are hidden from new bookings but
  still show for existing ones.

## Conventions (decided in Phase 4)
- **All booking writes go through `App\Services\BookingService`** (create/update/cancel/restore/delete/addPhotos/deletePhoto).
  It throws `BookingConflictException` (friendly message, `roomNumbers`) for booked or disabled rooms; Livewire pages catch it.
  `bookedRoomIds($from, $to, $except)` is the read-only availability query for UI and search.
- **Rent:** `App\Services\RentCalculator` — modes `auto` (general/weekend by night start day), `per_night` (same custom rent
  each night), `total` (flat total split into whole taka; remainder goes 1 ৳ at a time to the LAST nights).
  Final per-night amounts are stored in `booking_nights` with `is_custom`.
- **Edit** rebuilds booking_rooms/nights from the form; payments, photos stay. Cancelled bookings must be restored before editing
  (`BookingPolicy::update`). Restore re-checks availability.
- **Guests:** `Guest::normalizePhone()` (Bangla digits → 0-9, strips spaces/dashes, leading 880 → 0) for storage and search.
  Guest picked from phone search is updated; otherwise same phone + same name is reused; else a new guest
  (families share phones).
- **Photos:** `booking-photos/{booking_id}/<random>.jpg` on the private disk, max 1600px JPEG q80, served by
  `bookings.photos.show` (auth). Files are deleted with the booking/photo.
- **MariaDB tests use `DatabaseTruncation`** (data really committed) so a second PDO connection can take part. The lock test
  holds a SHARED lock from the second connection: an exclusive one would also block the FK check and the test would pass
  even without `lockForUpdate()` (verified by mutation). Test helper: `bookingData([...], $roomIds)` in tests/Pest.php.

## Conventions (decided in Phase 5)
- **Availability grid** is a plain Blade table (`pages/availability`), not FullCalendar (owner's decision: no Premium licence).
  `App\Services\AvailabilityService::grid()` loads all active nights in the window in one query and turns each room's days
  into segments (free day / run of one booking → one cell with `colspan`). Constant query count (tested).
- Free-rooms search: `AvailabilityService::freeRooms($from, $to)` (uses `BookingService::bookedRoomIds`).
- Booking form prefill: `/bookings/create?room=3,5&date=Y-m-d&to=Y-m-d`.
- CSS: date inputs and their Flux wrapper get `min-width: 0` (app.css) or they overflow two-column phone layouts.

## Conventions (decided in Phase 6)
- **Payments** go through `App\Services\PaymentService` (record / update / delete, all logged). Staff record; owner edits/deletes.
  Amount: whole taka ≥ 1; date not in the future; overpaying is allowed (shown as "paid extra"). Payments on cancelled
  bookings are allowed (advance kept; refunds happen outside the system).
- A single booking's total/paid/due is shown to staff (needed for receipts); totals across bookings stay owner-only.
- `activity_logs.booking_id` (no FK) groups booking + payment entries; the owner sees a booking's history on its page.
  `ActivityLogger` fills it for Booking and Payment subjects. Shared renderer: `<x-activity-entry :log="$log" />`.
- Bangla payment labels: Cash = ক্যাশ, Nagad = নগদ (never translate Cash as নগদ — it's the wallet's name).

## Conventions (decided in Phase 7)
- **PDFs: mPDF, not dompdf** (owner's decision). dompdf has no OpenType shaping, so Bangla vowel signs/conjuncts break.
  `App\Services\PdfService::response($view, $data, $filename, $orientation)` renders a Blade view with the bundled
  `resources/fonts/HindSiliguri-{Regular,Bold}.ttf` (OFL; font name `hindsiliguri`, `useOTL` on). Current Noto Sans
  Bengali builds crash mPDF's font parser — don't swap the font without testing. PDF views live in `resources/views/pdf/`
  and extend `pdf.layout`: mPDF supports simple CSS only (tables, no flex/grid).
- **Report definitions** are in the `ReportService` docblock: nights sold = active nights starting in the period;
  occupancy = nights / (active rooms × days); revenue = rents of those nights; payments by `paid_on`; outstanding =
  unpaid balance of non-cancelled bookings that started by the period end. `summary()` is safe for staff; money only via
  `moneyFor()` / `todayMoney()`, which pages call only when `Gate::allows('view-money')`.
- `App\Support\ReportPeriod` = daily / monthly / custom (inclusive). The PDF endpoint validates with `ReportRequest`.
- Browser printing: `.no-print` hides elements, `.print-only` shows them; the sidebar, header, bottom bar and toasts are
  hidden in `@media print` (app.css).

## Conventions (decided in Phase 8)
- Printable documents (`resources/views/pdf/receipt`, `daily-sheet`, `report`) have ONE template each, used both as a
  browser print page (`$pdf` unset → app web fonts + Print/PDF/Back toolbar) and as a PDF via `PdfService` (`$pdf = true`).
  Partials must use `($pdf ?? false)`: section content renders before the layout defines `$pdf`.
- Routes: `bookings.receipt`, `bookings.receipt.pdf`, `daily-sheet`, `daily-sheet.pdf` (`?date=Y-m-d`), all in `PrintController`.
  The daily sheet may show each booking's due (allowed for staff) but never a sum.
- mPDF ignores `white-space: pre-line` — use `nl2br(e(...))` for multi-line text in PDFs.
- Avoid `flatMap()`/`collapse()` when keys matter (they re-number keys) — this broke the daily sheet's room map once.

## Conventions (decided in Phase 9)
- `php artisan backup:run [--no-upload]` → `App\Services\BackupService`: mysqldump (`--single-transaction`, password via
  `MYSQL_PWD` env, never argv) + `storage/app/private/{booking-photos,settings}` → `storage/backups/hotel-backup-Y-m-d_His.zip`;
  keeps newest `BACKUP_KEEP` (30). Names are never reused (same-second backups would overwrite an uploaded one).
- Upload: rclone to `RCLONE_REMOTE` when `InternetCheck::isOnline()`; offline = skip quietly (exit 0). Uploaded names are
  tracked in `storage/backups/uploaded.json`; pending ones go up oldest-first next run. `RCLONE_CONFIG` must be set for the
  browser "Backup now" button (web server has no home folder). Dump binary: `BACKUP_DUMP_BINARY`.
- Owner-only page `backups.index` + download route (only exact backup file names accepted).
- Windows: `scripts/backup.bat` (finds Laragon's php.exe itself; Task Scheduler has no Laragon PATH), guide `docs/BACKUP.md`
  (rclone setup, schtasks, restore). Restore was verified: zip → new DB → identical row counts.
- Times from file timestamps: `Carbon::createFromTimestamp($ts, config('app.timezone'))` (default is UTC).
- Tests fake mysqldump/rclone with `Process::fake()` and point `backup.connection` at fake MariaDB settings.

## Conventions (decided in Phase 10)
- PWA: `manifest.webmanifest` route (hotel name from Settings), icons in `public/icons`, `public/sw.js` caches ONLY
  `/build/*`, `/icons/*`, `/favicon.svg` (never pages/data). Registered only in a secure context — on plain-HTTP LAN it is
  inactive by design (browsers require HTTPS/localhost); "Add to Home screen" still works. Optional HTTPS: Laragon SSL.
- `tests/Feature/OfflineAssetsTest.php` fails on any src/href/url()/@import to http(s):// in views, JS/CSS sources,
  `public/` and the build output, and on external assets in rendered pages. Keep it passing (verified it catches a CDN tag).
- `tests/Feature/SmokeTest.php` opens every page as owner and staff (expected 200/403) in bn and en. Add new pages there.
- Assets/links use the request host, so phones work via whatever LAN IP the laptop has (verified over the Mac's LAN IP).
- Deployment, LAN, auto-start, restore and upgrade steps: README.md; backups: docs/BACKUP.md.

## Context
Small hotel on Saint Martin's Island, Bangladesh. Bookings are made manually by staff (mostly from phone calls). The app runs LOCALLY on one Windows laptop/PC (server) using Laragon, on the hotel Wi-Fi. Other devices (phones, tablets) use it via browser over LAN (e.g. http://192.168.0.10). Internet is unreliable → the app MUST work fully offline. NO CDN assets anywhere (fonts, JS, CSS, icons must all be bundled locally). Cloud backup to Google Drive happens only when internet is available.

## Stack
- Laravel 12, PHP 8.3+, MariaDB
- Livewire starter kit (Blade + Livewire + Tailwind, built locally via Vite)
- ~~FullCalendar~~ → custom Blade/Tailwind room × date grid (decided Phase 5: FullCalendar's rooms-as-rows view is a paid Premium plugin)
- ~~barryvdh/laravel-dompdf~~ → **mPDF** (`mpdf/mpdf`) + bundled Hind Siliguri TTF for PDFs (decided Phase 7: dompdf cannot shape Bangla)
- Pest for tests
- PWA: manifest.json + icons + minimal service worker (cache static assets only)
- Timezone: Asia/Dhaka. Currency: BDT (৳), no decimals needed in UI.

## Roles
- owner (admin): everything — revenue, money reports, user management, room/rate setup, settings, delete bookings, backup.
- staff: create/edit bookings, set custom rent, record payments, upload guest photos, view availability, print guest receipts.
  Staff CANNOT see revenue or money totals in reports/dashboards.
  Staff MAY see total/paid/due of a single booking (needed for receipts).
- Enforce with Laravel Policies/Gates in controllers AND hide in views.
- Seeder creates one owner (owner@hotel.local / password) and one staff (staff@hotel.local / password). Owner can add/edit/deactivate users.

## Rooms
- Owner can add/edit/disable room types and rooms freely.
- Room fields: room number/name, room type, capacity, general rent (per night), weekend rent (per night), active flag, notes.
- Weekend nights = Friday night and Saturday night (i.e. a night starting on Friday or Saturday). Make weekend days configurable in Settings.

## Bookings
- Rent is PER ROOM PER NIGHT (not per person).
- When creating a booking, the system calculates suggested rent for each night (general or weekend rate). Staff can override with a custom rent (per night or a flat total per room) — store the final per-night amounts.
- One booking can include one or more rooms (same date range).
- Guest (main contact): name, phone (search existing guests by phone and auto-fill), address, NID/passport no.
- Booking: check_in date, check_out date (date-only; NO times; the check-out date counts as free), adults, children, source (phone/walk-in/agent/other), notes, status, created_by.
- Persons staying: list of persons (name, age optional, ID no. optional).
- Guest document photos: OPTIONAL. Upload from phone camera (input accept="image/*" capture). Compress/resize on server (max ~1600px, jpg), store on local disk (storage/app/private), view only by authenticated users. Multiple photos per booking.
- Statuses: confirmed, cancelled. (NO tentative/hold.)
- Cancel: staff and owner. Delete permanently: owner only, with confirmation dialog, logged in activity log.
- DOUBLE BOOKING PREVENTION (critical):
  A room is unavailable if a non-cancelled booking exists where
  existing.check_in < new.check_out AND existing.check_out > new.check_in.
  Enforce inside a DB transaction with SELECT ... FOR UPDATE row locking on the room rows, in a BookingService class. Also validate in the UI before submit. Edits must exclude the booking itself.

## Payments
- No gateway. Staff/owner record payments manually: amount, method (cash/bKash/Nagad/bank/other), date, reference/note, received_by.
- Multiple payments per booking. Show total, paid, due on booking page.
- Refunds handled manually outside the system — no refund module. Owner can edit/delete a payment (logged).

## Availability
- Main screen: calendar grid — rows = rooms, columns = dates (default 14 days, navigable). Cells colored: free / booked. Show guest name on booked cells. Click empty cell → new booking prefilled with room + date. Click booked cell → booking details.
- Must be usable on mobile (horizontal scroll, sticky room column).
- Quick search: "free rooms for date range".

## Dashboard
- Today: arrivals, departures, rooms occupied tonight, rooms free tonight.
- Owner only: today's collection, this month's revenue, total dues.

## Reports
- Date selection via a calendar date picker: Daily (pick one date), Monthly (pick month), Custom range (from–to).
- Contents: bookings in period, guests staying, nights sold, occupancy %.
- Owner only: revenue (by booked nights), payments received (by method), outstanding dues.
- Print / export PDF.

## Printing
- Printable guest receipt/invoice (Bangla & English, matching the user's selected language): hotel name, address, phone (from Settings), booking no., guest, rooms, dates, nights with per-night rent, total, payments, paid, due, signature line.
- Printable daily sheet: who is in which room tonight, arrivals, departures (offline fallback if laptop is down later).
- Use clean print CSS for browser print AND dompdf PDFs. Bangla font (Noto Sans Bengali / Hind Siliguri) bundled locally, working in PDF too.

## Language
- Full Bangla + English UI. Switchable per user (stored on user). All strings in lang files (lang/en, lang/bn). Default: Bangla.
- Number/date formatting appropriate to language where easy.

## Settings (owner)
- Hotel name, address, phone, logo, weekend days, currency symbol, receipt footer text.

## Activity log
- Log who created/edited/cancelled/deleted bookings, payments, rooms, users (with before/after summary). Owner can view.

## Backup
- Artisan command `backup:run`: mysqldump of DB + uploaded photos → zip to storage/backups with timestamp; keep last 30 locally.
- If internet available (quick check), upload to Google Drive via rclone (remote name configurable in .env, e.g. RCLONE_REMOTE=gdrive:hotel-backups). If offline, skip upload silently and upload pending ones next time.
- Owner "Backup now" button + list of backups with download.
- Provide a Windows .bat script and instructions for Windows Task Scheduler to run every 2 hours.
- Provide a restore guide (README section).

## UI / UX
- Mobile-first, large tap targets, simple. Staff mostly use phones.
- Fast booking flow: whole booking from a phone call in under 30 seconds.
- Confirmation dialogs for destructive actions. Flash messages.

## Deployment notes (README)
- How to install on the hotel laptop with Laragon, set fixed LAN IP, allow Windows firewall port 80, access from phones, set Laragon + MariaDB to auto-start, disable sleep, rclone setup, Task Scheduler, restore from backup, upgrade to new machine.

## Rules for you (the AI agent)
- One phase at a time. Small, clean commits.
- Write Pest feature tests for: double booking (incl. edge: checkout day = next check-in allowed), weekend rent calculation (Fri & Sat nights), custom rent override, role permissions (staff cannot see money totals or delete), payments total/due.
- Never use CDN links. Never expose money totals to staff.
- Use Services for business logic (BookingService, RentCalculator, ReportService), Form Requests for validation, Policies for authorization.
- Seed demo data: room types, 10 rooms, ~100 bookings over past/next 2 months with payments, for testing reports.
- Keep code readable; I am a PHP developer and will maintain it.

## Phases
After EACH phase: run tests, make sure everything passes, git commit, then STOP and give a short summary + what to check manually. Wait for "continue" before the next phase.

- Phase 0 — Setup: Laravel app with Livewire starter kit, Pest, MariaDB (DB name hotel_booking, Laragon default root/no password). Configure timezone, locale. Save CLAUDE.md. git init + .gitignore + first commit.
- Phase 1 — Database: migrations, models, relationships, factories, seeders (users, room types, rooms, settings, demo bookings). Role column on users. Tests for relationships.
- Phase 2 — Auth & roles: policies/gates, user management (owner), language switcher, bn/en lang files structure, layout + mobile navigation.
- Phase 3 — Rooms & room types CRUD + Settings page.
- Phase 4 — Booking core: RentCalculator, BookingService with locking, create/edit/cancel/delete booking, guest search by phone, persons, optional photo upload. Tests.
- Phase 5 — Availability calendar grid + free-rooms search.
- Phase 6 — Payments + booking detail page (total/paid/due) + activity log.
- Phase 7 — Dashboard + Reports (daily/monthly/custom, owner money section) + PDF.
- Phase 8 — Printing: guest receipt + daily sheet (Bangla font in PDF verified).
- Phase 9 — Backup command, rclone upload, backup UI, .bat + Task Scheduler guide.
- Phase 10 — PWA, offline asset check (grep for any http CDN links), LAN access test instructions, README deployment guide, final full test run.

## Progress
- [x] Phase 0 — Setup
- [x] Phase 1 — Database
- [x] Phase 2 — Auth & roles
- [x] Phase 3 — Rooms & settings
- [x] Phase 4 — Booking core
- [x] Phase 5 — Availability
- [x] Phase 6 — Payments & activity log
- [x] Phase 7 — Dashboard & reports
- [x] Phase 8 — Printing
- [x] Phase 9 — Backups
- [x] Phase 10 — PWA, offline check, README
