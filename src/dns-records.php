<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/utils/auth.php';
require_once __DIR__ . '/../src/utils/domain.php';

function queryDnsRecords(string $name, string $type, int $code): array
{
  $url = DOH_URL . '?' . http_build_query(['name' => $name, 'type' => $type]);

  $ch = curl_init($url);

  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT => 8,
    CURLOPT_HTTPHEADER => ['Accept: application/dns-json'],
  ]);

  $response = curl_exec($ch);
  if ($response === false) {
    $error = curl_error($ch);
    throw new RuntimeException("DNS records query failed for '$name': $error.");
  }

  $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  if ($status >= 400 && $status < 500 && $status !== 429) {
    return [];
  }
  if ($status < 200 || $status >= 300) {
    throw new RuntimeException("DNS records query failed for '$name': HTTP $status.");
  }

  $json = json_decode($response, true);

  if (($json['Status'] ?? null) !== 0) {
    return [];
  }

  return array_map(
    fn($answer) => parseDnsRecord($type, $answer),
    array_values(array_filter($json['Answer'] ?? [], fn($answer) => ($answer['type'] ?? null) === $code)),
  );
}

function parseDnsRecord(string $type, array $answer): array
{
  $data = $answer['data'] ?? '';
  $ttl = $answer['TTL'] ?? null;

  switch ($type) {
    case 'A':
    case 'AAAA':
      return ['value' => $data, 'ttl' => $ttl];
    case 'MX':
      $parts = explode(' ', $data, 2);

      return [
        'target' => rtrim($parts[1] ?? '', '.'),
        'priority' => (int)($parts[0] ?? '0'),
        'ttl' => $ttl,
      ];
    case 'TXT':
      return ['value' => parseTxt($data), 'ttl' => $ttl];
    default:
      return ['target' => rtrim($data, '.'), 'ttl' => $ttl];
  }
}

function parseTxt(string $data): string
{
  if (!str_starts_with($data, '"')) {
    return $data;
  }

  $text = '';

  preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $data, $matches);
  foreach ($matches[1] as $match) {
    $text .= preg_replace('/\\\\(["\\\\])/', '$1', $match);
  }

  return $text;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  http_response_code(405);
  header('Allow: GET');
  exit;
}

if (!isAuthenticated()) {
  http_response_code(401);
  exit;
}

$domain = cleanDomain($_GET['domain'] ?? '');
if (!$domain) {
  http_response_code(400);
  header('Content-Type: application/json');
  echo json_encode(['error' => "The 'domain' parameter is required.", 'data' => null]);
  exit;
}

$subdomain = trim($_GET['subdomain'] ?? '');
if ($subdomain) {
  $domain = cleanDomain("$subdomain.$domain");
}

$types = [
  'A' => 1,
  'AAAA' => 28,
  'CNAME' => 5,
  'MX' => 15,
  'NS' => 2,
  'TXT' => 16,
];

try {
  $name = toAscii($domain);

  $dnsRecords = [];

  foreach ($types as $type => $code) {
    $result = queryDnsRecords($name, $type, $code);
    if ($result) {
      $dnsRecords[$type] = $result;
    }
  }

  header('Content-Type: application/json');
  echo json_encode([
    'error' => null,
    'domain' => $domain,
    'data' => $dnsRecords ?: new stdClass(),
  ]);
} catch (Throwable $t) {
  http_response_code(400);
  header('Content-Type: application/json');
  echo json_encode(['error' => $t->getMessage(), 'data' => null]);
}
