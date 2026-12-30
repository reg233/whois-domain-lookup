<?php

declare(strict_types=1);

class ParserAW extends Parser
{
  protected function getUnregisteredRegExp(): string
  {
    return '/is free/i';
  }

  protected function getRegistrarRegExp(): string
  {
    return '/registrar:\n(.+)/i';
  }

  protected function getNameServersRegExp(): string
  {
    return '/nameservers:(.+?)(?=\n\n)/is';
  }

  protected function getNameServers(?string $subject = null): array
  {
    return $this->getNameServersFromExplode("\n");
  }
}
