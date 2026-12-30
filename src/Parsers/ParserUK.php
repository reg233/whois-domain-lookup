<?php

declare(strict_types=1);

class ParserUK extends Parser
{
  protected function getDomainRegExp(): string
  {
    return '/domain name:(.+?)(?=\n\n)/is';
  }

  protected function getRegistrarRegExp(): string
  {
    return '/registrar:\n(.+) \[/i';
  }

  protected function getRegistrarURLRegExp(): string
  {
    return $this->getBaseRegExp('url');
  }

  protected function getStatusRegExp(): string
  {
    return '/registration status:(.+?)(?=\n\n)/is';
  }

  protected function getStatus(?string $subject = null): array
  {
    return $this->getStatusFromExplode("\n");
  }

  protected function getNameServersRegExp(): string
  {
    return '/name servers:\n {8}(?!no name servers listed\.)(.+?)(?=\n\n)/is';
  }

  protected function getNameServers(?string $subject = null): array
  {
    return $this->getNameServersFromExplode("\n");
  }

  protected function getDNSSECSignedRegExp(): string
  {
    return '/dnssec:\n(.+)/i';
  }
}
