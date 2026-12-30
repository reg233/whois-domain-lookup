<?php

declare(strict_types=1);

class ParserKZ extends Parser
{
  protected function getStatusRegExp(): string
  {
    return '/domain status\.+:(.+?)(?=\n\S)/is';
  }

  protected function getStatus(?string $subject = null): array
  {
    return $this->getStatusFromExplode('.', ' ');
  }

  protected function getISO8601(string $dateStr): ?string
  {
    $normalized = preg_replace_callback(
      '/ \(GMT([+-])(\d{1,2}):(\d{2})\)/',
      fn($m) => sprintf('%s%02d:%s', $m[1], $m[2], $m[3]),
      $dateStr,
    );

    return parent::getISO8601($normalized);
  }
}
