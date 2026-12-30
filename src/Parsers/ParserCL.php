<?php

declare(strict_types=1);

class ParserCL extends Parser
{
  protected string $timezone = 'America/Santiago';

  protected function getISO8601(string $dateStr): ?string
  {
    $normalized = str_replace([' CLST', ' CLT'], '', $dateStr);

    return parent::getISO8601($normalized);
  }
}
