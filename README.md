# Retrieve DNS records

[![Latest Version on Packagist](https://img.shields.io/packagist/v/spatie/dns.svg?style=flat-square)](https://packagist.org/packages/spatie/dns)
[![Tests](https://github.com/spatie/dns/actions/workflows/tests.yml/badge.svg)](https://github.com/spatie/dns/actions/workflows/tests.yml)
[![Code style](https://github.com/spatie/dns/actions/workflows/php-cs-fixer.yml/badge.svg)](https://github.com/spatie/dns/actions/workflows/php-cs-fixer.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/spatie/dns.svg?style=flat-square)](https://packagist.org/packages/spatie/dns)

This package contains a class that can fetch DNS records.

```php
use Spatie\Dns\Dns;

$dns = new Dns();

$dns->getRecords('spatie.be'); // returns all available dns records

$dns->getRecords('spatie.be', 'A'); // returns only A records
```

You can use various methods to retrieve info of a record.

```php
$records = $dns->getRecords('spatie.be')

$hostNameOfFirstRecord = $records[0]->host();
```

## Support us

[<img src="https://spatie.be/github-ad-image/dns.jpg" width="419px" />](https://spatie.be/github-ad-click/dns)

We invest a lot of resources into creating [best in class open source packages](https://spatie.be/open-source). You can support us by [buying one of our paid products](https://spatie.be/open-source/support-us).

We highly appreciate you sending us a postcard from your hometown, mentioning which of our package(s) you are using. You'll find our address on [our contact page](https://spatie.be/about-us). We publish all received postcards on [our virtual postcard wall](https://spatie.be/open-source/postcards).

## Installation

This package requires PHP 8.4 or higher.

If you do not have [dig](https://linux.die.net/man/1/dig) installed you will need it.

You can install the package via composer:

```bash
composer require spatie/dns
```

## Usage

The class can get these record types: `A`, `AAAA`, `CNAME`, `NS`, `PTR`, `SOA`, `MX`, `SRV`, `TXT`, `DS`, `DNSKEY`, `CAA`, `NAPTR`.

`DS` and `DNSKEY` require [dig](#under-the-hood) or the [`ReactDns` handler](#querying-without-starting-dig) and must be requested explicitly; they are not included in the default query, `DNS_ALL`, or `'*'`. The native PHP handler throws a `CouldNotFetchDns` exception when either type is requested.

```php
use Spatie\Dns\Dns;

$dns = new Dns();

$dns->getRecords('spatie.be'); // returns all available dns records

$dns->getRecords('spatie.be', 'A'); // returns only A records
$dns->getRecords('spatie.be', ['A', 'CNAME']); // returns both A and CNAME records
$dns->getRecords('spatie.be', DNS_MX); // returns only MX records
$dns->getRecords('spatie.be', DNS_A | DNS_AAAA); // returns both A and AAAA records
```

DNSSEC records can be requested by name or using the package's bit flags (these are not native PHP constants or IANA type codes):

```php
use Spatie\Dns\Support\Types;

$dns->getRecords('icann.com', ['DS', 'DNSKEY']);
$dns->getRecords('icann.com', Types::DNS_DS | Types::DNS_DNSKEY);
```

`getRecords` will return an array with objects that implement the `Spatie\Dns\Records\Record` interface.

## Working with DNS records

Here's how you can fetch the first A-record of a domain.

```php
$ARecord = $dns->getRecords('spatie.be', 'A')[0];
```

These methods can be called on all records:

- `host()`: returns the host (`spatie.be`)
- `ttl()`: return the time to live (`900`)
- `class()`: returns the class (`IN`)
- `type()`: returns the type (`A`)

When converting a record to a string you'll get a string with all info separated with tabs.

```php
(string)$ARecord // returns `spatie.be.              900     IN      A       138.197.187.74`
```

Some records have additional methods available. For example, records of type A [have an additional `ip()` method](https://github.com/spatie/dns/blob/72bf709a44e19e5d8f0bc7e6c93cf70e7a1b18f3/src/Records/A.php#L6). To know which extra methods there are, check the docblocks above [all record classes](https://github.com/spatie/dns/tree/72bf709a44e19e5d8f0bc7e6c93cf70e7a1b18f3/src/Records) in the source code.

## Using a specific nameserver

You can get records from a specific nameserver.

```php
use Spatie\Dns\Dns;

(new Dns)
    ->useNameserver('ns1.openminds.be') // use ns1.openminds.be
    ->getRecords('spatie.be');
```

## Specify retries and timeouts for Dig

Dig can be configured to retry a DNS query after a certain timeout. Use `setRetries()` or `setTimeout()` to configure
those settings. The timeout is specified in seconds.

```php
use Spatie\Dns\Dns;

(new Dns)
    ->setRetries(4) // try 4 times
    ->setTimeout(5) // wait 5 seconds for a reply from the nameserver
    ->getRecords('spatie.be');
```

## Handling error responses

A nameserver can answer a query with an error status instead of records. For example, it can answer `REFUSED` when it does not serve the zone or rate limits you, or `SERVFAIL` when it cannot resolve the name. With dig, those queries return no records by default, the same as a name that has no records of that type.

Call `throwOnErrorResponse()` to tell the two apart. A `CouldNotFetchDns` exception is then thrown for any status other than `NOERROR` and `NXDOMAIN`. Its `responseStatus` property holds the status the nameserver sent.

```php
use Spatie\Dns\Dns;
use Spatie\Dns\Exceptions\CouldNotFetchDns;

try {
    $records = (new Dns)
        ->useNameserver('ns1.openminds.be')
        ->throwOnErrorResponse()
        ->getRecords('spatie.be');
} catch (CouldNotFetchDns $exception) {
    $exception->responseStatus; // e.g. 'REFUSED'
}
```

When you query several record types at once, one error response makes the whole call throw.

The dig and `ReactDns` handlers can read the response status. The native `dns_get_record()` handler already throws a `CouldNotFetchDns` exception when a lookup fails, with or without this option, and `responseStatus` is then `null`.

## Guessing a record

When you have a string that contains a dns record, you can convert it to a `Record`

```php
use \Spatie\Dns\Support\Factory();

// returns instance of \Spatie\Dns\Records\CNAME
(new Factory())->guess('www.spatie.be.       300     IN      CNAME   spatie.be.');
```

## Using custom handlers

A `Handler` is responsible for fetching DNS records of a certain type.

By default, these handlers that ship with the package are used:

- `Spatie\Dns\Handlers\Dig`
- `Spatie\Dns\Handlers\DnsGetRecord`

You can create custom handlers. A valid handler is any class that extends from `Spatie\Dns\Handlers\Handler`.

A custom handler class can be used by passing it to `useHandlers` on `Spatie\Dns\Dns`.

```php
$results = (new Dns)
    ->useHandlers([new YourCustomHandler()])
    ->getRecords('spatie.be');
```

## Querying without starting dig

The dig handler starts a `dig` process to fetch records. When you run many lookups, starting those processes costs more CPU time than the lookups themselves.

The `ReactDns` handler sends the queries from inside PHP instead, so no process is started, and it asks for all record types at the same time. It returns the same records as the dig handler, and it supports `useNameserver()`, `setTimeout()`, `setRetries()` and `throwOnErrorResponse()` in the same way. It needs the [react/dns](https://github.com/reactphp/dns) package.

Subclasses that override `__invoke()`, `query()` or `queryNameserver()` keep querying one record type at a time through those methods.

```bash
composer require react/dns:^1.14
```

```php
use Spatie\Dns\Dns;
use Spatie\Dns\Handlers\ReactDns;
use Spatie\Dns\Support\Factory;

$records = (new Dns)
    ->useHandlers([new ReactDns(new Factory)])
    ->getRecords('spatie.be');
```

Like dig, a nameserver given as a hostname is looked up on every query. Without a nameserver, the handler uses the nameservers of the system, for example from `/etc/resolv.conf`, and like dig it asks the next one when a nameserver does not reply. When the system nameservers cannot be found, for example on a Windows version without `wmic`, a `CouldNotFetchDns` exception is thrown, and you pass a nameserver with `useNameserver()` instead. Looking up a Unicode domain name, such as `münchen.de`, needs the `intl` extension.

## Under the hood

We will use [dig](https://wiki.ubuntuusers.de/dig/) to fetch DNS info. If it is not installed on your system, we'll call the native `dns_get_record()` function.

### Testing

``` bash
composer test
```

### Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information what has changed recently.

## Contributing

Please see [CONTRIBUTING](https://github.com/spatie/.github/blob/main/CONTRIBUTING.md) for details.

### Security

If you've found a bug regarding security please mail [security@spatie.be](mailto:security@spatie.be).

## Postcardware

You're free to use this package, but if it makes it to your production environment we highly appreciate you sending us a postcard from your hometown, mentioning which of our package(s) you are using.

Our address is: Spatie, Kruikstraat 22, 2018 Antwerp, Belgium.

We publish all received postcards [on our company website](https://spatie.be/en/opensource/postcards).

## Credits

- [Harish Toshniwal](https://github.com/introwit)
- [Tom Witkowski](https://github.com/Gummibeer)
- [Freek Van der Herten](https://github.com/freekmurze)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
