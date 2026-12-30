<?php

declare(strict_types=1);

class WHOIS
{
  /** @var array<string, string|array{host:string, query:string}> */
  private array $servers;

  private const SERVERS_IANA = __DIR__ . '/data/whois-servers-iana.json';

  private const SERVERS_EXTRA = __DIR__ . '/data/whois-servers-extra.json';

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
   * @return array<string, string|array{host:string, query:string}>
   *
   * @throws JsonException
   */
  private function getServers(): array
  {
    return array_merge($this->loadJson(self::SERVERS_IANA), $this->loadJson(self::SERVERS_EXTRA));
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

  /** @return string|array{host:string, query:string} */
  private function getServer(): string|array
  {
    if ($this->extension === 'iana') {
      return 'whois.iana.org';
    }

    $server = $this->servers[$this->extension] ?? '';

    if (!$server) {
      throw new NoServerFoundException("No WHOIS server found for '$this->domain'.");
    }

    return $server;
  }

  public function getData(): string
  {
    $domain = toAscii($this->domain);

    $customServer = $_GET['whois-server'] ?? '';
    $customServer = is_string($customServer) ? trim($customServer) : '';

    if (!$customServer && WHOISWeb::isSupported($this->extension)) {
      $data = (new WHOISWeb($this->domain, $this->extension))->getData();

      return preg_replace('/\r+\n?/', "\n", $data);
    }

    $server = $customServer ?: $this->getServer();

    if (is_array($server)) {
      $host = $server['host'];
      $query = sprintf($server['query'], $domain);
    } else {
      $host = $server;
      $query = "$domain\r\n";
    }

    $socket = @stream_socket_client("tcp://$host:43", $errno, $errstr, 10);
    if ($socket === false) {
      throw new RuntimeException("WHOIS lookup failed for '$this->domain': $errstr.");
    }

    stream_set_timeout($socket, 10);

    if (fwrite($socket, $query) === false) {
      fclose($socket);
      throw new RuntimeException("WHOIS lookup failed for '$this->domain': failed to send request.");
    }

    $response = stream_get_contents($socket);
    if ($response === false) {
      fclose($socket);
      throw new RuntimeException("WHOIS lookup failed for '$this->domain': failed to read response.");
    }

    $metaData = stream_get_meta_data($socket);
    if ($metaData['timed_out']) {
      fclose($socket);
      throw new RuntimeException("WHOIS lookup failed for '$this->domain': timed out.");
    }

    fclose($socket);

    if (!mb_check_encoding($response, 'UTF-8')) {
      $encoding = mb_detect_encoding($response, ['ISO-8859-1'], true);
      if ($encoding) {
        $convertedResponse = mb_convert_encoding($response, 'UTF-8', $encoding);
        if ($convertedResponse !== false) {
          $response = $convertedResponse;
        }
      }
    }

    return preg_replace('/\r+\n?/', "\n", $response);
  }
}
