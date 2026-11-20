# Backups — setup, schedule and restore

Every backup is one zip in `storage\backups\`:

| Inside the zip | What it is |
|---|---|
| `database.sql` | Full MariaDB dump (all bookings, payments, users, settings, logs) |
| `files\booking-photos\…` | Guest document photos |
| `files\settings\…` | Hotel logo |

The newest **30** zips are kept on the laptop (`BACKUP_KEEP` in `.env`). When the internet is up, each new zip is
copied to Google Drive with **rclone**. When it is down, nothing fails: the zip waits and is uploaded on the next run.
The owner sees every backup on **Menu → Backups** (uploaded / pending), can download one, or press **Backup now**.

---

## 1. One-time setup on the hotel laptop (Windows + Laragon)

### 1.1 Tell the app where `mysqldump` is

Laragon ships it with MariaDB. Find the exact folder name and put the full path in `.env`:

```ini
BACKUP_DUMP_BINARY=C:\laragon\bin\mysql\mariadb-12.3.2-winx64\bin\mysqldump.exe
```

Test it: open **Laragon → Terminal** in the project folder and run

```bat
php artisan backup:run --no-upload
```

You should see `Backup created: ...\storage\backups\hotel-backup-....zip`.

### 1.2 Google Drive with rclone (needs internet once)

1. Download rclone for Windows (64-bit) from https://rclone.org/downloads/ and unzip `rclone.exe` to `C:\rclone\`.
2. In a normal Command Prompt (as the same Windows user that will run the backups):

   ```bat
   C:\rclone\rclone.exe config
   ```

   - `n` (new remote) → name: `gdrive`
   - storage: `drive` (Google Drive)
   - client_id / client_secret: press Enter (empty)
   - scope: `1` (full access) — or `3` (drive.file: only files rclone creates)
   - advanced config: `n` · auto config: `y` → a browser opens → log in with the hotel's Google account → Allow
   - shared drive: `n` → `y` to save → `q` to quit
3. Create the folder and test:

   ```bat
   C:\rclone\rclone.exe mkdir gdrive:hotel-backups
   C:\rclone\rclone.exe lsd gdrive:
   ```

4. Find where rclone saved its login: `C:\rclone\rclone.exe config file` (usually
   `C:\Users\<you>\AppData\Roaming\rclone\rclone.conf`). In `.env`:

   ```ini
   RCLONE_BINARY=C:\rclone\rclone.exe
   RCLONE_REMOTE=gdrive:hotel-backups
   RCLONE_CONFIG=C:\Users\<you>\AppData\Roaming\rclone\rclone.conf
   ```

   `RCLONE_CONFIG` is needed for the **Backup now** button: the web server runs without your user folder, so
   without it rclone can't find the Google login (the scheduled task would still work).

5. Run `php artisan backup:run` — it should end with `Uploaded: hotel-backup-....zip`.

> The rclone login is saved in `%APPDATA%\rclone\rclone.conf` **for that Windows user**. The scheduled task must run as
> the same user. Keep a copy of `rclone.conf` somewhere safe (it is needed on a new laptop).

### 1.3 Run it every 2 hours (Task Scheduler)

`scripts\backup.bat` finds Laragon's PHP by itself and writes to `storage\logs\backup.log`.

**Quick way** — Command Prompt **as administrator**, adjust the path if the app is not in `C:\laragon\www\hotel-booking`:

```bat
schtasks /Create /TN "Hotel Booking Backup" /TR "C:\laragon\www\hotel-booking\scripts\backup.bat" /SC HOURLY /MO 2 /ST 08:00 /RU "%USERNAME%" /RP /RL HIGHEST
```

(It asks for the Windows password so the task runs even when nobody is logged in.)

**Or by clicking** — Start → *Task Scheduler* → *Create Task…*

| Tab | Setting |
|---|---|
| General | Name `Hotel Booking Backup` · *Run whether user is logged on or not* · *Run with highest privileges* |
| Triggers | New → *Daily*, start 08:00 → *Repeat task every* **2 hours** for a duration of **Indefinitely** |
| Actions | New → *Start a program* → `C:\laragon\www\hotel-booking\scripts\backup.bat` |
| Conditions | Untick *Start the task only if the computer is on AC power* |
| Settings | Tick *Run task as soon as possible after a scheduled start is missed* |

Check it: right-click the task → **Run**, then open `storage\logs\backup.log` and **Menu → Backups**.

---

## 2. Restore from a backup

Use this after a crash, or to move the hotel to a new laptop. Restoring **replaces** everything in the database.

1. Get the zip: from `storage\backups\` on the laptop, from Google Drive (`hotel-backups` folder), or via
   **Menu → Backups → Download**. Unzip it, e.g. to `C:\restore\`.
2. Make sure the app is installed and `.env` points to the database (see README). Stop people from using the app.
3. Open **Laragon → Terminal**, then (adjust the MariaDB folder name):

   ```bat
   cd C:\restore
   C:\laragon\bin\mysql\mariadb-12.3.2-winx64\bin\mysql.exe -u root -e "DROP DATABASE IF EXISTS hotel_booking; CREATE DATABASE hotel_booking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   C:\laragon\bin\mysql\mariadb-12.3.2-winx64\bin\mysql.exe -u root hotel_booking < database.sql
   ```

4. Put the photos back: copy everything inside `C:\restore\files\` into
   `C:\laragon\www\hotel-booking\storage\app\private\` (so you get `storage\app\private\booking-photos\...`).
5. In the app folder:

   ```bat
   php artisan migrate --force
   php artisan optimize:clear
   ```

   (`migrate` only adds tables that are newer than the backup; it does not touch your data.)
6. Log in and check the latest bookings and payments.

> Tip: test a restore once after installing (on a spare computer, or into a database with another name), so you know
> it works before you need it.
