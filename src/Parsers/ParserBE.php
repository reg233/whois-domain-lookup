<?php

declare(strict_types=1);

class ParserBE extends Parser
{
  protected function getRegistrarRegExp(): string
  {
    return $this->getBaseRegExp('registrar:\n\tname');
  }

  protected function getRegistrarURLRegExp(): string
  {
    return $this->getBaseRegExp('website');
  }

  protected function getStatusRegExp(): string
  {
    return '/Flags:(.+?)(?=\n\n)/s';
  }

  protected function getStatus(?string $subject = null): array
  {
    return $this->getStatusFromExplode("\n");
  }

  protected function getNameServersRegExp(): string
  {
    return '/nameservers:(.*?)(?=\n\n)/is';
  }

  protected function getNameServers(?string $subject = null): array
  {
    return $this->getNameServersFromExplode("\n");
  }

  protected function getDNSSECSignedExtraRegExp(): string
  {
    return '/keys:\n(.+)/i';
  }
}
