<?php

declare(strict_types=1);

class ParserRDAP extends Parser
{
  private int $code;
  private string $extension;

  /** @var array<string, mixed> */
  private array $rdap = [];

  public function __construct(string $data, int $code, string $extension)
  {
    parent::__construct('');
    $this->rdapData = $data;
    $this->code = $code;
    $this->extension = $extension;
  }

  public function parse(): static
  {
    $this->rateLimited = $this->code === 429;
    if ($this->rateLimited) {
      return $this;
    }

    $rdap = json_decode($this->rdapData, true);
    $this->rdap = is_array($rdap) ? $rdap : [];

    $this->reserved = $this->getReserved();
    if ($this->reserved) {
      return $this;
    }

    $this->registered = $this->code !== 404;
    if (!$this->registered) {
      return $this;
    }

    if (!$this->rdapData) {
      $this->unknown = true;
      return $this;
    }

    $this->domain = $this->getDomain();

    $this->setLinks();

    $this->registryWHOISServer = $this->getRegistryWHOISServer();

    $this->setRegistrarInfo();

    $this->setDates();

    $this->status = $this->getStatus();

    $this->nameServers = $this->getNameServers();
    $this->dnssecSigned = $this->getDNSSECSigned();

    $this->formatStatus();
    $this->gracePeriod = $this->hasStatus('gracePeriod');
    $this->redemptionPeriod = $this->hasStatus('redemptionPeriod');
    $this->pendingDelete = $this->hasStatus('pendingDelete');
    $this->hold = $this->hasStatus('hold');
    $this->inactive = $this->hasStatus('inactive');

    $this->unknown = $this->getUnknown();
    if ($this->unknown) {
      $this->registered = false;
    }

    return $this;
  }

  private const RESERVED_PATTERNS = [
    // domain.bh, xxx.dm, in.in, www.iq, kw.kw, ky.ky, xxx.my, com.no, co.pw
    'is not available',
    // ca.ca, xxx.sg
    'has usage restrictions',
    // xn--3e0b707e.xn--3e0b707e
    'name is restricted',
  ];

  protected function getReserved(): bool
  {
    // aa.af, xxx.as, bw.bw, email.cm, cv.cv, fuck.cx, 233.ec, xxx.gn, gy.gy, fuck.hn, fuck.ht
    // fuck.ki, ac.kn, 233.ly, mg.mg, xxx.mr, xxx.ms, fuck.nf, 233.ng, xxx.rw, fuck.sb, a.so, ss.ss
    // fuck.tl, a.vi
    foreach ($this->rdap['variants'] ?? [] as $variant) {
      if (in_array('RESTRICTED_REGISTRATION', $variant['relations'] ?? [], true)) {
        return true;
      }
    }

    // The description of sr extension is a string
    if (is_array($this->rdap['description'] ?? null)) {
      foreach ($this->rdap['description'] as $desc) {
        if (preg_match('/' . implode('|', self::RESERVED_PATTERNS) . '/i', $desc)) {
          return true;
        }
      }
    }

    // iana.ye
    if (($this->rdap['error'] ?? null) === 'Domain name is reserved or restricted') {
      return true;
    }

    return false;
  }

  protected function getDomain(): string
  {
    // The ldhName of et extension ends with a dot
    return toUnicode(rtrim($this->rdap['ldhName'] ?? '', '.'));
  }

  private function setLinks(): void
  {
    foreach ($this->rdap['links'] ?? [] as $link) {
      $href = $link['href'] ?? '';
      $rel = $link['rel'] ?? '';
      $title = $link['title'] ?? '';

      if (!$href || !$rel) {
        continue;
      }

      if ($this->extension === 'iana') {
        if ($rel === 'related' && $title === 'Registration URL') {
          $this->registryWebsite = $href;
        } elseif ($rel === 'alternate' && $title === 'RDAP Server') {
          $this->registryRDAPServer = $href;
        }
      } elseif ($rel === 'related') {
        $this->registrarRDAPServer = explode('/domain/', $href)[0];
      }
    }
  }

  protected function getRegistryWHOISServer(): string
  {
    return $this->rdap['port43'] ?? '';
  }

  private const REGISTRAR_LINK_TITLES = [
    "Registrar's Website",
    // za
    'Registrar URL',
  ];

