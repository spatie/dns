<?php

use React\Dns\Model\Message;
use React\Dns\Model\Record as ResourceRecord;
use React\Dns\Query\Query;
use Spatie\Dns\Dns;
use Spatie\Dns\Exceptions\CouldNotFetchDns;
use Spatie\Dns\Handlers\Dig;
use Spatie\Dns\Handlers\Handler;
use Spatie\Dns\Handlers\ReactDns;
use Spatie\Dns\Support\Factory;
use Spatie\Dns\Test\TestClasses\CustomHandler;

it('returns the same records as dig', function (string $domain, string $nameserver, string|array $type) {
    $react = recordStrings(new ReactDns(new Factory), $domain, $nameserver, $type);
    $dig = recordStrings(new Dig(new Factory), $domain, $nameserver, $type);

    expect($react)->not->toBeEmpty()->toBe($dig);
})->with([
    ['cloudflare.com', 'ns3.cloudflare.com', 'A'],
    ['cloudflare.com', 'ns3.cloudflare.com', 'AAAA'],
    ['cloudflare.com', 'ns3.cloudflare.com', 'NS'],
    ['cloudflare.com', 'ns3.cloudflare.com', 'SOA'],
    ['cloudflare.com', 'ns3.cloudflare.com', 'MX'],
    ['cloudflare.com', 'ns3.cloudflare.com', 'TXT'],
    ['cloudflare.com', 'ns3.cloudflare.com', 'CAA'],
    ['cloudflare.com', 'ns3.cloudflare.com', 'DNSKEY'],
    ['cloudflare.com', 'a.gtld-servers.net', 'DS'],
    ['cloudflare.com.', 'ns3.cloudflare.com', 'MX'],
    ['münchen.de', 'a.nic.de', 'NS'],
    ['cloudflare.com', 'ns3.cloudflare.com', ['A', 'AAAA', 'NS', 'SOA', 'MX', 'TXT', 'CAA']],
]);

it('closes the connection of an answer that was too large for UDP', function () {
    $dns = Dns::query()->useHandlers([new ReactDns(new Factory)])->useNameserver('ns3.cloudflare.com');

    $openStreams = count(get_resources('stream'));

    $dns->getRecords('cloudflare.com', DNS_TXT);

    expect(get_resources('stream'))->toHaveCount($openStreams);
});

it('throws when a real nameserver refuses the query', function () {
    $dns = Dns::query()
        ->useHandlers([new ReactDns(new Factory)])
        ->useNameserver('ns1.digitalocean.com')
        ->throwOnErrorResponse();

    expect(fn () => $dns->getRecords('google.com', DNS_A))
        ->toThrow(fn (CouldNotFetchDns $exception) => expect($exception->responseStatus)->toBe('REFUSED'));
});

it('names the error status the way dig does', function (int $responseCode, string $status) {
    $dns = reactDnsAnswering(dnsMessage(responseCode: $responseCode))->throwOnErrorResponse();

    expect(fn () => $dns->getRecords('spatie.be', DNS_A))
        ->toThrow(fn (CouldNotFetchDns $exception) => expect($exception->responseStatus)->toBe($status));
})->with([
    [Message::RCODE_REFUSED, 'REFUSED'],
    [15, 'RESERVED15'],
]);

it('returns the records of a successful answer when asked to throw', function (int $responseCode) {
    $dns = reactDnsAnswering(dnsMessage(
        responseCode: $responseCode,
        answers: [new ResourceRecord('spatie.be', Message::TYPE_A, Message::CLASS_IN, 300, '138.197.187.74')],
    ))->throwOnErrorResponse();

    expect($dns->getRecords('spatie.be', DNS_A))->toHaveCount(1);
})->with([Message::RCODE_OK, Message::RCODE_NAME_ERROR]);

it('returns no records for an error status when not asked to throw', function () {
    $dns = reactDnsAnswering(dnsMessage(responseCode: Message::RCODE_REFUSED));

    expect($dns->getRecords('spatie.be', DNS_A))->toBe([]);
});

