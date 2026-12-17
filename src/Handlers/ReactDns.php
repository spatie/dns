<?php

namespace Spatie\Dns\Handlers;

use Composer\InstalledVersions;
use React\Dns\Config\Config;
use React\Dns\Model\Message;
use React\Dns\Model\Record as ResourceRecord;
use React\Dns\Query\Query;
use React\Dns\Query\RetryExecutor;
use React\Dns\Query\SelectiveTransportExecutor;
use React\Dns\Query\TcpTransportExecutor;
use React\Dns\Query\TimeoutException;
use React\Dns\Query\TimeoutExecutor;
use React\Dns\Query\UdpTransportExecutor;
use React\EventLoop\LoopInterface;
use React\EventLoop\StreamSelectLoop;
use React\Promise\PromiseInterface;
use Spatie\Dns\Exceptions\CouldNotFetchDns;
use Spatie\Dns\Records\Record;
use Throwable;

class ReactDns extends Handler
{
    protected ?int $timeout = 2;

    protected ?int $retries = 2;

    /** @var array<string, int> */
    protected array $typeCodes = [
        'A' => 1,
        'NS' => 2,
        'CNAME' => 5,
        'SOA' => 6,
        'PTR' => 12,
        'MX' => 15,
        'TXT' => 16,
        'AAAA' => 28,
        'SRV' => 33,
        'DS' => 43,
        'DNSKEY' => 48,
        'CAA' => 257,
    ];

    /** @var array<int, string> */
    protected array $responseStatuses = [
        0 => 'NOERROR',
        1 => 'FORMERR',
        2 => 'SERVFAIL',
        3 => 'NXDOMAIN',
        4 => 'NOTIMP',
        5 => 'REFUSED',
        6 => 'YXDOMAIN',
        7 => 'YXRRSET',
        8 => 'NXRRSET',
        9 => 'NOTAUTH',
        10 => 'NOTZONE',
    ];

    /** @var array<int, string> */
    protected array $successfulResponseStatuses = ['NOERROR', 'NXDOMAIN'];

    public function __invoke(string $domain, int $flag, string $type): array
    {
        return $this->getRecordsForTypes($domain, [$flag => $type]);
    }

    public function getRecordsForTypes(string $domain, array $types): array
    {
        $lookups = [];

        $preparationError = null;

        // Types after one that cannot be prepared are never queried, as with one lookup per type.
        foreach ($types as $type) {
            try {
                $lookups[] = $this->prepareLookup($domain, $type);
            } catch (Throwable $error) {
                $preparationError = $error;

                break;
            }
        }

        $outcomes = $this->queryConcurrently($lookups);

        $records = [];

        foreach ($lookups as $index => $lookup) {
            $outcome = $outcomes[$index];

            if ($outcome instanceof Throwable) {
                throw CouldNotFetchDns::queryFailed($lookup['description'], $this->failureReason($outcome), $outcome);
            }

            $records = array_merge($records, $this->toRecords($outcome, $lookup['type'], $lookup['description']));
        }

        if ($preparationError !== null) {
            throw $preparationError;
        }

        return $records;
    }

    /**
     * Older react/dns versions have no recursion limit in the parser.
     */
    public function canHandle(): bool
    {
        if (! InstalledVersions::isInstalled('react/dns')) {
            return false;
        }

        return version_compare((string) InstalledVersions::getVersion('react/dns'), '1.14.0', '>=');
    }

    /**
     * A private loop leaves the application's global loop alone. It runs until it is empty,
     * so react/dns can still close the TCP connection of an answer too large for UDP.
     *
     * @param  array<int, array{type: string, query: Query, nameservers: array<int, string>, description: string}>  $lookups
     * @return array<int, Message|Throwable>
     */
    protected function queryConcurrently(array $lookups): array
    {
        $loop = new StreamSelectLoop;

        $outcomes = [];

        foreach ($lookups as $index => $lookup) {
            $settle = function (Message|Throwable $outcome) use (&$outcomes, $index): void {
                $outcomes[$index] = $outcome;
            };

            // dig spends extra tries on the first nameserver and asks the others once.
            $this->queryInTurn($lookup['query'], $lookup['nameservers'], max(1, (int) $this->retries), $loop)
                ->then($settle, $settle);
        }

        $loop->run();

        return $outcomes;
    }

