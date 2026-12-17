# Changelog

All notable changes to `dns` will be documented in this file

## 2.12.0 - 2026-12-17

### Improvements

The opt-in `ReactDns` handler now queries requested record types concurrently. Multi-type lookups no longer wait for each type before starting the next one.

Record ordering, per-query timeouts, retries, nameserver fallback and error handling remain unchanged. Each concurrent query has its own TCP connection, so a closed connection cannot fail another record type.

### Compatibility

Existing `__invoke()`, `query()` and `queryNameserver()` overrides keep working with their original signatures. Subclasses that override these methods retain the single-type path. Default handlers and dependency requirements are unchanged.

Thanks to @mattiasgeniar for the contribution in https://github.com/spatie/dns/pull/133.

**Full changelog:** https://github.com/spatie/dns/compare/2.11.0...2.12.0

## 2.11.0 - 2026-12-16

### New feature

Add an opt-in `ReactDns` handler that queries nameservers from PHP without starting dig. Install `react/dns:^1.14` and select the handler with `useHandlers()` to use it.

The handler supports custom nameservers, timeouts, retries, DNSSEC records and `throwOnErrorResponse()`. Existing default handlers and runtime requirements are unchanged.

Includes comment cleanup and additional CNAME, PTR and SRV conversion coverage.

Thanks to @mattiasgeniar (Mattias Geniar) for the contribution in https://github.com/spatie/dns/pull/131.

**Full changelog:** https://github.com/spatie/dns/compare/2.10.1...2.11.0

## 2.10.1 - 2026-11-26

### Improvements

- Cache successful dig availability checks per executable path to avoid starting a version-check process before every lookup.
- Preserve native PHP fallback when a previously working dig binary stops working. Custom handler order remains respected, and query errors from a working dig still throw.
- Add regression coverage for the working-to-broken transition, custom fallback, and query failures.

Thanks to @mattiasgeniar for the contribution in #130.

**Full changelog:** https://github.com/spatie/dns/compare/2.10.0...2.10.1

## 2.10.0 - 2026-10-29

### New features

- Add opt-in `Dns::throwOnErrorResponse()` to distinguish DNS error responses such as `REFUSED` and `SERVFAIL` from empty answers when using dig.
- Expose the nameserver response status through `CouldNotFetchDns::$responseStatus`. `NOERROR` and `NXDOMAIN` remain valid responses. An error for any requested record type makes the entire lookup throw.

### Compatibility

- Default lookup behavior, existing exception constructor arguments, and PHP/dependency requirements are unchanged. This is a backward-compatible minor release.
- The native PHP handler retains its existing failure handling and reports no response status (`null`).

### Tests

- Cover empty answers, additional error statuses, TXT data that resembles a response header, and failures after a successful record type.

### Credits

Thanks to @mattiasgeniar for the contribution in #128.

**Full changelog:** https://github.com/spatie/dns/compare/2.9.0...2.10.0

## 2.9.0 - 2026-10-19

### New features

- Add DS and DNSKEY record support through dig, with parsing, serialization, and typed package flags: `Types::DNS_DS` and `Types::DNS_DNSKEY`.
- Request DNSSEC records explicitly by name or package flags. Existing default, `DNS_ALL`, and wildcard queries remain unchanged. The native PHP handler reports a clear error for these unsupported types.

### Tooling and compatibility

- Require PHP 8.4 or higher.
- Update Pest and Pint, test PHP 8.4 and 8.5 against lowest/latest dependencies, and enforce deprecation-free tests.
- Add deterministic DNSSEC handler coverage without depending on public DNSSEC availability in CI.

This is a feature release with no existing runtime API behavior changes. Projects using PHP 8.2 or 8.3 must upgrade PHP before installing this version.

### Credits

Thanks to @bessone for the original contribution in #126, continued and refined in #127.

**Full changelog:** https://github.com/spatie/dns/compare/2.8.1...2.9.0

## 2.8.1 - 2026-06-16

### What's Changed

* Support null MX and SRV records that use the root label by @mattiasgeniar in https://github.com/spatie/dns/pull/125

### New Contributors