it('throws without a response status after the configured number of tries', function (array $types) {
    $dns = Dns::query()
        ->useHandlers([new ReactDns(new Factory)])
        ->useNameserver('192.0.2.1')
        ->setTimeout(1)
        ->setRetries(2);

    $start = microtime(true);

    expect(fn () => $dns->getRecords('spatie.be', $types))
        ->toThrow(fn (CouldNotFetchDns $exception) => expect($exception->responseStatus)->toBeNull());

    expect(microtime(true) - $start)->toBeGreaterThanOrEqual(2.0)->toBeLessThan(3.0);
})->with([
    'one type' => [['A']],
    'concurrent types' => [['A', 'MX', 'TXT']],
]);

it('sends the queries for all types at once', function () {
    $handler = new class(new Factory) extends ReactDns
    {
        protected function systemNameservers(): array
        {
            return ['192.0.2.1', '1.1.1.1'];
        }
    };

    $dns = Dns::query()->useHandlers([$handler])->setTimeout(1)->setRetries(1);

    $start = microtime(true);

    expect($dns->getRecords('cloudflare.com', ['A', 'MX', 'TXT']))->not->toBeEmpty();

    expect(microtime(true) - $start)->toBeGreaterThanOrEqual(1.0)->toBeLessThan(2.0);
});

it('does not fall back to the next handler when a query fails', function () {
    $dns = Dns::query()
        ->useHandlers([new ReactDns(new Factory), new CustomHandler])
        ->useNameserver('192.0.2.1')
        ->setTimeout(1)
        ->setRetries(1);

    expect(fn () => $dns->getRecords('spatie.be', DNS_A))->toThrow(CouldNotFetchDns::class);
});

it('asks the next system nameserver when the first one does not reply', function () {
    $handler = new class(new Factory) extends ReactDns
    {
        protected function systemNameservers(): array
        {
            return ['192.0.2.1', '1.1.1.1'];
        }
    };

    $records = Dns::query()->useHandlers([$handler])->setTimeout(1)->setRetries(1)->getRecords('cloudflare.com', DNS_A);

    expect($records)->not->toBeEmpty();
});

it('spends the extra tries on the first nameserver and asks the others once', function () {
    $handler = new class(new Factory) extends ReactDns
    {
        protected function systemNameservers(): array
        {
            return ['192.0.2.1', '192.0.2.2'];
        }
    };

    $start = microtime(true);

    $dns = Dns::query()->useHandlers([$handler])->setTimeout(1)->setRetries(2);

    expect(fn () => $dns->getRecords('spatie.be', DNS_A))->toThrow(CouldNotFetchDns::class);

    expect(microtime(true) - $start)->toBeGreaterThanOrEqual(3.0)->toBeLessThan(4.0);
});

it('asks the next nameserver only for the types that got no reply', function () {
    $handler = new class(new Factory) extends ReactDns
    {
        public array $asked = [];

        protected function systemNameservers(): array
        {
            return ['192.0.2.1', '192.0.2.2'];
        }

        protected function queryNameserverForTypes(array $queries, string $nameserver, int $tries): array
        {
            $this->asked[] = $nameserver.' '.implode(',', array_keys($queries))." {$tries}";

            $answer = dnsMessage(answers: [
                new ResourceRecord('spatie.be', Message::TYPE_A, Message::CLASS_IN, 300, '192.0.2.10'),
                new ResourceRecord('spatie.be', Message::TYPE_MX, Message::CLASS_IN, 300, ['priority' => 10, 'target' => 'mail.spatie.be']),
            ]);

            if ($nameserver === '192.0.2.1') {
                return ['MX' => new RuntimeException('no reply'), 'A' => $answer];
            }

            return ['MX' => $answer];
        }
    };

    $records = Dns::query()->useHandlers([$handler])->getRecords('spatie.be', ['MX', 'A']);

    expect(array_map(fn ($record) => $record->type(), $records))->toBe(['A', 'MX'])
        ->and($handler->asked)->toBe(['192.0.2.1 A,MX 2', '192.0.2.2 MX 1']);
});

