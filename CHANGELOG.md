# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.0] - 2026-12-08

### Added
- Upgrade readiness report (System > Other Settings > Upgrade Readiness): pick a target Magento version and PHP
  version; every third-party Composer package, theme and app/code module is checked against the exact package
  versions that release ships and against the target PHP version.
- Statuses: ready, update needed (with the newest compatible version and the composer command), blocks upgrade,
  ask vendor (not on Packagist) and check code (app/code), plus abandoned-package flags.
- Packages Magento installs itself (core and bundled extensions) are left out.
- CSV download, leave-out list, and `bin/magento meetmage:upgrade:check` with `--target`, `--php`, `--all`,
  `--format=json`, `--fail-on-blockers` and `--list-targets`.
- Only package names are sent to Packagist and the Magento release feed; responses are cached for 12 hours.
