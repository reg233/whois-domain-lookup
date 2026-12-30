<?php

declare(strict_types=1);

class ParserFactory
{
  /** @var array<string, list<string>> */
  private const EXTENSION_TO_CLASS_SUFFIX = [
    'am' => ['am', 'xn--y9a3aq'],
    'ar' => ['ar'],
    'at' => ['at'],
    'aw' => ['aw', 'nl'],
    'ax' => ['ax'],
    'bb' => ['bb'],
    'bd' => ['bd'],
    'be' => ['be'],
    'bg' => ['bg', 'xn--90ae'],
    'bn' => ['bn'],
    'bo' => ['bo'],
    'br' => ['br'],
    'bt' => ['bt'],
    'cl' => ['cl'],
    'cn' => ['cn', 'xn--fiqs8s', 'xn--fiqz9s'],
    'comhk' => ['hk.com', 'inc.hk', 'ltd.hk', 'hk.org'],
    'cr' => ['cr'],
    'cu' => ['cu'],
    'cz' => ['cz'],
    'ee' => ['ee'],
    'eu' => ['eu', 'xn--e1a4c', 'xn--qxa6a'],
    'fi' => ['fi'],
    'fr' => ['fr', 'gf', 'mq', 'pm', 're', 'tf', 'wf', 'yt'],
    'ga' => ['ga', 'sn'],
    'gg' => ['gg'],
    'gr' => ['gr', 'xn--qxam'],
    'gt' => ['gt'],
    'gw' => ['gw'],
    'hk' => ['hk', 'xn--j6w193g'],
    'hm' => ['hm'],
    'hu' => ['hu'],
    'il' => ['il', 'xn--4dbrk0ce'],
    'im' => ['im'],
    'it' => ['it'],
    'je' => ['je'],
    'jo' => ['jo'],
    'jo1' => ['xn--mgbayh7gpa'],
    'jp' => ['jp'],
    'kg' => ['kg'],
    'kr' => ['kr', 'xn--3e0b707e'],
    'kz' => ['kz', 'xn--80ao21a'],
    'ls' => ['ls'],
    'lt' => ['lt'],
    'lu' => ['lu'],
    'lv' => ['lv'],
    'md' => ['md'],
    'mk' => ['mk', 'xn--d1alf'],
    'mo' => ['mo', 'xn--mix891f'],
    'mw' => ['mw'],
    'mx' => ['mx'],
    'nc' => ['nc'],
    'np' => ['np'],
    'pf' => ['pf'],
    'pl' => ['pl'],
    'plco' => ['co.pl'],
    'pt' => ['pt'],
    'ro' => ['ro'],
    'rs' => ['rs', 'xn--90a3ac'],
    'ru' => ['ru', 'su', 'xn--p1ai', 'net.ru', 'org.ru', 'pp.ru'],
    'si' => ['si'],
    'sk' => ['sk'],
    'sm' => ['sm'],
    'st' => ['st'],
    'sv' => ['sv'],
    'tg' => ['tg'],
    'tm' => ['tm'],
    'tn' => ['tn', 'xn--pgbs0dh'],
    'tr' => ['tr'],
    'tt' => ['tt'],
    'tw' => ['tw', 'xn--kprw13d', 'xn--kpry57d'],
    'tz' => ['tz'],
    'ua' => ['ua'],
    'ua1' => ['xn--j1amh'],
    'uk' => ['uk'],
    'ukac' => ['ac.uk'],
    'uz' => ['uz', 'co.uz', 'com.uz', 'net.uz', 'org.uz'],
    've' => ['ve'],
  ];

  public static function create(string $extension, string $data): Parser
  {
    foreach (self::EXTENSION_TO_CLASS_SUFFIX as $classSuffix => $extensions) {
      if (in_array($extension, $extensions, true)) {
        $class = 'Parser' . strtoupper($classSuffix);

        if (!class_exists($class)) {
          throw new RuntimeException("Parser class $class does not exist.");
        }

        if (!is_subclass_of($class, Parser::class)) {
          throw new RuntimeException("Parser class $class must extend Parser.");
        }

        return new $class($data);
      }
    }

    return new Parser($data);
  }
}