    /**
     * @param  array<int, string>  $nameservers
     * @return PromiseInterface<Message>
     */
    protected function queryInTurn(Query $query, array $nameservers, int $tries, LoopInterface $loop): PromiseInterface
    {
        $nameserver = array_shift($nameservers);

        return $this->sendQuery($query, $nameserver, $tries, $loop)->then(
            null,
            function (Throwable $error) use ($query, $nameservers, $loop): PromiseInterface {
                if ($nameservers === []) {
                    throw $error;
                }

                return $this->queryInTurn($query, $nameservers, 1, $loop);
            },
        );
    }

    /** @return PromiseInterface<Message> */
    protected function sendQuery(Query $query, string $nameserver, int $tries, LoopInterface $loop): PromiseInterface
    {
        $executor = new RetryExecutor(
            new TimeoutExecutor(
                new SelectiveTransportExecutor(
                    new UdpTransportExecutor($nameserver, $loop),
                    new TcpTransportExecutor($nameserver, $loop),
                ),
                max(1, (int) $this->timeout),
                $loop,
            ),
            $tries - 1,
        );

        return $executor->query($query);
    }

    /** @return array{type: string, query: Query, nameservers: array<int, string>, description: string} */
    protected function prepareLookup(string $domain, string $type): array
    {
        $type = mb_strtoupper($type);

        if (! isset($this->typeCodes[$type])) {
            throw UnsupportedRecordType::make($type);
        }

        $nameservers = $this->nameserverAddresses();

        $description = "{$domain} {$type} @".implode(',', $nameservers);

        // react/dns adds the root dot itself, so a name that already ends in one would end twice.
        $domain = $this->toAscii(rtrim($domain, '.'), $description);

        return [
            'type' => $type,
            'query' => new Query($domain, $this->typeCodes[$type], Message::CLASS_IN),
            'nameservers' => $nameservers,
            'description' => $description,
        ];
    }

    /** @return Record[] */
    protected function toRecords(Message $response, string $type, string $description): array
    {
        $this->guardAgainstErrorResponse($response, $description);

        return $this->transform($type, $this->toLines($response, $type));
    }