  private function setRegistrarInfo(): void
  {
    $entity = null;

    foreach ($this->rdap['entities'] ?? [] as $item) {
      if (in_array('registrar', $item['roles'] ?? [], true)) {
        $entity = $item;
        break;
      }
    }

    if (!$entity) {
      return;
    }

    if (!empty($entity['vcardArray'][1])) {
      foreach ($entity['vcardArray'][1] as $vcard) {
        switch ($vcard[0]) {
          case 'fn':
          case 'org':
            if (!$this->registrar) {
              $this->registrar = $vcard[3];
            }
            break;
          case 'url':
            $this->registrarURL = $this->formatUrl($vcard[3]);
            break;
        }
      }
    } elseif (!empty($entity['entities'])) {
      // as, bw, kn, mg, ml, pg, sd, td, zm
      $abuseEntity = null;

      foreach ($entity['entities'] as $subEntity) {
        if (in_array('abuse', $subEntity['roles'] ?? [], true)) {
          $abuseEntity = $subEntity;
          break;
        }
      }

      foreach ($abuseEntity['vcardArray'][1] ?? [] as $vcard) {
        if ($vcard[0] === 'fn') {
          $this->registrar = $vcard[3];
          break;
        }
      }
    } elseif (!empty($entity['jscontact_card'])) {
      // kr
      $this->registrar = $entity['jscontact_card']['name']['full'] ?? '';
      $this->registrarURL = $this->formatUrl($entity['jscontact_card']['links']['url']['uri'] ?? '');
    } elseif (!empty($entity['handle'])) {
      // ar, cr, cz, tz, ve, ws
      // The type of the handle field for xn--fz7h.ws is int
      $this->registrar = (string)$entity['handle'];
    }

    foreach ($entity['publicIds'] ?? [] as $publicId) {
      if (($publicId['type'] ?? null) === 'IANA Registrar ID') {
        // The type of the identifier field for xn--fz7h.ws is int
        $this->registrarIANAId = (string)($publicId['identifier'] ?? '');
        break;
      }
    }

    // The registrar of the ws extension has the same value as the registrarIANAId
    if ($this->registrar && $this->registrar === $this->registrarIANAId) {
      $this->registrar = '';
    }

    if (!$this->registrarURL) {
      $link = null;

      foreach ($entity['links'] ?? [] as $item) {
        if (in_array($item['title'] ?? null, self::REGISTRAR_LINK_TITLES, true)) {
          $link = $item;
          break;
        }
      }

      if (!empty($link['href'])) {
        $this->registrarURL = $this->formatUrl($link['href']);
      } elseif (!empty($entity['url'])) {
        // ch, li
        $this->registrarURL = $this->formatUrl($entity['url']);
      }
    }
  }

  private function formatUrl(string $url): string
  {
    return $url ? (preg_match('#^https?://#i', $url) ? $url : "http://$url") : '';
  }

  private function setDates(): void
  {
    $now = gmdate('Y-m-d\TH:i:s\Z');

    foreach ($this->rdap['events'] ?? [] as $event) {
      if (empty($event['eventAction']) || empty($event['eventDate'])) {
        continue;
      }

      switch ($event['eventAction']) {
        case 'registration':
          $this->creationDate = $event['eventDate'];
          $this->creationDateISO8601 = $this->getCreationDateISO8601();
          $this->createdAgo = $this->getDateDiffText($this->creationDateISO8601, $now);
          $this->createdAgoSeconds = $this->getDateDiffSeconds($this->creationDateISO8601, $now);
          break;
        case 'expiration':
        case 'registrar expiration':
        case 'soft expiration': // is
          $this->expirationDate = $event['eventDate'];
          $this->expirationDateISO8601 = $this->getExpirationDateISO8601();
          $this->expiresIn = $this->getDateDiffText($now, $this->expirationDateISO8601);
          $this->expiresInSeconds = $this->getDateDiffSeconds($now, $this->expirationDateISO8601);
          break;
        case 'last changed':
          $this->updatedDate = $event['eventDate'];
          $this->updatedDateISO8601 = $this->getUpdatedDateISO8601();
          $this->updatedAgo = $this->getDateDiffText($this->updatedDateISO8601, $now);
          $this->updatedAgoSeconds = $this->getDateDiffSeconds($this->updatedDateISO8601, $now);
          break;
        case 'ripn_free_date': // ru
          $this->availableDate = $event['eventDate'];
          $this->availableDateISO8601 = $this->getAvailableDateISO8601();
          $this->availableIn = $this->getDateDiffText($now, $this->availableDateISO8601);
          $this->availableInSeconds = $this->getDateDiffSeconds($now, $this->availableDateISO8601);
          break;
      }
    }
  }

  protected function getStatus(?string $subject = null): array
  {
    // ripn_state => ru
    $status = $this->rdap['status'] ?? $this->rdap['ripn_state'] ?? [];

    return array_map(fn($text) => ['text' => $text, 'url' => ''], array_values(array_unique($status)));
  }

  protected function getNameServers(?string $subject = null): array
  {
    // nameServers => ws
    $nameServers = $this->rdap['nameservers'] ?? $this->rdap['nameServers'] ?? [];

    return $this->uniqueList(array_map(
      fn($ns) => toUnicode(rtrim(explode(' ', $ns['ldhName'] ?? '')[0], '.')),
      $nameServers,
    ));
  }

  protected function getDNSSECSigned(?string $subject = null): ?bool
  {
    return $this->rdap['secureDNS']['delegationSigned'] ?? null;
  }
}
