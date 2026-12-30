<?php

declare(strict_types=1);

const ALLOWED_QUERY_KEYS = ['domain', 'whois', 'rdap', 'whois-server', 'rdap-server'];

/**
 * @return non-empty-list<'whois'|'rdap'>
 */
function getDataSources(): array
{
  $useWhois = ($_GET['whois'] ?? null) === '1';
  $useRdap = ($_GET['rdap'] ?? null) === '1';

  if (!$useWhois && !$useRdap) {
    return ['whois', 'rdap'];
  }

  $dataSources = [];

  if ($useWhois) {
    $dataSources[] = 'whois';
  }
  if ($useRdap) {
    $dataSources[] = 'rdap';
  }

  return $dataSources;
}

/**
 * @param string[] $allowedQueryKeys
 *
 * @return array{canonicalHref: string, manifestHref: string, origin: string, query: string}
 */
function parseRequestUrl(array $allowedQueryKeys = ALLOWED_QUERY_KEYS): array
{
  $origin = getOrigin();
  $pathname = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

  $filteredParams = [];
  foreach ($allowedQueryKeys as $key) {
    $value = $_GET[$key] ?? null;
    if (is_string($value) && $value !== '') {
      $filteredParams[$key] = $value;
    }
  }

  $query = http_build_query($filteredParams);

  return [
    'canonicalHref' => $origin . $pathname . ($query === '' ? '' : "?$query"),
    'manifestHref' => $query === '' ? '/manifest' : "/manifest?$query",
    'origin' => $origin,
    'query' => $query,
  ];
}

function getOrigin(): string
{
  $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';

  return getProtocol() . $host;
}

function getProtocol(): string
{
  $isHttps = ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ||
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

  return $isHttps ? 'https://' : 'http://';
}

function generateServerHref(string $dataSource, string $server): string
{
  $query = parseRequestUrl()['query'];

  parse_str($query, $params);
  $params[$dataSource] = '1';
  $params["$dataSource-server"] = $server;

  return '/?' . http_build_query($params);
}
