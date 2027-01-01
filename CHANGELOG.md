# Changelog

## 0.2.1 - 2027-01-01

- Updated `egulias/email-validator`, `league/commonmark`, `nesbot/carbon` and `nette/utils` in the package's own development and CI, to clear published security advisories. The package's code has not changed. Your app has its own copies through Laravel: run `composer update egulias/email-validator league/commonmark nesbot/carbon nette/utils` to update them.

## 0.2.0 - 2026-12-23

- Added `item()` and `items()`: describe the products once and each platform is sent them under its own field names.
- Added `properties([...], for: 'meta')` for fields meant for one platform.
- Changed `only()` and `except()` to log a warning, not throw, when a platform is missing from the config. `only()` also logs one for a platform with no credentials.
- Changed `send()` to log a warning when no platform is set up.
- Changed `value()` to log a warning and leave the amount off, not throw, when the amount or currency code is not real.
- Fixed `value`, `currency` and `order_id` being dropped when given through `properties()`. Every platform now receives them.
- Fixed a username and password in a page URL being sent to the platforms.
- Added string amounts to `value()`, and integers to `orderId()`, so an Eloquent `decimal` cast can be passed as it is.
- Fixed a broken platform driver, a failing event listener, a log that cannot be written to and a queue that is down when a transaction commits each reaching the visitor.

Queued conversions from 0.1.0 cannot be read by 0.2.0. Let the queue empty before you upgrade.

## 0.1.0 - 2026-12-22

- Initial release: Meta, TikTok, Google Ads, LinkedIn and OpenAI Ads platforms, click ID capture, routing plans, queued sending and a testing fake.
