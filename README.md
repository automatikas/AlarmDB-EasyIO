# AlarmDB for EasyIO

Log alarms from Sedona, see which alarms are active, acknowledge them and leave notes for the next shift. You can also search the history and export it to CSV.

Store events on the local controller or send them to another EasyIO controller.

## Quick guide

**FS32 firmware `V3.0b64-s1` requires EP 3.6.29.** If you use CPT Tools, stay on AlarmDB 2.9.

Download [AlarmDB_v2.10.0.zip](https://github.com/automatikas/AlarmDB-EasyIO/releases/download/v2.10.0/AlarmDB_v2.10.0.zip) and unzip it. **Upgrading?** Back up and keep your existing `alarm.db`.

| Method | Copy the `alarmdb` folder into |
| --- | --- |
| FTP on the controller | `/web/sdcard/cpt/plugins/` |
| EP 3.6.29 on your PC | `grweb/FS/root/sdcard/cpt/plugins/` |

If you use EP, run **Full Deploy** after copying. Install the [ajsoAlarmDB Sedona kit](docs/sedona.md) if needed, then open **Graphics → Plugins → AlarmDB**.

That's it. Happy days!

[Installation and upgrades](docs/installation.md) · [Sedona and AuthKey](docs/sedona.md) · [Tests](docs/testing.md) · [Release notes](CHANGELOG.md) · [Original manual](https://automatikas.gitbooks.io/alarmdb-for-easyio/content/)

## Support the project

AlarmDB has been free and open source since 2017.

If AlarmDB makes your daily work easier, contributions are always welcome — whether through feedback, testing, bug reports, code or financial support.

Companies interested in sponsoring further development are welcome to get in touch.

## License and credits

Commercial use is permitted under the [MIT license](LICENSE). Third-party libraries retain their own notices.

[Andrius Jasiulionis](https://github.com/automatikas) created AlarmDB.

Thanks to [Vincent Wang](https://github.com/linsong) for his help integrating AlarmDB into the EasyIO Web App.