    protected function toAscii(string $domain, string $description): string
    {
        if (mb_check_encoding($domain, 'ASCII')) {
            return $domain;
        }

        if (! function_exists('idn_to_ascii')) {
            throw CouldNotFetchDns::queryFailed($description, 'a Unicode domain name needs the intl extension');
        }

        $ascii = idn_to_ascii($domain, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

        if ($ascii === false) {
            throw CouldNotFetchDns::queryFailed($description, 'the domain name cannot be converted to punycode');
        }

        return $ascii;
    }

    /**
     * RetryExecutor wraps the last timeout in an exception of its own.
     */
    protected function failureReason(Throwable $error): string
    {
        if ($error->getPrevious() instanceof TimeoutException) {
            return 'no reply from the nameserver';
        }

        return $error->getMessage();
    }

    /** @return array<int, string> */
    protected function nameserverAddresses(): array
    {
        $nameserver = (string) $this->nameserver;

        if ($nameserver === '') {
            return $this->systemNameservers();
        }

        return $this->resolveNameserver($nameserver);
    }

    /** @return array<int, string> */
    protected function systemNameservers(): array
    {
        $nameservers = Config::loadSystemConfigBlocking()->nameservers;

        if ($nameservers !== []) {
            return $nameservers;
        }

        // react/dns finds the Windows nameservers with wmic, which newer Windows versions no
        // longer include. Elsewhere the list is empty when resolv.conf names no nameserver,
        // and dig then sends the query to the local host.
        if (PHP_OS_FAMILY === 'Windows') {
            throw CouldNotFetchDns::noSystemNameserver();
        }

        return ['127.0.0.1'];
    }

    /** @return array<int, string> */
    protected function resolveNameserver(string $nameserver): array
    {
        if (filter_var($nameserver, FILTER_VALIDATE_IP) !== false) {
            return [$nameserver];
        }

        return gethostbynamel($nameserver) ?: throw CouldNotFetchDns::nameserverNotFound($nameserver);
    }

    protected function guardAgainstErrorResponse(Message $response, string $description): void
    {
        if (! $this->throwOnErrorResponse) {
            return;
        }

        $responseStatus = $this->responseStatuses[$response->rcode] ?? "RESERVED{$response->rcode}";

        if (in_array($responseStatus, $this->successfulResponseStatuses, true)) {
            return;
        }

        throw CouldNotFetchDns::nameserverReturnedErrorResponse($responseStatus, $description);
    }

    /** @return array<int, string> */
    protected function toLines(Message $response, string $type): array
    {
        $lines = [];

        foreach ([...$response->answers, ...$response->authority] as $record) {
            if ($record->type !== $this->typeCodes[$type]) {
                continue;
            }

            $data = $this->formatData($record, $type);

            if ($data === null) {
                continue;
            }

            $lines[] = "{$this->formatName($record->name)}\t{$record->ttl}\tIN\t{$type}\t{$data}";
        }

        return $lines;
    }

    protected function formatData(ResourceRecord $record, string $type): ?string
    {
        $data = $record->data;

        return match ($type) {
            'A', 'AAAA' => $data,
            'CNAME', 'NS', 'PTR' => $this->formatName($data),
            'MX' => "{$data['priority']} {$this->formatName($data['target'])}",
            'SRV' => "{$data['priority']} {$data['weight']} {$data['port']} {$this->formatName($data['target'])}",
            'SOA' => implode(' ', [
                $this->formatName($data['mname']),
                $this->formatName($data['rname']),
                $data['serial'],
                $data['refresh'],
                $data['retry'],
                $data['expire'],
                $data['minimum'],
            ]),
            'TXT' => implode(' ', array_map($this->formatCharacterString(...), $data)),
            'CAA' => "{$data['flag']} {$data['tag']} {$this->formatCharacterString($data['value'])}",
            'DS' => $this->formatDs($data),
            'DNSKEY' => $this->formatDnskey($data),
        };
    }

    protected function formatName(string $name): string
    {
        return rtrim($name, '.').'.';
    }

    protected function formatCharacterString(string $value): string
    {
        $escaped = preg_replace_callback(
            '/[^\x20-\x7E]/',
            fn (array $match): string => sprintf('\\%03d', ord($match[0])),
            addcslashes($value, '"\\'),
        );

        return "\"{$escaped}\"";
    }

    /**
     * react/dns returns DS records undecoded: key tag, algorithm, digest type, digest.
     */
    protected function formatDs(string $data): ?string
    {
        if (strlen($data) < 5) {
            return null;
        }

        $fields = unpack('nkeytag/Calgorithm/Cdigesttype', $data);

        $digest = strtoupper(bin2hex(substr($data, 4)));

        return "{$fields['keytag']} {$fields['algorithm']} {$fields['digesttype']} {$digest}";
    }

    /**
     * react/dns returns DNSKEY records undecoded: flags, protocol, algorithm, public key.
     */
    protected function formatDnskey(string $data): ?string
    {
        if (strlen($data) < 5) {
            return null;
        }

        $fields = unpack('nflags/Cprotocol/Calgorithm', $data);

        $publicKey = base64_encode(substr($data, 4));

        return "{$fields['flags']} {$fields['protocol']} {$fields['algorithm']} {$publicKey}";
    }
}