it('preserves existing subclass hooks for multiple record types', function (ReactDns $handler) {
    $records = Dns::query()->useHandlers([$handler])->useNameserver('127.0.0.1')
        ->getRecords('spatie.be', ['MX', 'A']);

    expect(array_map(fn ($record) => $record->type(), $records))->toBe(['A', 'MX'])
        ->and(array_map(fn ($record) => $record->host(), $records))->toBe(['override.spatie.be', 'override.spatie.be']);
})->with([
    '__invoke' => fn () => new class(new Factory) extends ReactDns
    {
        public function __invoke(string $domain, int $flag, string $type): array
        {
            return parent::__invoke('override.'.$domain, $flag, $type);
        }

        protected function queryNameserverForTypes(array $queries, string $nameserver, int $tries): array
        {
            return array_map(fn (Query $query) => dnsMessage(answers: [
                new ResourceRecord($query->name, Message::TYPE_A, Message::CLASS_IN, 300, '192.0.2.10'),
                new ResourceRecord($query->name, Message::TYPE_MX, Message::CLASS_IN, 300, ['priority' => 10, 'target' => 'mail.spatie.be']),
            ]), $queries);
        }
    },
    'query' => fn () => new class(new Factory) extends ReactDns
    {
        protected function query(Query $query, array $nameservers, string $description): Message
        {
            return dnsMessage(answers: [
                new ResourceRecord('override.spatie.be', Message::TYPE_A, Message::CLASS_IN, 300, '192.0.2.10'),
                new ResourceRecord('override.spatie.be', Message::TYPE_MX, Message::CLASS_IN, 300, ['priority' => 10, 'target' => 'mail.spatie.be']),
            ]);
        }
    },
    'queryNameserver' => fn () => new class(new Factory) extends ReactDns
    {
        protected function queryNameserver(Query $query, string $nameserver, int $tries): Message
        {
            return dnsMessage(answers: [
                new ResourceRecord('override.spatie.be', Message::TYPE_A, Message::CLASS_IN, 300, '192.0.2.10'),
                new ResourceRecord('override.spatie.be', Message::TYPE_MX, Message::CLASS_IN, 300, ['priority' => 10, 'target' => 'mail.spatie.be']),
            ]);
        }
    },
]);

it('reports the first failing type in record order rather than completion order', function (bool $transportFailure) {
    $handler = new class(new Factory) extends ReactDns
    {
        public bool $transportFailure;

        protected function queryNameserverForTypes(array $queries, string $nameserver, int $tries): array
        {
            return [
                'TXT' => new RuntimeException('TXT failed first'),
                'MX' => $this->transportFailure
                    ? new RuntimeException('MX failed last')
                    : dnsMessage(responseCode: Message::RCODE_REFUSED),
                'A' => dnsMessage(answers: [
                    new ResourceRecord('spatie.be', Message::TYPE_A, Message::CLASS_IN, 300, '192.0.2.10'),
                ]),
            ];
        }
    };

    $handler->transportFailure = $transportFailure;

    $dns = Dns::query()->useHandlers([$handler, new CustomHandler])->useNameserver('127.0.0.1')->throwOnErrorResponse();

    expect(fn () => $dns->getRecords('spatie.be', ['TXT', 'MX', 'A']))
        ->toThrow(function (CouldNotFetchDns $exception) use ($transportFailure) {
            expect($exception->getMessage())->toContain('spatie.be MX @127.0.0.1')
                ->and($exception->responseStatus)->toBe($transportFailure ? null : 'REFUSED')
                ->and($exception->getPrevious()?->getMessage())->toBe($transportFailure ? 'MX failed last' : null);
        });
})->with([true, false]);

it('throws when the nameserver hostname does not resolve', function () {
    Dns::query()
        ->useHandlers([new ReactDns(new Factory)])
        ->useNameserver('nameserver.invalid')
        ->getRecords('spatie.be', DNS_A);
})->throws(CouldNotFetchDns::class);

it('does not look up the nameserver when no type is asked for', function () {
    $dns = Dns::query()->useHandlers([new ReactDns(new Factory)])->useNameserver('nameserver.invalid');

    expect($dns->getRecords('spatie.be', []))->toBe([]);
});

