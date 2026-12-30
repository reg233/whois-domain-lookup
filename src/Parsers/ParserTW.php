<?php

declare(strict_types=1);

class ParserTW extends Parser
{
  protected function getReservedRegExp(): string
  {
    // tw.tw
    // xxx.tw
    return '/網域名稱不合規定|reserved name/i';
  }

  protected function getDomainRegExp(): string
  {
    return $this->getBaseRegExp('domain name|註冊原型域名');
  }

  protected function getCreationDateRegExp(): string
  {
    return '/record created on (.+)/i';
  }

  protected function getExpirationDateRegExp(): string
  {
    return '/record expires on (.+)/i';
  }

  protected function getStatus(?string $subject = null): array
  {
    return $this->getStatusFromExplode(',');
  }

  protected function getNameServersRegExp(): string
  {
    return '/domain servers in listed order:(.+?)(?=\n\n)/is';
  }

  protected function getNameServers(?string $subject = null): array
  {
    return $this->getNameServersFromExplode("\n");
  }

  protected function getISO8601(string $dateStr): ?string
  {
    $normalized = preg_replace_callback(
      '/ \(UTC([+-])(\d{1,2})\)/',
      fn($m) => sprintf('%s%02d', $m[1], $m[2]),
      $dateStr,
    );

    return parent::getISO8601($normalized);
  }
}
