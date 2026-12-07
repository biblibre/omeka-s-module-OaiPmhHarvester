# Changelog (BibLibre modifications)

## [Unrealeased]

- Improve XPath evaluation (better error reporting and more expression avilable)
- Make the basic mapping rule more powerfull. (can now create values and operate on conditions).
- Convert the built-in `oai_dc` and `oai_dcterms` XPath configurations (and existing XPath configurations) to the new mapping rule format.
- Improve HarvestSource logs.
- Fix a bug where empty `until` and `from` query parameters were causing the request to fail in the OAI-PMH harvest job.
- Fixed a few unused imports.
- Add support for "URIs" custom vocab values in mappings.
- Move the update mode from the source settings to the harvest form. It must now be chosen at each harvest.

## [3.4.19-biblibre.8] - 2026-11-18

- Add schedulable (Cronical) action to harvest a source
- Remove empty parameters from OAI-PMH query to avoid errors with repositories
  that consider empty parameters as invalid

## [3.4.19-biblibre.7] - 2026-10-20

- Add 'Accept' header to HTTP requests sent to OAI-PMH repositories because
  some repositories refuse to reply when it is not set

## [3.4.19-biblibre.6] - 2026-10-02

- Fix french translation of "set"

## [3.4.19-biblibre.5] - 2026-10-02

- Move the update mode setting from source settings to harvest settings

## [3.4.19-biblibre.4] - 2026-04-30

- Add ability to update existing items

  There are two update modes:

  - Replace all metadata: Replace all existing property values by the OAI record's metadata
  - Replace all metadata except ARK identifiers: Same as "Replace all metadata"
    but preserve dcterms:identifiers values that start with "ark:/"

## [3.4.19-biblibre.3] - 2026-03-19

- Fix harversted item warn on api access for non admin

## [3.4.19-biblibre.2] - 2026-02-24

- Clean advanced search query

## [3.4.19-biblibre.1] - 2025-05-14

- Add sources and the ability to configure mappings for those sources
  <https://github.com/Daniel-KM/Omeka-S-module-OaiPmhHarvester/pull/7>

[3.4.19-biblibre.8]: https://github.com/biblibre/omeka-s-module-OaiPmhHarvester/releases/tag/v3.4.19-biblibre.8
[3.4.19-biblibre.7]: https://github.com/biblibre/omeka-s-module-OaiPmhHarvester/releases/tag/v3.4.19-biblibre.7
[3.4.19-biblibre.6]: https://github.com/biblibre/omeka-s-module-OaiPmhHarvester/releases/tag/v3.4.19-biblibre.6
[3.4.19-biblibre.5]: https://github.com/biblibre/omeka-s-module-OaiPmhHarvester/releases/tag/v3.4.19-biblibre.5
[3.4.19-biblibre.4]: https://github.com/biblibre/omeka-s-module-OaiPmhHarvester/releases/tag/v3.4.19-biblibre.4
[3.4.19-biblibre.3]: https://github.com/biblibre/omeka-s-module-OaiPmhHarvester/releases/tag/v3.4.19-biblibre.3
[3.4.19-biblibre.2]: https://github.com/biblibre/omeka-s-module-OaiPmhHarvester/releases/tag/v3.4.19-biblibre.2
[3.4.19-biblibre.1]: https://github.com/biblibre/omeka-s-module-OaiPmhHarvester/releases/tag/v3.4.19-biblibre.1
