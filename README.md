# Hotel Booking — Saint Martin's Island

A booking system for a small hotel that runs **offline** on one Windows laptop. Staff use it from their phones over the
hotel Wi-Fi. Bangla first, English available.

- Bookings by phone in under 30 seconds: dates → tap free rooms → phone number (returning guests fill in by themselves) → save
- Availability grid (rooms × days), free-room search, double-booking prevented in the app **and** in the database
- Weekend rents (Fri/Sat nights, configurable), custom rent per night or flat total
- Payments (cash / bKash / Nagad / bank), total / paid / due, Bangla & English receipts (print or PDF)
- Dashboard, daily / monthly / custom reports; money figures for the owner only
- Daily sheet to print for the front desk, activity log, backups to Google Drive when online

Tech: Laravel 13, Livewire 4 + Flux, Tailwind, MariaDB 12, mPDF (Bangla PDFs), Pest. Everything — fonts, icons, CSS, JS —
is bundled; nothing is loaded from the internet.

Contents: [Install on the hotel laptop](#1-install-on-the-hotel-laptop-windows--laragon) ·
[Use from phones (LAN)](#2-use-it-from-phones-on-the-hotel-wi-fi) ·
[Keep it running](#3-keep-it-running-all-day) · [Backups & restore](#4-backups-and-restore) ·
[Move to a new laptop](#5-move-to-a-new-laptop) · [Updating](#6-updating-the-app) ·
[Development](#7-development-mac--herd) · [Troubleshooting](#8-troubleshooting)

---

## 1. Install on the hotel laptop (Windows + Laragon)

You need the internet **once**, for installing. After that the app works fully offline.

### 1.1 Software

1. **Laragon Full** — https://laragon.org/download — install to `C:\laragon`.
2. **PHP 8.3 or newer** inside Laragon. Check: *Menu → PHP → Version*. If it is older, download the
   *VS17 x64 Thread Safe* zip from https://windows.php.net/download, unzip it into `C:\laragon\bin\php\`, then pick it in
   *Menu → PHP → Version*. Enable these in *Menu → PHP → Extensions*: `gd`, `intl`, `zip`, `mbstring`, `pdo_mysql`.
3. **MariaDB 12** inside Laragon: download the *Windows x86_64 ZIP* from https://mariadb.org/download, unzip into
   `C:\laragon\bin\mysql\` (you get e.g. `C:\laragon\bin\mysql\mariadb-12.3.2-winx64`), then
   *Menu → MySQL → Version →* pick it. Use the same major version as on the development Mac.
4. **Git**, **Composer** and **Node.js** come with Laragon Full (check in *Menu → Terminal*: `git --version`,
   `composer --version`, `node -v`). Node 20+ is needed to build the assets.

### 1.2 Get the app

In **Laragon → Terminal**:

```bat
cd C:\laragon\www
git clone git@github.com:DImtiaz/hotel-booking.git
cd hotel-booking
composer install --no-dev --optimize-autoloader
npm ci
npm run build
copy .env.example .env
php artisan key:generate
```

### 1.3 Configure `.env`

Open `C:\laragon\www\hotel-booking\.env` in Notepad and set:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=http://192.168.0.10        # the laptop's fixed LAN IP (step 2.1)
APP_LOCALE=bn
APP_TIMEZONE=Asia/Dhaka

DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hotel_booking
DB_USERNAME=root
DB_PASSWORD=

BACKUP_DUMP_BINARY=C:\laragon\bin\mysql\mariadb-12.3.2-winx64\bin\mysqldump.exe
```

(Google Drive backup settings: see [docs/BACKUP.md](docs/BACKUP.md).)

### 1.4 Database

Start Laragon (*Start All*), then:

```bat
C:\laragon\bin\mysql\mariadb-12.3.2-winx64\bin\mysql.exe -u root -e "CREATE DATABASE hotel_booking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan migrate --force
php artisan db:seed --force
php artisan optimize
```

With `APP_ENV=production` the seeder creates **only** the two logins and default settings — no demo rooms or bookings:

| Login | Password | Role |
|---|---|---|
| `owner@hotel.local` | `password` | Owner |
| `staff@hotel.local` | `password` | Staff |

> **Change both passwords immediately** (owner: *Menu → Users → Edit*). Then add room types and rooms
> (*Menu → Rooms*) and the hotel details, logo and weekend days (*Menu → Hotel settings*).

### 1.5 Serve the app at the laptop's address

Laragon gives every project a `hotel-booking.test` address, but phones cannot use `.test` names. Make the app the
laptop's main website instead:

*Menu → Preferences → General → Document Root* → `C:\laragon\www\hotel-booking\public` → *Reload* (Apache).

Now `http://localhost` on the laptop opens the app.

---

## 2. Use it from phones on the hotel Wi-Fi

### 2.1 Give the laptop a fixed IP address

Phones need an address that never changes, e.g. `192.168.0.10`.

- **Best — on the router:** log in to the Wi-Fi router, find *DHCP reservation / Address reservation*, and reserve
  `192.168.0.10` for the laptop (it shows the laptop's name/MAC).
- **Or on Windows:** *Settings → Network & Internet → Wi-Fi → (your network) → IP assignment → Edit → Manual*,
  IPv4 on: IP `192.168.0.10`, subnet `255.255.255.0`, gateway = the router (often `192.168.0.1`), DNS = the router.
  Pick an address outside the router's automatic range.

Put the same address in `APP_URL` (step 1.3) and run `php artisan optimize`.

### 2.2 Allow phones through the Windows firewall

1. *Settings → Network & Internet → Wi-Fi → (your network)* → set **Network profile = Private**.
2. Command Prompt **as administrator**:

   ```bat
   netsh advfirewall firewall add rule name="Hotel Booking (HTTP 80)" dir=in action=allow protocol=TCP localport=80 profile=private
   ```

(If Windows asked "Allow Apache HTTP Server?" when Laragon first started, tick *Private networks* and allow.)

### 2.3 Test from a phone

1. Connect the phone to the **hotel Wi-Fi** (not mobile data).
2. Open Chrome → `http://192.168.0.10` → the login page appears in Bangla.
3. Log in as staff, open *New booking*, *Availability*, then log out.
4. Add it to the home screen: Chrome menu **⋮ → Add to Home screen**. It opens like an app with the hotel icon.

If it does not load, see [Troubleshooting](#8-troubleshooting).

### Phones & PWA (good to know)

The app ships a web-app manifest, icons and a small service worker that caches the built CSS/JS/fonts. Browsers only run
service workers — and only offer the full "Install app" — over **HTTPS or on localhost**. Over plain
`http://192.168.0.10`, phones still get the home-screen shortcut and everything works; the service worker simply stays
off (pages are never cached anyway, so nobody sees stale bookings). To get the full PWA later, enable SSL in Laragon
(*Menu → Apache → SSL → Enabled*) and install Laragon's certificate on each phone; this is optional.

---

## 3. Keep it running all day

- **Laragon starts with Windows:** *Menu → Preferences → General* → tick **Run Laragon when Windows starts** and
  **Start All automatically**.
- **Never sleep:** *Settings → System → Power* → Screen/Sleep **Never** when plugged in. Lid: *Control Panel →
  Power Options → Choose what closing the lid does* → **Do nothing** (plugged in). Or as administrator:

  ```bat
  powercfg /change standby-timeout-ac 0
  powercfg /change hibernate-timeout-ac 0
  ```

- **Windows Update restarts:** *Settings → Windows Update → Advanced → Active hours* — set to the hotel's busy hours.
- Keep the laptop on a UPS / power bank if possible; the island has power cuts.
- Print the **daily sheet** each morning (*Dashboard → Daily sheet*) so the desk can work if the laptop is off.

---

## 4. Backups and restore

Full guide: **[docs/BACKUP.md](docs/BACKUP.md)** (rclone/Google Drive setup, Task Scheduler every 2 hours, restore).

- `php artisan backup:run` — database + guest photos → `storage\backups\hotel-backup-<date>.zip`, newest 30 kept,
  uploaded to Google Drive when online (pending ones upload later automatically).
- Owner: *Menu → Backups* → **Backup now**, see uploaded/pending, download.
- `scripts\backup.bat` is what Task Scheduler runs; it writes to `storage\logs\backup.log`.

---

## 5. Move to a new laptop

1. On the old laptop: *Menu → Backups → Backup now* and copy the newest zip to a USB stick (or take it from Google
   Drive). Also copy `.env` and `%APPDATA%\rclone\rclone.conf`.
2. On the new laptop: follow section 1 (skip `db:seed`), put the old `.env` back (check the paths in it), then follow
   **Restore** in [docs/BACKUP.md](docs/BACKUP.md#2-restore-from-a-backup).
3. Sections 2 and 3 again (fixed IP, firewall, auto-start), and the Task Scheduler step in docs/BACKUP.md.
4. Log in on a phone and check the latest bookings.

---

## 6. Updating the app

Make a backup first (*Menu → Backups → Backup now*). Then in **Laragon → Terminal**:

```bat
cd C:\laragon\www\hotel-booking
git pull
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
```

---

## 7. Development (Mac + Herd)

- Herd (PHP 8.3+), DBngin (MariaDB 12), Node 20+, `rclone` for backup tests.
- `composer install && npm install && npm run dev`, `.env` from `.env.example`, `php artisan migrate --seed`
  (outside production the seeder adds 10 demo rooms and ~100 bookings).
- Logins: `owner@hotel.local` / `password`, `staff@hotel.local` / `password`.
- Tests:
  - `php artisan test` — fast suite on in-memory SQLite.
  - `php artisan test --group=mariadb` — locking / double-booking / report tests on a real MariaDB database
    `hotel_booking_test` (create it once). **Must pass before committing anything that touches bookings.**
- Project rules, architecture decisions and conventions: [CLAUDE.md](CLAUDE.md).

---

## 8. Troubleshooting

| Problem | Check |
|---|---|
| Phone can't open `http://192.168.0.10` | Same Wi-Fi (not mobile data)? Laptop IP still `192.168.0.10` (`ipconfig`)? Network profile **Private** + firewall rule (2.2)? Some routers have **AP/client isolation** ("guest" networks) that blocks phone→laptop — turn it off. |
| Opens Laragon's welcome page | Document Root not set to `...\hotel-booking\public` (1.5). |
| "500 Server Error" | `storage\logs\laravel.log` (last lines). Temporarily `APP_DEBUG=true` to see the message, then set it back. |
| Bangla shows as boxes in PDFs | `resources\fonts\HindSiliguri-*.ttf` missing — re-copy the project. |
| Backups don't run | `storage\logs\backup.log`; Task Scheduler → *History*; `BACKUP_DUMP_BINARY` path in `.env`. |
| Upload to Drive "pending" forever | Internet down, or rclone login expired: run `C:\rclone\rclone.exe config reconnect gdrive:`. |
| Someone forgot their password | Owner: *Menu → Users → Edit → new password*. Owner forgot: `php artisan tinker` → `App\Models\User::where('email','owner@hotel.local')->first()->update(['password' => 'new-password'])`. |
| Time/date wrong | Windows clock and time zone (Dhaka, UTC+6); `APP_TIMEZONE=Asia/Dhaka`. |
