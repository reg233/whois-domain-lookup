<?php

declare(strict_types=1);

function cleanDomain(string $domain): string
{
  $domain = trim($domain);

  if (!$domain) {
    return '';
  }

  $domain = trim(preg_replace(['/\s+/', '/\.{2,}/'], ['', '.'], $domain), '.');

  $host = parse_url($domain, PHP_URL_HOST);
  if ($host) {
    $domain = $host;
  }

  return $domain;
}

function toAscii(string $domain): string
{
  return $domain ? (idn_to_ascii($domain) ?: $domain) : '';
}

function toUnicode(string $domain): string
{
  return $domain ? (idn_to_utf8($domain) ?: $domain) : '';
}
