# CMS Import Export for Magento 2

Exports all CMS pages or blocks of a Magento 2 shop, with the images they use, into a ZIP archive, and imports it into
another shop. Everything happens on the command line; there is no page in the backend.

| Module | Magento Open Source / Adobe Commerce | PHP |
|---|---|---|
| 3.x | 2.4.7 to 2.4.9 | 8.3 to 8.5 |
| 1.x | earlier versions | 7.4, 8.1 and 8.2 |

Tested with Magento Open Source.

## Installation

```bash
composer require template-provider/magento2-module-cms-import-export
bin/magento module:enable TemplateProvider_CmsImportExport
bin/magento setup:upgrade
```

## Export

```bash
bin/magento template-provider:export:cms-pages
bin/magento template-provider:export:cms-blocks
```

Each command writes an archive like `var/cms-import-export/export/cms_20260131_120000.zip` and prints its path.

## Import

Copy the archive into `var/cms-import-export/export` of the other shop.

```bash
# only show what would happen
bin/magento template-provider:import:cms-data --file-name=cms_20260131_120000.zip --dry-run

bin/magento template-provider:import:cms-data --file-name=cms_20260131_120000.zip
```

| Option | Values | Meaning |
|---|---|---|
| `--file-name` | | the archive, relative to `var/cms-import-export/export` |
| `--cms-mode` | `update` (default), `skip` | replace or keep pages and blocks that exist already |
| `--media-mode` | `update` (default), `skip`, `none` | replace or keep files that exist already, or do not import any |
| `--dry-run` | | change nothing, only show what would happen |
| `-v` | | list every page, block and file |

The exit code is 0 after success, 1 if the import failed and 2 for wrong options. Warnings and errors go to the standard
error output; `-q` only hides the warnings. A warning does not change the exit code, also not if content was left out.

### What exactly happens

- **All or nothing.** If something cannot be saved, no page and no block is imported, and media files are as they were
  before.
- **A dry run really saves everything in the database and takes it back**, so it also fails if Magento would refuse a page.
  It takes about as long as the import and uses up some IDs, but writes no media files and leaves the caches alone. It
  cannot know whether the disk is full or not writable, and what other modules do after pages and blocks are saved for good.
  Modules that call other systems already while a page or block is saved do so in a dry run as well.
- **Store views** are recognised by their code. Content for store views the shop does not have is left out with a warning.
- **A page or block exists already** if there is one with the same identifier in at least one of the same store views. It
  then gets the content and the store views of the archive. If it had more store views before, it disappears from them, and
  a warning says so. If more of them exist than the archive contains for these store views, the import is refused.
- **The custom theme** is recognised by its path, because its ID differs between shops.
- **Media files** are those the content refers to with `{{media url=…}}`. Only images, videos, audio, PDF, office documents,
  text and ZIP files are exported and imported, never scripts, and nothing from private directories like `customer` and
  `downloadable`. The rest is left out with a warning. Another module can add types and private directories in its `di.xml`,
  see `MediaPath` in [etc/di.xml](etc/di.xml).
- An archive may contain up to 64 MiB of content and 2 GiB of media files, also adjustable in `di.xml` (`ArchiveReader`).

### Limits

- Widgets that refer to a page, block, product or category by ID may show something else in another shop. The import warns
  about it. Use the identifier of blocks where possible.
- Files that are not referred to with `{{media url=…}}`, for example by their full address, are not part of the archive.
- A custom layout update that was selected for a page has to be selected again by hand. The export warns about it.
- Page hierarchies, versions and staging of Adobe Commerce are not exported.
- The export reads media files from the local disk, not from a remote storage.

### Security

Whoever creates an archive decides what your visitors see: content may contain scripts, and pages may contain layout XML,
which can also run code of the shop. Import only archives you trust, and use `--dry-run` first. What an archive can never do
is write outside `pub/media` or put a script there.

An archive also contains pages and blocks that are not published. Only the owner and the group can read it.

## Upgrade

Archives of versions 1.0 to 1.1 can be imported. The names of the commands, their options and modes stay the same. This is
different:

- Magento 2.4.7 and PHP 8.3 are the minimum.
- Commands return the exit code 0 after success. Before, they always failed at the end, even if they had done their work.
- `--cms-mode` and `--media-mode` may be left out, and unknown values are refused. Before, an unknown value meant `update`.
- An import with an error changes no page and no block. Before, everything up to the error was imported.
- Content without a store view in this shop is left out. Before, it was imported again and again without any store view.
- Two blocks for one store view each are no longer merged into one that is meant for both; the import is refused.
- Archives can only be read by the owner and the group of the file.
- Media files are only imported for pages and blocks that are imported themselves, only of the types above, and
  not into private directories.
- The messages of the commands are different, except for "A total of … item(s) have been imported/updated."
- All PHP classes are new. `Api\ContentInterface` is gone. In your own code use:

  ```php
  // TemplateProvider\CmsImportExport\Model\Importer, with ImportMode from the same namespace
  $importer->import($absolutePath, ImportMode::Update, ImportMode::Update, dryRun: false);
  ```

## Development

[AGENTS.md](AGENTS.md) describes the structure, the rules and the tests. Please report security problems as described in
[SECURITY.md](SECURITY.md).

## License

[OSL-3.0](LICENSE.txt) and [AFL-3.0](LICENSE_AFL.txt). The module is based on
[MSP_CmsImportExport](https://github.com/magespecialist/m2-MSP_CmsImportExport) by MageSpecialist, see [NOTICE](NOTICE).
