# AlarmDB v2.10.0 validation on FS32 firmware V3.0b64-s1

## Repeatable checks

From the repository root, use Node.js 24 and npm on a workstation.

```sh
npm ci --prefix tests --ignore-scripts
npm test --prefix tests
node --check alarmdb/js/alarmdb.js
```

The test runs the plugin PHP under PHP 8.5 WebAssembly with PDO SQLite, an isolated virtual filesystem, synthetic requests and test doubles for the controller login, permissions and key store. It needs no controller credentials. The virtual database is discarded when the process exits.

The suite checks both expiration formats, invalid and expired keys, different URL and form keys, omitted keys, feature availability, restricted commands, session CSRF, account attribution, zero values, CSV, database creation, preservation across a simulated code update and handling of a damaged file.

## Bench evidence

| Check | Result or limitation |
| --- | --- |
| FS32, firmware `V3.0b64-s1`, Web App `1.26.11.02`, PHP 8.5.12, EP 3.6.29 | Local logBool recorded ON and OFF with value zero. Plugin created its SQLite file |
| Full Deploy via `grweb/FS/root/` into a new test directory | All four PHP files arrived. FTP showed `1002:33` with `0664` on the files and `0775` on subdirectories. The page loaded, the database was created and FTP updates worked. |
| Same FS32 with an AuthKey | Valid, incorrect and corrected key sequence confirmed on loopback |
| Web App 1.26.11.02 during integration | ACK, notes, session author, page refresh and CSV checked |
| Backup | Closed synthetic file in the plugin directory matched the copy in the full backup |
| Synthetic PHP 8.5.13 run | Local and remote-shaped requests, database and permission checks passed |

## Before wider rollout

- Exercise a second physical controller on a protected link. Confirm that a valid key records one event per change and an invalid key records none.
- Verify history and write permissions across reboot, EP Full Deploy and isolated restore. Confirm backup consistency under the intended write conditions.
- Check web-server rules for database files and test an operator account with site-specific permissions.
- Qualify logFloat and each additional firmware or hardware family separately.
