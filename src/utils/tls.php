<?php

declare(strict_types=1);

const TLS_CERTIFICATE_HOSTS = [
  'GeoTrustG5TLSRSA4096SHA3842022CA1.pem' => ['rdap.ricta.org.rw'],
  'gsrsaovsslca2018.pem' => ['rdap.ethiotelecom.et', 'rdap.registry.om'],
  'rdap.nic.cr.pem' => ['rdap.nic.cr'],
  'SectigoPublicServerAuthenticationCAOVR36.pem' => ['apiecommercenic.uni.edu.ni'],
  'ye1.pem' => ['api.nic.dz'],
];

/**
 * @return array<int, mixed>
 */
function getTlsCurlOptions(string $url): array
{
  $host = strtolower((string)parse_url($url, PHP_URL_HOST));

  $options = [];

  foreach (TLS_CERTIFICATE_HOSTS as $cert => $hosts) {
    if (in_array($host, $hosts, true)) {
      $filename = __DIR__ . "/../data/certs/$cert";

      if (is_file($filename) && is_readable($filename)) {
        $options[CURLOPT_CAINFO] = $filename;
      }

      break;
    }
  }

  // rdap.nic.cr uses a self-signed certificate with no host name.
  if ($host === 'rdap.nic.cr') {
    $options[CURLOPT_SSL_VERIFYHOST] = 0;
  }

  return $options;
}
