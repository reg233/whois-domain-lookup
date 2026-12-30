<?php

declare(strict_types=1);

class ParserTN extends Parser
{
  protected function getNameServersRegExp(): string
  {
    return $this->getBaseRegExp('name');
  }

  protected function getNameServers(?string $subject = null): array
  {
    // Due to the redundancy of the name, it needs to be extracted from the specified string.
    if (preg_match('/dns servers(.+?)(?=\n\n)/is', $this->whoisData, $matches)) {
      return parent::getNameServers($matches[1]);
    }

    return [];
  }
}
