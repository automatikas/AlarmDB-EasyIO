# Sedona and AuthKey

Use the [ajsoAlarmDB kit](../sedona%20kit/ajsoAlarmDB/) matching the Sedona runtime. The FS32 bench running firmware `V3.0b64-s1` used `ajsoAlarmDB-8cf9dd08-2.0.0.25.kit` with Sedona 2. The kit is unchanged. Check the installed version in EP before adding one.

## First local event

Use an isolated `logBool` with no live I/O connections. Configure it while disabled.

| Property | Example |
| --- | --- |
| hostAddress and port | `127.0.0.1` and `80` on the tested FS32 |
| auth_key | Leave blank for local operation |
| AlarmText, AlarmValue, AlarmPriority | `TEST ON`, `1`, `1` |
| NormalText, NormalValue, NormalPriority | `TEST OFF`, `0`, `250` |
| Tags and Delay | `bench` and 1 second |

Start with the input false. Enable the component, wait until ready, then set the input true. Wait longer than the delay, refresh AlarmDB and return the input to false. Look for both entries in **Alarm log**. The second value must be zero. Check the clock and date filter if an event appears outside the expected range. Alarm timestamps come from Sedona. ACK and note timestamps come from the browser.

## Authentication

The plugin endpoint is `/sdcard/cpt/plugins/alarmdb/alarmdb_exporter.php`. The parameter name is `auth_key`.

| Caller | Required credentials | Permitted operation |
| --- | --- | --- |
| Local Sedona, IPv4 loopback on both ends | Blank kit field omits the parameter | GET `alarmdb-ping` and POST `alarmdb-add` |
| Sedona with a supplied key, including loopback | Enabled AuthKey feature and a valid key on the receiving controller | Same two operations |
| Remote Sedona | Valid receiver key required | Same two operations |
| Web operator | controller session and AlarmDB permission, CSRF token for POST | Read, note, ACK, delete and export |

Create the key on the **receiving** controller and configure the sending component with that key. The kit sends it in the ping URL. For add it sends the same value in the query and the form. When both values are present they must agree. Keep the browser session separate from device requests.

Web App `1.26.11.02` can save expiry as `YYYY-MM-DD` or `YYYY-MM-DD HH:MM:SS`. A date alone expires at **00:00:00 UTC at the start of that date**. For a bench test choose a future date. The adapter does not change the stored value.

The legacy kit uses HTTP and includes the key in URLs. Use an isolated bench or a protected transport between controllers. Limit access to request logs and revoke temporary test keys after use. Keep keys, full URLs, session cookies and controller backups out of issue reports.

## Troubleshooting

- If blank local operation works but a supplied key fails, check the receiver's UTC clock, the expiry date and the key on the receiver. An invalid supplied key is rejected even on loopback.
- For a remote failure, check the receiving endpoint, allowed transport and network reachability separately. A loopback key test exercises key validation only.
- The kit's numeric status can be a received byte count. Check the actual alarm log and the HTTP result before interpreting the number as an HTTP status.
- If an ACK or note fails, refresh the controller session and check the account's AlarmDB permission. The server takes the author from that account.
