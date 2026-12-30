<?php

declare(strict_types=1);

class ParserJP extends Parser
{
  protected function getReservedRegExp(): string
  {
    // com.jp
    return '/\[Status\] {24}reserved/i';
  }

  protected function getBaseRegExp(string $pattern): string
  {
    return "/\[(?:$pattern)\](.+)/i";
  }

  protected function getStatusRegExp(): string
  {
    // Some SLD statuses use "State".
    return $this->getBaseRegExp('status|lock status|state');
  }

  protected function getStatus(?string $subject = null): array
  {
    // Some SLD statuses include a date suffix in the format "(yyyy-mm-dd)".
    return $this->uniqueStatus(array_map(
      fn($item) => ['text' => trim(explode('(', $item)[0]), 'url' => ''],
      $this->extractAllMatches($this->getStatusRegExp(), $subject),
    ));
  }
}
