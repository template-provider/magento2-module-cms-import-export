# Changelog

This project follows [Semantic Versioning](https://semver.org/).

## 3.0.1 - 2026-12-31

### Fixed

- An export that may not read a media file names it.
- Titles, texts and other values that are too long for the database were cut off. They are refused now.

## 3.0.0 - 2026-12-31

Read the [notes on the upgrade](README.md#upgrade). Archives of earlier versions can still be imported.

### Added

- Magento 2.4.7 to 2.4.9 with PHP 8.3 to 8.5.
- `--dry-run` shows what an import would do, and fails if the import would fail.
- Warnings about everything that arrives differently in the other shop: missing store views, themes and files, references
  by ID, and store views that lose a page or block.
- Exports contain the meta title of pages and the path of their custom theme.
- Exports contain images in single quotes, and those without quotes, like backgrounds of Page Builder.

### Changed

- An import is complete or changes no page, no block and no media file.
- `--cms-mode` and `--media-mode` are optional. Unknown values are refused.

### Fixed

- All commands ended with an error and the exit code 1, even if they had worked.
- An import with media files always stopped with "Unable to save image", after pages and blocks had been changed.
- An export replaced another one made within the same second.
- Magento could not be installed while the module was present, because its commands asked for store views too early.
- An import could leave two blocks or pages with the same identifier in one store view.
- Content for unknown store views was imported without any store view, again with every import. The next export failed.
- An export stopped at pages and blocks without content.

### Security

- Archives are no longer extracted. Paths and types of all media files are checked before anything is written, and the size
  of an archive is limited. Broken and encrypted archives are refused.
- An export contains only media files below `pub/media`. Before, only Magento's own check of paths prevented others, and it
  stopped the export.
- Files in private directories of `pub/media`, like uploads of customers, are neither exported nor imported.
- Other users of the server cannot read an archive.

### Removed

- PHP 8.2 and older, Magento 2.4.6 and older.
- The interface `Api\ContentInterface`.

## 1.1.1

### Fixed

- Import into shops with pages or blocks without store views.

## 1.1.0

### Added

- PHP 8.1.

## 1.0.0

- First release.
