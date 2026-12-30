<?php

declare(strict_types=1);

use Pdp\CannotProcessHost;
use Pdp\Domain;
use Pdp\Rules;

class Lookup
{
  public string $domain;
  public string $extension;
  private ?string $extensionTop = null;

  public ?string $whoisData = null;
  private ?Parser $whoisParser = null;
  private ?string $whoisNoServer = null;
  private ?string $whoisError = null;

  public ?string $rdapData = null;
  private ?ParserRDAP $rdapParser = null;
  private ?string $rdapNoServer = null;
  private ?string $rdapError = null;

  public Parser $parser;

  public ?string $error = null;

  /**
   * @param list<'whois'|'rdap'> $dataSource
   *
   * @throws CannotProcessHost
   * @throws Throwable
   */
  public function __construct(string $domain, array $dataSource)
  {
    $this->parseDomain($domain);

    $onlyWHOIS = $dataSource === ['whois'];
    $onlyRDAP = $dataSource === ['rdap'];

    if (in_array('whois', $dataSource, true)) {
      $this->getWHOIS();
    }
    if (in_array('rdap', $dataSource, true)) {
      $this->getRDAP();
    }

    $mergeError = null;

    if ($onlyWHOIS) {
      $this->parser = $this->whoisParser ?? $this->createFallbackParser();
      if ($this->parser->domain) {
        $this->domain = $this->parser->domain;
      }
    } elseif ($onlyRDAP) {
      $this->parser = $this->rdapParser ?? $this->createFallbackParser();
      if ($this->parser->domain) {
        $this->domain = $this->parser->domain;
      }
    } else {
      if ($this->whoisParser && $this->rdapParser) {
        $this->mergeParser($this->whoisParser, $this->rdapParser);
      } elseif ($this->whoisParser) {
        $this->parser = $this->whoisParser;
        $this->parser->rdapData = $this->rdapData ?? '';
      } elseif ($this->rdapParser) {
        $this->parser = $this->rdapParser;
      } else {
        $this->parser = $this->createFallbackParser();

        if ($this->whoisNoServer && $this->rdapNoServer) {
          $mergeError = "No WHOIS or RDAP server found for '$this->domain'.";
        } elseif ($this->whoisError && $this->rdapError) {
          $mergeError = "WHOIS and RDAP lookups failed for '$this->domain'.";
        } else {
          $mergeError = $this->whoisError ?: $this->rdapError;
        }
      }
    }

    if ($this->parser->registrarIANAId || $this->parser->registrar) {
      $this->setRegistrarInfoFromICANN();
    }

    if ($this->parser->rateLimited) {
      $prefix = match (true) {
        $onlyWHOIS => 'WHOIS lookup',
        $onlyRDAP => 'RDAP lookup',
        default => 'WHOIS and RDAP lookups',
      };
      $this->error = "$prefix failed for '$this->domain': temporarily unavailable due to rate limiting.";
    } else {
      $rawError = match (true) {
        $onlyWHOIS => $this->whoisError ?: $this->whoisNoServer,
        $onlyRDAP => $this->rdapError ?: $this->rdapNoServer,
        default => $mergeError,
      };
      $this->error = $rawError ? rtrim($rawError, '.') . '.' : null;
    }
  }

  /**
   * @throws CannotProcessHost
   * @throws Throwable
   */
  private function parseDomain(string $domain): void
  {
    $publicSuffixList = Rules::fromPath(__DIR__ . '/data/public-suffix-list.dat');
    $domain = Domain::fromIDNA2008($domain)->toUnicode();

    try {
      $domainName = $publicSuffixList->getPrivateDomain($domain);
      $this->domain = $domainName->registrableDomain()->toString();
      $this->extension = $domainName->suffix()->toAscii()->toString();
    } catch (Throwable) {
      try {
        $domainName = $publicSuffixList->getICANNDomain($domain);
        $this->domain = $domainName->registrableDomain()->toString();
        $this->extension = $domainName->suffix()->toAscii()->toString();
        $this->extensionTop = $domainName->suffix()->toAscii()->domain()->label(0);
      } catch (Throwable $t) {
        if ($t->getMessage() === "The domain \"{$domain->toString()}\" can not contain a public suffix.") {
          $this->domain = $domain->toString();
          $this->extension = 'iana';
        } elseif ($t->getMessage() === "The public suffix and the domain name are identical `{$domain->toString()}`.") {
          $this->domain = $domain->toString();
          $this->extension = $domain->toAscii()->label(0) ?? '';
        } else {
          throw $t;
        }
      }
    }
  }

  private function getWHOIS(): void
  {
    try {
      $whois = new WHOIS($this->domain, $this->extension, $this->extensionTop);
      $data = $whois->getData();

      $this->whoisData = $data;
      $this->whoisParser = ParserFactory::create($whois->extension, $data)->parse();
    } catch (NoServerFoundException $t) {
      $this->whoisNoServer = $t->getMessage();
    } catch (Throwable $t) {
      $this->whoisError = $t->getMessage();
    }
  }

