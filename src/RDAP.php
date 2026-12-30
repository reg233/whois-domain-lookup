<?php

declare(strict_types=1);

require_once __DIR__ . '/utils/tls.php';

class RDAP
{
  /** @var array<string, string> */
  private array $servers;

  private const SERVERS_IANA = __DIR__ . '/data/rdap-servers-iana.json';

  private const SERVERS_EXTRA = __DIR__ . '/data/rdap-servers-extra.json';

  public string $domain;

  public string $extension;

  /**
   * @throws JsonException
   */
  public function __construct(string $domain, string $extension, ?string $extensionTop)
  {
    $this->servers = $this->getServers();
    $this->domain = $domain;
    $this->extension = $extensionTop && empty($this->servers[$extension]) ? $extensionTop : $extension;
  }

  /**
   * @return array<string, string>
   *
   * @throws JsonException
   */
  private function getServers(): array
  {
    $servers = [];

    foreach ($this->loadJson(self::SERVERS_IANA)['services'] ?? [] as [$tlds, $urls]) {
      foreach ($tlds as $tld) {
        $servers[$tld] = $urls[0];
      }
    }

    return array_merge($servers, $this->loadJson(self::SERVERS_EXTRA));
  }

  /**
   * @return array<string, mixed>
   *
   * @throws JsonException
   */
  private function loadJson(string $file): array
  {
    $jsonText = @file_get_contents($file);

    return $jsonText === false ? [] : json_decode($jsonText, true, flags: JSON_THROW_ON_ERROR);
  }

  private function getServer(): string
  {
    if ($this->extension === 'iana') {
      return 'https://rdap.iana.org';
    }

    $server = $this->servers[$this->extension] ?? '';

    if (!$server) {
      throw new NoServerFoundException("No RDAP server found for '$this->domain'.");
    }

    return $server;
  }

  /** @return array{0:int, 1:string} */
  public function getData(): array
  {
    $domain = toAscii($this->domain);

    $customServer = $_GET['rdap-server'] ?? '';
    $customServer = is_string($customServer) ? trim($customServer) : '';

    $server = rtrim($customServer ?: $this->getServer(), '/');

    $ch = curl_init("$server/domain/$domain");

    $defaultOptions = [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_TIMEOUT => 10,
      CURLOPT_HTTPHEADER => ['Accept: application/rdap+json, application/json'],
      CURLOPT_USERAGENT => USER_AGENT,
    ];

    curl_setopt_array($ch, array_replace($defaultOptions, getTlsCurlOptions($server)));

    $response = curl_exec($ch);
    if ($response === false) {
      $error = curl_error($ch);
      throw new RuntimeException("RDAP lookup failed for '$this->domain': $error.");
    }

    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    if (!is_string($contentType) || !preg_match('#^application/(rdap\+)?json#i', $contentType)) {
      $response = '';
    }

    return [$code, $response];
  }
}