* @mattiasgeniar made their first contribution in https://github.com/spatie/dns/pull/125

**Full Changelog**: https://github.com/spatie/dns/compare/2.8.0...2.8.1

## 2.8.0 - 2026-05-22

### What's Changed

* Fix namespace typos in README.md by @bessone in https://github.com/spatie/dns/pull/122
* Provide dig exit code in CouldNotFetchDns exception by @freekmurze in https://github.com/spatie/dns/pull/124

### New Contributors

* @bessone made their first contribution in https://github.com/spatie/dns/pull/122

**Full Changelog**: https://github.com/spatie/dns/compare/2.7.1...2.8.0

## 2.7.1 - 2025-11-26

### What's Changed

* Update issue template by @AlexVanderbist in https://github.com/spatie/dns/pull/116
* Added Symfony 8 support to all symfony/* packages. by @thecaliskan in https://github.com/spatie/dns/pull/119

### New Contributors

* @AlexVanderbist made their first contribution in https://github.com/spatie/dns/pull/116

**Full Changelog**: https://github.com/spatie/dns/compare/2.7.0...2.7.1

## 2.7.0 - 2025-04-17

### What's Changed

* Let users set a custom timeout or number of retries for the Dig handler by @Kovah in https://github.com/spatie/dns/pull/115

### New Contributors

* @Kovah made their first contribution in https://github.com/spatie/dns/pull/115

**Full Changelog**: https://github.com/spatie/dns/compare/2.6.0...2.7.0

## 2.6.0 - 2024-03-24

### What's Changed

* Fix: TXT parsing by @SRWieZ in https://github.com/spatie/dns/pull/109

### New Contributors

* @SRWieZ made their first contribution in https://github.com/spatie/dns/pull/109

**Full Changelog**: https://github.com/spatie/dns/compare/2.5.6...2.6.0

## 2.5.6 - 2024-01-19

### What's Changed

* Fix README.md by @lyrixx in https://github.com/spatie/dns/pull/107
* fix(dig): tell dig to not convert idn to locale string by @joelwurtz in https://github.com/spatie/dns/pull/106

### New Contributors

* @lyrixx made their first contribution in https://github.com/spatie/dns/pull/107
* @joelwurtz made their first contribution in https://github.com/spatie/dns/pull/106

**Full Changelog**: https://github.com/spatie/dns/compare/2.5.5...2.5.6

## 2.5.5 - 2023-12-26

### What's Changed

* Allow Symfony 7.x by @thecaliskan in https://github.com/spatie/dns/pull/104

### New Contributors

* @thecaliskan made their first contribution in https://github.com/spatie/dns/pull/104

**Full Changelog**: https://github.com/spatie/dns/compare/2.5.4...2.5.5

## 2.5.4 - 2023-05-27

### What's Changed

- Improve security by @freekmurze in https://github.com/spatie/dns/pull/103

**Full Changelog**: https://github.com/spatie/dns/compare/2.5.3...2.5.4

## 2.5.3 - 2023-01-11

### What's Changed

- Add PHP 8.2 Support by @patinthehat in https://github.com/spatie/dns/pull/99
- Make dig also work on Linux/MacOS by @dominikkukacka in https://github.com/spatie/dns/pull/100

### New Contributors

- @patinthehat made their first contribution in https://github.com/spatie/dns/pull/99
- @dominikkukacka made their first contribution in https://github.com/spatie/dns/pull/100

**Full Changelog**: https://github.com/spatie/dns/compare/2.5.2...2.5.3

## 2.5.2 - 2022-09-06

### What's Changed

- allow to query NS on root or tld nameservers by @scuben in https://github.com/spatie/dns/pull/98

### New Contributors

- @scuben made their first contribution in https://github.com/spatie/dns/pull/98

**Full Changelog**: https://github.com/spatie/dns/compare/2.5.1...2.5.2

## 2.5.1 - 2022-07-29

### What's Changed

- Fix PTR property naming. by @lwohn in https://github.com/spatie/dns/pull/96

**Full Changelog**: https://github.com/spatie/dns/compare/2.5.0...2.5.1

## 2.5.0 - 2022-07-14

### What's Changed

- Fix duplicated dig buildCommand by @0xb4lint in https://github.com/spatie/dns/pull/93
- Add PTR to supported record types. by @lwohn in https://github.com/spatie/dns/pull/94

### New Contributors

- @0xb4lint made their first contribution in https://github.com/spatie/dns/pull/93
- @lwohn made their first contribution in https://github.com/spatie/dns/pull/94

**Full Changelog**: https://github.com/spatie/dns/compare/2.4.7...2.5.0

## 2.4.7 - 2022-04-06

## What's Changed

- Remove dd() by @jasonlfunk in https://github.com/spatie/dns/pull/91

## New Contributors

- @jasonlfunk made their first contribution in https://github.com/spatie/dns/pull/91

**Full Changelog**: https://github.com/spatie/dns/compare/2.4.6...2.4.7

## 2.4.6 - 2022-04-06

- improve error handling of dig

**Full Changelog**: https://github.com/spatie/dns/compare/2.4.5...2.4.6

## 2.4.4 - 2021-12-21

## What's Changed

- fix test in windows by @ManojKiranA in https://github.com/spatie/dns/pull/85
- add support for Symfony 6 by @Nielsvanpach in https://github.com/spatie/dns/pull/86

## New Contributors

- @Nielsvanpach made their first contribution in https://github.com/spatie/dns/pull/86

**Full Changelog**: https://github.com/spatie/dns/compare/2.4.3...2.4.4

## 2.4.3 - 2021-12-18

## What's Changed

- Fix Undefined constant DNS_CAA in windows platform by @ManojKiranA in https://github.com/spatie/dns/pull/84

## New Contributors

- @ManojKiranA made their first contribution in https://github.com/spatie/dns/pull/84

**Full Changelog**: https://github.com/spatie/dns/compare/2.4.2...2.4.3

## 2.4.2 - 2021-11-25

- make compatible with PHP 8.1
- add `time` and `tries` parameters

## 2.4.1 - 2021-11-18

## What's Changed

- Added support for long TXT records (see rfc4408, section 3.1.3) by @hostep in https://github.com/spatie/dns/pull/81

## New Contributors

- @hostep made their first contribution in https://github.com/spatie/dns/pull/81

**Full Changelog**: https://github.com/spatie/dns/compare/2.4.0...2.4.1

## 2.4.0 - 2021-11-17

## What's Changed

- Add ability to use custom handlers by @freekmurze in https://github.com/spatie/dns/pull/78

**Full Changelog**: https://github.com/spatie/dns/compare/2.3.2...2.4.0

## 2.3.2 - 2021-11-02

- fix macroable behaviour

## 2.3.1 - 2021-11-02

- allow v1 of spatie/macroable

## 2.3.0 - 2021-11-02

- make `Record` macroable

## 2.2.0 - 2021-10-19

- add `guess` method to `Factory`

## 2.1.1 - 2021-08-04

- ensure accessed indexes do exist (#68)

## 2.1.0 - 2021-08-01

- Make records arrayable (#70)

## 2.0.2 - 2021-06-01

- always only return the requests record types (#63)

## 2.0.1 - 2021-06-01

- let `getRecords` return an array instead of a custom collection

## 2.0.0 - 2021-05-20

- near-total rewrite
- added methods on record types
- added support for multiple handlers
- drop support for any PHP 7.x (require >= 8.0)

## 1.6.0 - 2020-12-02

- add `of` method

## 1.5.0 - 2020-08-24

- add `noidnout`

## 1.4.3 - 2019-11-30

- drop support for PHP 7.3 and below

## 1.4.2 - 2019-05-17

- add support for NAPTR record type
- resolve symfony/process deprecation

## 1.4.1 - 2018-12-06

- throw a custom exception when dig fails

## 1.4.0 - 2018-09-13

- add CNAME and SRV record types

## 1.3.1 - 2018-02-20

- fix tests
- allow Symfony 4

## 1.3.0 - 2017-11-29

- add support for `CAA` records

## 1.2.0 - 2017-11-29

- add `useNameserver`

## 1.1.0 - 2017-11-03

- add `getDomain`

## 1.0.0 - 2017-11-03

- initial release