  private function getRDAP(): void
  {
    try {
      $rdap = new RDAP($this->domain, $this->extension, $this->extensionTop);
      [$code, $data] = $rdap->getData();

      $this->rdapData = $data;

      if ($code >= 400 && $code !== 404 && $code !== 429) {
        throw new RuntimeException("RDAP lookup failed for '$this->domain': HTTP $code.");
      }

      $this->rdapParser = (new ParserRDAP($data, $code, $rdap->extension))->parse();
    } catch (NoServerFoundException $t) {
      $this->rdapNoServer = $t->getMessage();
    } catch (Throwable $t) {
      $this->rdapError = $t->getMessage();
    }
  }

  private function createFallbackParser(): Parser
  {
    $parser = (new Parser(''))->parse();
    $parser->whoisData = $this->whoisData ?? '';
    $parser->rdapData = $this->rdapData ?? '';

    return $parser;
  }

  private function mergeParser(Parser $whoisParser, ParserRDAP $rdapParser): void
  {
    $this->parser = $whoisParser;
    $this->parser->rdapData = $rdapParser->rdapData;
    $this->parser->rateLimited = $whoisParser->rateLimited && $rdapParser->rateLimited;

    if ($rdapParser->rateLimited) {
      return;
    }

    if ($rdapParser->reserved) {
      $this->parser->unknown = false;
      $this->parser->reserved = true;
      $this->parser->registered = false;
      return;
    }

    if (!$rdapParser->registered || $rdapParser->unknown) {
      return;
    }

    $this->parser->reserved = false;
    $this->parser->registered = true;

    $stringProperties = [
      'domain',
      'registryWebsite',
      'registryWHOISServer',
      'registryRDAPServer',
      'registrar',
      'registrarURL',
      'registrarIANAId',
      'registrarRDAPServer',
    ];

    foreach ($stringProperties as $property) {
      if ($rdapParser->$property !== '') {
        $this->parser->$property = $rdapParser->$property;
      }
    }

    $dateGroups = [
      ['creationDate', 'creationDateISO8601', 'createdAgo', 'createdAgoSeconds'],
      ['expirationDate', 'expirationDateISO8601', 'expiresIn', 'expiresInSeconds'],
      ['updatedDate', 'updatedDateISO8601', 'updatedAgo', 'updatedAgoSeconds'],
      ['availableDate', 'availableDateISO8601', 'availableIn', 'availableInSeconds'],
    ];

    foreach ($dateGroups as $dateGroup) {
      [$date, $dateISO8601] = $dateGroup;

      if (
        $rdapParser->$date === '' ||
        ($rdapParser->$dateISO8601 === null && $this->parser->$date !== '')
      ) {
        continue;
      }

      foreach ($dateGroup as $property) {
        $this->parser->$property = $rdapParser->$property;
      }
    }

    if ($rdapParser->status) {
      $this->parser->status = $rdapParser->status;
      $this->parser->gracePeriod = $rdapParser->gracePeriod;
      $this->parser->redemptionPeriod = $rdapParser->redemptionPeriod;
      $this->parser->pendingDelete = $rdapParser->pendingDelete;
      $this->parser->hold = $rdapParser->hold;
      $this->parser->inactive = $rdapParser->inactive;
    }

    if ($rdapParser->nameServers) {
      $this->parser->nameServers = $rdapParser->nameServers;
    }

    if ($rdapParser->dnssecSigned !== null) {
      $this->parser->dnssecSigned = $rdapParser->dnssecSigned;
    }

    $this->parser->unknown = $this->parser->getUnknown();
    if ($this->parser->unknown) {
      $this->parser->registered = false;
    }
  }

  private function setRegistrarInfoFromICANN(): void
  {
    $filename = __DIR__ . '/data/icann-accredited-registrars.csv';

    if (($stream = @fopen($filename, 'r')) === false) {
      return;
    }

    try {
      if (fgetcsv($stream, escape: '') === false) {
        return;
      }

      $rawId = $this->parser->registrarIANAId;
      $rawName = strtolower($this->parser->registrar);

      while (($row = fgetcsv($stream, escape: '')) !== false) {
        $id = trim($row[0] ?? '');
        $name = trim($row[1] ?? '');

        if ((!$rawId || $id !== $rawId) && (!$rawName || strtolower($name) !== $rawName)) {
          continue;
        }

        if (!$this->parser->registrar) {
          $this->parser->registrar = $name;
        }

        $this->parser->registrarIANAId = $id;

        if (!$this->parser->registrarURL) {
          $this->parser->registrarURL = trim($row[2] ?? '');
        }

        if (!$this->parser->registrarRDAPServer) {
          $this->parser->registrarRDAPServer = trim($row[3] ?? '');
        }

        return;
      }

      if ($this->parser->registrarIANAId) {
        $this->parser->registrarIANAId = '';
      }
    } finally {
      fclose($stream);
    }
  }
}
