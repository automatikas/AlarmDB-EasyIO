# Installing and upgrading AlarmDB v2.10.0

## Compatibility

FS32 firmware `V3.0b64-s1` requires **EP 3.6.29**. AlarmDB 2.9 was the last version to support CPT Tools.

| Target | Software | Status |
| --- | --- | --- |
| FS32 · `V3.0b64-s1` | Web App 1.26.11.02, EP 3.6.29, PHP 8.5.12, Sedona 2, ajsoAlarmDB 2.0.0.25 | Bench tested with local logBool |
| Two controllers | Same receiving plugin, AuthKey on sender | Simulated requests tested. Physical link pending |
| Older FG, FS and FW | [Previous snapshot](https://github.com/automatikas/AlarmDB-EasyIO/tree/57e9d5f98524f8b6b9f9cd99a39099e678b1fd11) and [previous releases](https://github.com/automatikas/AlarmDB-EasyIO/releases) | Keep the version qualified for your firmware |
| EC and other firmware builds | Separate validation needed | Untested |

## Before changing a controller

The tested configuration is an FS32 with firmware `V3.0b64-s1`, Web App `1.26.11.02` and PHP 8.5.12 with PDO SQLite. Schedule a maintenance window and pause alarm writers, acknowledgements and edits while taking the backup. Retain the previous code, a consistent database copy and the existing EP project. Verify that the copy opens and contains the expected records.

## Where to copy AlarmDB

Extract `AlarmDB_v2.10.0.zip` and copy the entire `alarmdb` folder to **one** destination.

| Method | Copy the `alarmdb` folder into |
| --- | --- |
| FTP on the controller | `/web/sdcard/cpt/plugins/` |
| EP 3.6.29 on your PC | `grweb/FS/root/sdcard/cpt/plugins/` |

- **FTP** — Transfer the folder in binary mode.
- **EP** — Start in the EP folder. Keep just one copy under `grweb/FS/root/`. Move any previous AlarmDB copy from `patches/cover_files/` outside `grweb/`. Run **Full Deploy** with the correct project.

Keep `alarm.db` out of the deployment. Open **Graphics → Plugins → AlarmDB**. On the FS32, check that `/web/sdcard/cpt/plugins/alarmdb/index.php` exists via FTP.

On the FS32, a fresh install via `FS/root/` allowed FTP updates. If an earlier deployment left a root-owned plugin directory, back up the database and check permissions before upgrading. The fresh install test did not cover changing existing ownership.

The plugin entry point is `index.php`. Previous standalone dark-page and settings files are outside this build. Back up any local customizations, retire obsolete test pages and use `index.php`. The controller provides jQuery and the CSRF helper. No core PHP, nginx configuration or custom branding changes are required by the plugin.

To hide the top bar when embedding AlarmDB, set `AlarmDbSettings.ui.menu.display` to `false` in `alarmdb/js/alarmdb.js`. It defaults to `true`.

## Storage

The plugin distribution excludes `alarm.db`. The first authorized database operation opens an existing compatible file or creates it and initializes the `alarms` and `notes` tables. New databases inherit the plugin directory’s owner and group and use mode `0660`. Updating the plugin leaves existing database permissions unchanged. PHP needs write access to the directory for SQLite journals and to the DB file itself. A storage error can indicate insufficient space, missing permissions or an incompatible schema. Keep the original file intact while investigating.

- The plugin leaves the controller's shared `easyio.db` alone. There is no automatic import from that database or from temporary test databases. For a legacy installation using shared storage, retain the old DB and assess the alarm and note tables offline before switching.
- Keep live database files outside any Git working tree. Checking out this version removes the previously tracked empty template. Never run a Git checkout directly in a deployed plugin directory.
- The sample in `demo data/` belongs on a disposable test system. Copying it over an active database replaces history.
- A full FS32 backup included a closed test database in the plugin directory. The **Include History DB** option controls the vendor's shared history. Check your archive for the plugin database separately. Live writes, restore and EP redeployment need site-specific verification.
- Verify that web-server rules protect the database and SQLite sidecar files against direct downloads. Use synthetic data for this check.

## Verify and roll back

1. Reload Graphics and open AlarmDB. Compare previous record IDs, notes and authors. Check the date range if older entries are hidden.
2. Run the [Sedona checks](sedona.md) with a test point. Verify ACK and notes after refreshing the page.
3. Resume the writers and confirm one new event reaches the log. Retain your backup.

If rollback is needed, pause writes and preserve any new history. Restore the prior application files and select the compatible database from the same backup set. Reconcile intervening events before replacing any database. Verify the log and permissions before resuming the system.
