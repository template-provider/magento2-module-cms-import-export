# CMS Import Export for Magento 2

A small, public Magento 2 module that exports CMS pages and blocks with their images and imports them into another shop.
This file is for humans and agents. The [README](README.md) says what users can expect.

## Rules

- The repository is public. No customer names, internal hosts, addresses or credentials, also not in tests, archives and
  commits.
- Archives of every released version stay importable. `Test/Shop/_files` contains two made by version 1.1.1.
- Names, options and modes of the commands stay the same.
- The module is based on the work of others, see [NOTICE](NOTICE). Its license cannot be changed by us alone.
- Never weaken or skip a check to get it green. An exception stands at its one place with a reason.
- Push, tag and release only when the owner asks for it.

## Commands

```bash
composer install
composer check          # static checks and unit tests, before every commit; about a minute
composer fix            # repair what the tools can repair
composer mutation       # does a unit test fail when the logic changes?
dev/magento up          # start two test shops (Magento 2.4.9, PHP 8.5); the first time takes 10 to 30 minutes
dev/magento test        # export from one shop, import into the other
dev/magento stop        # stop the shops, keep their data
composer qa             # everything on every supported version; more than an hour
```

`dev/magento <command> 2.4.7` uses another version; without arguments it lists all.

## Structure

| Path | Content |
|---|---|
| `Console/Command` | the commands: options, messages and exit codes; no decisions |
| `Model/Exporter.php`, `Model/Importer.php` | the two procedures, step by step |
| `Model/Planner.php` | decides what happens with every page and block, before anything is written |
| `Model/Matcher.php` | which existing page or block belongs to which one in the archive, if store views are grouped differently |
| `Model/MediaPath.php` | the one place that decides which files may be read and written |
| `Model/Archive` | the ZIP file and the format of `cms.json` |
| `Model/Magento` | everything that reads or writes the database and the disk |
| `Test/Unit` | logic, without Magento running |
| `Test/Shop` | the commands in two real shops, whose store views have different IDs |
| `dev/` | the test shops; `dev/shop.php` fills them and prints their content |

## Code

- Strict types, constructor injection, no ObjectManager.
- Archives and content are written by others. Never extract an archive, never use a name from it as a path without
  `MediaPath`, never read more than it states.
- Everything that can be known before writing is checked before writing. A dry run must show the same as the import.
- Nothing is lost silently: what cannot be exported or imported as it is gets a warning.
- The commands use proxies: Magento creates all commands whenever `bin/magento` runs, even during its installation.
- The module must run on PHP 8.3: no newer syntax.
- Comments say why, not what.

## Commits

Conventional Commits, English, the reason in the body. Changes that users notice go into the [changelog](CHANGELOG.md).