it('only returns records of the requested type, from the answer and the authority section', function () {
    $soa = [
        'mname' => 'ns1.example.com',
        'rname' => 'hostmaster.example.com',
        'serial' => 2026112401,
        'refresh' => 10800,
        'retry' => 3600,
        'expire' => 604800,
        'minimum' => 3600,
    ];

    $dns = reactDnsAnswering(dnsMessage(
        answers: [
            new ResourceRecord('www.spatie.be', Message::TYPE_CNAME, Message::CLASS_IN, 300, 'spatie.be'),
            new ResourceRecord('spatie.be', Message::TYPE_SOA, Message::CLASS_IN, 300, $soa),
        ],
        authority: [
            new ResourceRecord('be', Message::TYPE_SOA, Message::CLASS_IN, 600, $soa),
        ],
    ));

    $hosts = array_map(fn ($record) => $record->host(), $dns->getRecords('www.spatie.be', DNS_SOA));

    expect($hosts)->toBe(['spatie.be', 'be']);
});

it('turns the answer into the record that dig output gives', function (string $type, int $typeCode, mixed $data, string $digLine) {
    $dns = reactDnsAnswering(dnsMessage(
        answers: [new ResourceRecord('example.com', $typeCode, Message::CLASS_IN, 86400, $data)],
    ));

    $records = $dns->getRecords('example.com', $type);

    expect(array_map('strval', $records))->toBe([(string) (new Factory)->parse($type, $digLine)]);
})->with([
    'DS' => [
        'DS',
        43,
        pack('nCC', 60485, 5, 1).hex2bin('2bb183af5f22588179a53b0a98631fad1a292118'),
        'example.com. 86400 IN DS 60485 5 1 2BB183AF5F22588179A53B0A98631FAD1A292118',
    ],
    'DNSKEY' => [
        'DNSKEY',
        48,
        pack('nCC', 257, 3, 13).base64_decode('mdsswUyr3DPW132mOi8V9xESWE8jTo0dxCjjnopKl+GqJxpVXckHAeF+KkxLbxILfDLUT0rAK9iUzy1L53eKGQ=='),
        'example.com. 86400 IN DNSKEY 257 3 13 mdsswUyr3DPW132mOi8V9xESWE8jTo0d xCjjnopKl+GqJxpVXckHAeF+KkxLbxIL fDLUT0rAK9iUzy1L53eKGQ==',
    ],
    'TXT with escapes' => [
        'TXT',
        Message::TYPE_TXT,
        ["say \"hi\" \\ caf\u{e9}", "tab\there"],
        'example.com. 86400 IN TXT "say \"hi\" \\\\ caf\195\169" "tab\009here"',
    ],
    'null MX' => [
        'MX',
        Message::TYPE_MX,
        ['priority' => 0, 'target' => ''],
        'example.com. 86400 IN MX 0 .',
    ],
    'CNAME' => [
        'CNAME',
        Message::TYPE_CNAME,
        'target.example.com',
        'example.com. 86400 IN CNAME target.example.com.',
    ],
    'PTR' => [
        'PTR',
        Message::TYPE_PTR,
        'host.example.com',
        'example.com. 86400 IN PTR host.example.com.',
    ],
    'SRV' => [
        'SRV',
        Message::TYPE_SRV,
        ['priority' => 10, 'weight' => 20, 'port' => 8443, 'target' => 'service.example.com'],
        'example.com. 86400 IN SRV 10 20 8443 service.example.com.',
    ],
    'unavailable SRV' => [
        'SRV',
        Message::TYPE_SRV,
        ['priority' => 0, 'weight' => 0, 'port' => 0, 'target' => ''],
        'example.com. 86400 IN SRV 0 0 0 .',
    ],
]);

function recordStrings(Handler $handler, string $domain, string $nameserver, string|array $type): array
{
    $records = array_map('strval', Dns::query()
        ->useHandlers([$handler])
        ->useNameserver($nameserver)
        ->getRecords($domain, $type));

    sort($records);

    return $records;
}

function reactDnsAnswering(Message $response): Dns
{
    $handler = new class(new Factory) extends ReactDns
    {
        public Message $response;

        protected function queryNameserverForTypes(array $queries, string $nameserver, int $tries): array
        {
            return array_map(fn () => $this->response, $queries);
        }
    };

    $handler->response = $response;

    return Dns::query()->useHandlers([$handler])->useNameserver('127.0.0.1');
}

function dnsMessage(int $responseCode = Message::RCODE_OK, array $answers = [], array $authority = []): Message
{
    $message = new Message;
    $message->rcode = $responseCode;
    $message->answers = $answers;
    $message->authority = $authority;

    return $message;
}
