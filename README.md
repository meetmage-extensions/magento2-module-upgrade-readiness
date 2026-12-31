# Upgrade Readiness for Magento 2

![Upgrade Readiness for Magento 2](docs/images/hero.webp)

A free upgrade planner for your Magento store. Pick the Magento and PHP version you want to move to, and one page
in the admin tells you, for **every installed extension, theme and app/code module**, whether it **works as it
is**, **needs an update** (and which version), or **blocks the upgrade**. You get it before you start the
upgrade, not halfway through a failed `composer update`.

> Tested on Magento Open Source 2.4.9 (PHP 8.3) with Hyvä. Admin and command line only, so it adds nothing to your
> storefront.

[![CI](https://github.com/meetmage-extensions/magento2-module-upgrade-readiness/actions/workflows/ci.yml/badge.svg)](https://github.com/meetmage-extensions/magento2-module-upgrade-readiness/actions/workflows/ci.yml)
![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)

## Why

Most of the work in a Magento upgrade is not Magento itself. It is the extensions: which ones have a version for
the new release, which ones need PHP 8.4 support, and which ones were abandoned years ago. Finding out usually
means trying `composer update`, reading the conflict, fixing one package, and trying again. This module works it
out in advance from the same data Composer uses.

For a single package, Composer can already tell you: `composer why-not magento/framework 103.0.9` lists what blocks
that version. This module answers the same question for every extension at once, and adds which version to update to.

## How it works

1. It reads the exact package versions the target Magento release ships (for example `magento/framework 103.0.9`,
   every core module, and libraries such as `monolog/monolog ^3.6`) from the Magento release list.
2. For every installed third-party Composer package it compares the package's own requirements with those
   versions and with the target PHP version.
3. If the installed version doesn't fit, it reads the package's published versions from Packagist and finds the
   newest one that does.

Each extension gets one status:

| Status | Meaning |
|---|---|
| **Ready** | The installed version already supports the target. If a newer version exists, it is mentioned. |
| **Update needed** | A newer version supports the target. The report shows the version and the `composer require` command. |
| **Blocks upgrade** | No published version supports the target yet. You see exactly which requirement conflicts. |
| **Ask vendor** | The installed version doesn't fit and the package isn't on Packagist (Marketplace or a private repository). |
| **Check code** | A module in `app/code`: checked against its `composer.json` when it has one, otherwise flagged for a manual check. |

Abandoned packages are flagged, with the replacement when the author named one. Packages that Magento installs
itself (core modules and the bundled extensions, such as Braintree) are left out, because they are upgraded with
Magento.

## The report

- **System → Other Settings → Upgrade Readiness**: choose the target Magento version (the newest patch of your
  current release line and of every newer line) and PHP version, then click **Check now**.
- A summary with the share of extensions that are ready now, counts per status, and a table with what to do for
  each one, worst first.
- **Download CSV** for your upgrade plan or a quote.
- **Command line**:

```bash
bin/magento meetmage:upgrade:check --list-targets                 # versions you can upgrade to
bin/magento meetmage:upgrade:check                                # newest Magento, newest PHP it supports
bin/magento meetmage:upgrade:check --target=2.4.8-p3 --php=8.3   # a specific target
bin/magento meetmage:upgrade:check --all                          # include extensions that are ready
bin/magento meetmage:upgrade:check --format=json                  # for scripts
bin/magento meetmage:upgrade:check --fail-on-blockers             # exit code 1 if something blocks the upgrade
```

## Privacy

The check reads public Composer metadata: the Magento release list (by default from the public
[Mage-OS mirror](https://mirror.mage-os.org/)) and package versions from Packagist. It sends **package names
only**. Your installed versions and store data never leave your server, and the comparison happens locally.
Responses are cached for 12 hours.

## Compatibility

| | Supported |
|---|---|
| Magento Open Source / Adobe Commerce | 2.4.6 – 2.4.9 |
| PHP | 8.1 – 8.5 |
| Storefront | Any (admin-only module): Luma, Hyvä, headless |

## Installation

```bash
composer require meetmage/module-upgrade-readiness
bin/magento module:enable MeetMage_UpgradeReadiness
bin/magento setup:upgrade
bin/magento cache:flush
```

Then open **System → Other Settings → Upgrade Readiness** and click **Check now**.

## Configuration

**Stores → Configuration → MeetMage → Upgrade Readiness**

| Setting | Default | Description |
|---|---|---|
| Look Up Public Package Data | Yes | Needed for the report (see Privacy) |
| Magento Release Feed | Mage-OS mirror | Composer metadata listing Magento releases (https only) |
| Package Repository | Packagist | Composer v2 metadata URL for extension versions (https only) |
| Leave Out | – | Package or module names to leave out, one per line; end with `*` for a vendor, e.g. `vendor/*` |

## Limits

- The check uses the requirements each package declares. A package that allows any Magento version (`*`) is
  reported as ready with a note to test it, because its code may still need changes.
- Only the direct requirements of each extension are checked, against everything the target release requires
  (including the `monolog`, `symfony` and `laminas` versions it lists). Conflicts deeper in the dependency tree are
  not found, and neither are packages that Composer refuses because of a security advisory (`block-insecure`).
- Mage-OS installations are not supported yet: `replace` and `provide` are not read, so results there can be wrong.
- Requirements are compared with Magento Open Source releases. Adobe Commerce adds its own modules; the shared
  core is the same, so results apply, but Commerce-only modules are not checked.
- Packages from Marketplace or private repositories can only be checked against what is installed, not against
  newer versions.
- Custom code in `app/code` is not analysed line by line.

**Ready** means that Composer should accept the extension, not that its code works. On a staging copy, run
`setup:di:compile`, PHP_CodeSniffer with the
[PHPCompatibility](https://github.com/PHPCompatibility/PHPCompatibility) standard over `app/code` and your third-party
extensions, and then your own tests.

## Need help with the upgrade?

The report tells you what needs doing. If you would like it done for you,
[Meet Shekhat](https://meetshekhat.com/services/magento-upgrades) offers fixed-price Magento upgrades, including
extensions, custom code, Hyvä and PHP.

## Development

```bash
composer config repositories.mage-os composer https://mirror.mage-os.org/
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

## Support

- Bugs and feature requests: [GitHub issues](https://github.com/meetmage-extensions/magento2-module-upgrade-readiness/issues)
- Custom Magento & Hyvä development: [meetshekhat.com](https://meetshekhat.com)

## License

[MIT](LICENSE) © 2026 Meet Shekhat
