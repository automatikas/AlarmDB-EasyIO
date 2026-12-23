# AlarmDB changes

## v2.10.0

FS32 firmware `V3.0b64-s1` requires **EP 3.6.29**. AlarmDB 2.9 was the last version to support CPT Tools.

- Accept AuthKey expiry dates with or without a time. Interpret a date alone as midnight UTC and reject invalid or expired dates.
- Match the URL and form keys sent by Sedona when both are present. Limit device access to ping and add.
- Preserve local operation without a key when the kit omits the field on loopback.
- Use the controller’s sign-in, permissions and CSRF protection for the web application. Derive ACK and note authors from the session.
- Preserve OFF values of zero. Handle missing optional payloads and CSV output on PHP 8.5.
- Remove the empty database template from the install directory. Initialize missing tables in the plugin's own SQLite database.
- Give new databases the plugin directory’s owner and group with mode `0660`. Keep existing database permissions unchanged.
- Use the Web App navigation header. Set `AlarmDbSettings.ui.menu.display` to `false` to hide it.
- Load the controller’s jQuery and CSRF helper. Retire the old standalone dark entry point, bundled jQuery and legacy settings file from this FS package.

The Sedona binaries and original demo data are unchanged. Tested on FS32 with firmware `V3.0b64-s1` and Web App `1.26.11.02`. See [installation and rollback](docs/installation.md) before upgrading older controllers.
