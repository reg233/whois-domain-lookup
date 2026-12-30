<?php

declare(strict_types=1);

class Parser
{
  protected ?string $dateFormat = null;
  protected string $timezone = 'UTC';
  public string $whoisData = '';
  public string $rdapData = '';

  public bool $unknown = false;
  public bool $rateLimited = false;
  public bool $reserved = false;
  public bool $registered = false;

  public string $domain = '';

  public string $registryWebsite = '';
  public string $registryWHOISServer = '';
  public string $registryRDAPServer = '';

  public string $registrar = '';
  public string $registrarURL = '';
  public string $registrarIANAId = '';
  public string $registrarWHOISServer = '';
  public string $registrarRDAPServer = '';

  public string $creationDate = '';
  public ?string $creationDateISO8601 = null;
  public string $createdAgo = '';
  public ?int $createdAgoSeconds = null;

  public string $expirationDate = '';
  public ?string $expirationDateISO8601 = null;
  public string $expiresIn = '';
  public ?int $expiresInSeconds = null;

  public string $updatedDate = '';
  public ?string $updatedDateISO8601 = null;
  public string $updatedAgo = '';
  public ?int $updatedAgoSeconds = null;

  public string $availableDate = '';
  public ?string $availableDateISO8601 = null;
  public string $availableIn = '';
  public ?int $availableInSeconds = null;

  /** @var list<array{text:string, url:string}> */
  public array $status = [];
  public bool $gracePeriod = false;
  public bool $redemptionPeriod = false;
  public bool $pendingDelete = false;
  public bool $hold = false;
  public bool $inactive = false;

  /** @var list<string> */
  public array $nameServers = [];
  public ?bool $dnssecSigned = null;

  public function __construct(string $data)
  {
    $this->whoisData = $data;
  }

  public function parse(): static
  {
    if (!$this->whoisData) {
      $this->unknown = true;
      return $this;
    }

    $this->rateLimited = $this->getRateLimited();
    if ($this->rateLimited) {
      return $this;
    }

    $this->reserved = $this->getReserved();
    if ($this->reserved) {
      return $this;
    }

    $this->registered = !$this->getUnregistered();
    if (!$this->registered) {
      return $this;
    }

    $this->domain = $this->getDomain();

    $this->registryWebsite = $this->getRegistryWebsite();
    $this->registryWHOISServer = $this->getRegistryWHOISServer();

    $this->registrar = $this->getRegistrar();
    $this->registrarURL = $this->getRegistrarURL();
    $this->registrarIANAId = $this->getRegistrarIANAId();
    $this->registrarWHOISServer = $this->getRegistrarWHOISServer();

    $this->creationDate = $this->getCreationDate();
    $this->expirationDate = $this->getExpirationDate();
    $this->updatedDate = $this->getUpdatedDate();
    $this->availableDate = $this->getAvailableDate();

    $this->status = $this->getStatus();
    $this->nameServers = $this->getNameServers();
    $this->dnssecSigned = $this->getDNSSECSigned();

    $this->sanitizeFields();

    // Check if the registrar contains a URL
    if ($this->registrar && !$this->registrarURL) {
      if (preg_match('#(.+)\((\s*https?://.+)\)#i', $this->registrar, $matches)) {
        $this->registrar = trim($matches[1]);
        $this->registrarURL = trim($matches[2]);
      }
    }

    $now = gmdate('Y-m-d\TH:i:s\Z');

    $this->creationDateISO8601 = $this->getCreationDateISO8601();
    $this->createdAgo = $this->getDateDiffText($this->creationDateISO8601, $now);
    $this->createdAgoSeconds = $this->getDateDiffSeconds($this->creationDateISO8601, $now);

    $this->expirationDateISO8601 = $this->getExpirationDateISO8601();
    $this->expiresIn = $this->getDateDiffText($now, $this->expirationDateISO8601);
    $this->expiresInSeconds = $this->getDateDiffSeconds($now, $this->expirationDateISO8601);

    $this->updatedDateISO8601 = $this->getUpdatedDateISO8601();
    $this->updatedAgo = $this->getDateDiffText($this->updatedDateISO8601, $now);
    $this->updatedAgoSeconds = $this->getDateDiffSeconds($this->updatedDateISO8601, $now);

    $this->availableDateISO8601 = $this->getAvailableDateISO8601();
    $this->availableIn = $this->getDateDiffText($now, $this->availableDateISO8601);
    $this->availableInSeconds = $this->getDateDiffSeconds($now, $this->availableDateISO8601);

    $this->formatStatus();
    $this->gracePeriod = $this->hasStatus('gracePeriod');
    $this->redemptionPeriod = $this->hasStatus('redemptionPeriod');
    $this->pendingDelete = $this->hasStatus('pendingDelete');
    $this->hold = $this->hasStatus('hold');
    $this->inactive = $this->hasStatus('inactive');

    $this->unknown = $this->getUnknown();
    if ($this->unknown) {
      $this->registered = false;
    }

    return $this;
  }

  private const RATE_LIMITED_PATTERNS = [
    // ad, aw, bg, cz, de, nl, pl
    'limit exceeded',
    // ae
    'exceeded the query limit',
    // at, bf, bi, bj, cd, gh, sl
    'quota exceeded',
    // bh, dm, in, iq, kw, ky, my, pw, to
    'has been rate limited',
    // cn
    'queried interval is too short',
    // dk, hr, md, th
    'too many requests',
    // gr
    'limit has been exceeded',
    // ie
    'reached your minute limit',
    // jp
    'incoming of a large amount of\nrequests',
    // kz
    'reach a limit of requests',
    // lu
    'rate reached',
    // mm
    'rate is now high',
    // tv, us, vu
    'queries exceeded',
    // ws
    'exceeded the maximum',
  ];

  protected function getRateLimitedRegExp(): string
  {
    return '/' . implode('|', self::RATE_LIMITED_PATTERNS) . '/i';
  }

  protected function getRateLimited(): bool
  {
    return preg_match($this->getRateLimitedRegExp(), $this->whoisData) === 1;
  }

  private const RESERVED_PATTERNS = [
    // 233.ac, au.au, xxx.bm, domain.bz, gm.gm, fuck.io, name.mn, data.mu, xxx.sh
    'reserved by the registry',
    // xxx.ae
    'has been reserved',
    // aa.af, xxx.as, bf.bf, fuck.bj, bw.bw, email.cm, cv.cv, fuck.cx, do.do, 233.ec, xxx.gn, gy.gy
    // fuck.hn, fuck.ht, 233.ke, fuck.ki, ac.kn, 233.ly, a.ma, mg.mg, xxx.mr, xxx.ms, fuck.nf
    // 233.ng, pe.pe, xxx.rw, fuck.sb, a.sl, a.so, ss.ss, xxx.tc, fuck.tl, a.vi
    'prohibited string',
    // gov.bd
    'reserved word',
    // a.be
    'status:\tnot allowed',
    // com.bg
    'status: forbidden',
    // domain.bh, xxx.dm, in.in, www.iq, xxx.ir, kw.kw, ky.ky, xxx.my, co.pw, xxx.uz
    'is not available',
    // a.bi
    'on a restricted list',
    // bo.bo
    'illegal characters',
    // fuck.by
    'object is blocked',
    // ca.ca, ie.ie, com.nz, xxx.sg, sx.sx
    'has usage restrictions',
    // cn.cn, iana.su
    'can not be registered',
    // ue.eu
    'status: not available',
    // hk.hk
    'not available for registration',
    // www.idf.il
    'domain name is not allowed',
    // kr.kr, lk.lk
    'name is restricted',
    // id.lv
    'status: unavailable',
    // google.mc, rs.rs, ac.ug
    'domain is reserved',
    // com.mm
    'is a reserved name',
    // c.om, qa.qa, ac.tv, xxx.vu
    'reserved domain name',
    // pk.pk, uk.uk, vn.vn
    'cannot be registered',
    // fuck.pt
    'forbiden name',
    // xxx.tm
    'domain reserved',
    // fuck.ws
    'restricted from registration',
    // iana.ye
    'domain name is reserved',
  ];

  protected function getReservedRegExp(): string
  {
    return '/' . implode('|', self::RESERVED_PATTERNS) . '/i';
  }

  protected function getReserved(): bool
  {
    return preg_match($this->getReservedRegExp(), $this->whoisData) === 1;
  }

  private const UNREGISTERED_PATTERNS = [
    // ac, ag, ai, au, ax, bm, bn, bz, ca, ee, fi, fr, ga, gf, gg, gi, gm, gw, hm, ie, im, io, je
    // kg, kr, lc, me, mn, mq, mu, ni, nu, nz, pa, pm, pr, re, sc, se, sg, sh, sk, sn, sx, tf, ug
    // uz, vc, wf, ye, yt
    'not found',
    // ad, af, as, bw, by, ci, cm, co, cv, cx, ec, et, fj, fm, fo, gd, gl, gn, gs, gy, hn, ht, id
    // ke, ki, kn, la, lb, ly, ma, mg, ml, mm, mr, ms, mz, nf, ng, pg, pw, rw, sb, sd, so, ss, td
    // tl, vg, vi, ws, zm
    'not exist',
    // ae, il, mc, om, qa, tv, us, vu
    'no data',
    // am, br, cc, cn, dz, ge, jo, jp, mo, no, pt, sa, th, tr, uk
    'no match',
    // at, kz
    'nothing found',
    // bd, bg, eu, np
    'status: available',
    // be
    'status:\tavailable',
    // bf, bi, bj, cd, do, gh, pe, ps, sl, sr, sy, tc, tg, tn
    'no object found',
    // bh, dm, in, iq, kw, ky, lk, my, to
    'is available for registration',
    // bo
    'unregistered domain name',
    // bt
    'could not be found',
    // cl, cr, cz, dk, hr, ir, is, md, mk, mw, nc, ro, ru, si, sm, st, su, tz, ua, ve
    'no entries found',
    // de, lv
    'status: free',
    // gt, hu, nr, pk, rs
    'not registered',
    // hk, vn
    'has not been registered',
    // ls
    'no record found',
    // lu
    'no such domain',
    // mx
    'object_not_found',
    // pf
    'domain unknown',
    // pl, za
    'no information',
    // tm
    'is available for purchase',
    // tw
    'no found',
  ];

  protected function getUnregisteredRegExp(): string
  {
    return '/' . implode('|', self::UNREGISTERED_PATTERNS) . '/i';
  }

  protected function getUnregistered(): bool
  {
    return preg_match($this->getUnregisteredRegExp(), $this->whoisData) === 1;
  }

  protected function getBaseRegExp(string $pattern): string
  {
    return "/^[\\t ]*(?:$pattern)[.\\t ]*:(.+)$/im";
  }

  private const DOMAIN_PATTERNS = [
    // ac, ad, ae, af, ag, ai, am, as, au, aw, bb, bd, bf, bg, bh, bi, bj, bm, bn, bo, bt, bw, by
    // bz, ca, cc, cd, ci, cm, cn, co, cv, cx, dm, do, dz, ec, et, fj, fm, fo, gd, ge, gh, gi, gl
    // gm, gn, gs, gt, gw, gy, hk, hm, hn, hr, ht, id, ie, im, in, io, iq, jo, jp, ke, ki, kn, kr
    // kw, ky, kz, la, lb, lc, lk, ly, ma, me, mg, ml, mm, mn, mo, mr, ms, mu, mx, my, mz, nf, ng
    // ni, nl, no, np, nr, nz, om, pa, pe, pg, pr, ps, pw, qa, ro, rs, rw, sa, sb, sc, sd, se, sg
    // sh, sl, sm, so, ss, st, sx, sy, tc, td, th, tl, tn, to, tt, tv, ug, us, uz, vc, vg, vi, vn
    // vu, ws, ye, za, zm
    'domain name',
    // ar, at, ax, be, br, cr, cz, de, dk, eu, fi, fr, gf, gg, gr, hu, il, ir, is, it, je, ls, lt
    // lv, mc, mk, mq, mw, nc, nu, pk, pm, pt, re, ru, si, sk, sr, su, tf, tg, tm, tz, ua, ve, wf
    // yt
    'domain',
    // lu
    'domainname',
    // md
    'domain  name',
    // xn--j1amh
    'domain name \(utf8\)',
  ];

  protected function getDomainRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::DOMAIN_PATTERNS));
  }

  protected function getDomain(): string
  {
    return toUnicode(explode(' ', $this->extractFirstMatch($this->getDomainRegExp()))[0]);
  }

  private const REGISTRY_WEBSITE_PATTERNS = [
    // iana
    'remarks:      registration information(?::\nremarks)?',
  ];

  protected function getRegistryWebsiteRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::REGISTRY_WEBSITE_PATTERNS));
  }

  protected function getRegistryWebsite(): string
  {
    $url = $this->extractFirstMatch($this->getRegistryWebsiteRegExp());

    return $url && !preg_match('#^https?://#i', $url) ? "http://$url" : $url;
  }

  private const REGISTRY_WHOIS_SERVER_PATTERNS = [
    // bf, bi, cd, gh, ps
    'registry whois server',
    // lu
    'whois-web',
    // pl
    'whois database responses',
    // iana
    'whois',
  ];

  protected function getRegistryWHOISServerRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::REGISTRY_WHOIS_SERVER_PATTERNS));
  }

  protected function getRegistryWHOISServer(): string
  {
    return $this->extractFirstMatch($this->getRegistryWHOISServerRegExp());
  }

  private const REGISTRAR_PATTERNS = [
    // ac, ad, af, ag, ai, am, ar, as, at, ax, bb, bf, bh, bi, bj, bm, bn, bt, bw, by, bz, ca, cc
    // cd, ci, cm, co, cr, cv, cx, cz, dk, dm, do, dz, ec, et, fi, fj, fm, fo, fr, ga, gd, ge, gf
    // gg, gh, gi, gl, gm, gn, gs, gy, hm, hn, hr, ht, hu, id, ie, in, io, iq, je, jo, ke, ki, kn
    // kw, ky, la, lb, lc, ls, lt, ly, ma, mc, md, me, mg, mk, ml, mm, mn, mq, mr, ms, mu, mw, mx
    // my, mz, nc, nf, ng, nu, nz, om, pg, pm, pr, ps, pw, qa, re, ro, rs, ru, rw, sb, sc, sd, se
    // sg, sh, si, sn, so, ss, st, su, sx, td, tf, tg, th, tl, tn, to, tv, tz, us, uz, vc, ve, vg
    // vi, vn, vu, wf, ws, ye, yt, za, zm
    'registrar',
    // ae, au, cl, hk, il
    'registrar name',
    // cn, pe, sl, sr, sy, tc
    'sponsoring registrar',
    // kz
    'current registrar',
    // lu
    'registrar-name',
    // tw
    'registration service provider',
  ];

  protected function getRegistrarRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::REGISTRAR_PATTERNS));
  }

  protected function getRegistrar(): string
  {
    return $this->extractFirstMatch($this->getRegistrarRegExp());
  }

  private const REGISTRAR_URL_PATTERNS = [
    // ac, ad, af, ag, ai, as, au, bb, bf, bh, bm, bz, ca, cc, cl, cm, co, cx, dm, do, ec, et, fj
    // fm, fo, gd, gi, gl, gn, gs, gy, hn, hr, hu, id, ie, in, io, iq, jo, ke, ki, kw, ky, la, lb
    // lc, me, mm, mn, mu, my, mz, nf, ng, nz, om, pr, ps, pw, rw, sb, sc, sd, sh, so, sx, tl, to
    // tv, us, vc, vg, vu, ws, ye, za, zm
    'registrar url',
    // lt
    'registrar website',
    // lu, si
    'registrar-url',
    // sr, tc
    'sponsoring registrar url',
    // tw
    'registration service url',
  ];

  protected function getRegistrarURLRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::REGISTRAR_URL_PATTERNS));
  }

  protected function getRegistrarURL(): string
  {
    $url = $this->extractFirstMatch($this->getRegistrarURLRegExp());

    return $url && !preg_match('#^https?://#i', $url) ? "http://$url" : $url;
  }

  private const REGISTRAR_IANA_ID_PATTERNS = [
    // ac, af, ag, ai, as, bh, bm, bz, ca, cc, co, cx, dm, et, fm, fo, gd, gi, gl, gn, gs, gy, id
    // ie, in, io, iq, ki, kw, ky, la, lc, me, mm, mn, mu, my, nf, ng, om, pr, ps, pw, sb, sc, sd
    // sh, so, sx, tl, to, tv, us, vc, vg, vu, ws, za
    'registrar iana id',
    // sy
    'sponsoring registrar iana id',
  ];

  protected function getRegistrarIANAIdRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::REGISTRAR_IANA_ID_PATTERNS));
  }

  protected function getRegistrarIANAId(): string
  {
    $ianaId = $this->extractFirstMatch($this->getRegistrarIANAIdRegExp());

    return preg_match('/^\d+$/', $ianaId) ? $ianaId : '';
  }

  private const REGISTRAR_WHOIS_SERVER_PATTERNS = [
    // ac, af, ag, ai, au, bb, bh, bm, bz, ca, cc, co, cx, dm, et, fm, fo, gd, gi, gl, gn, gs, gy
    // hr, ht, id, ie, in, io, iq, jo, ke, kw, ky, la, lc, me, mg, mm, mn, mu, my, mz, ng, om, pr
    // pw, sb, sc, sh, so, sx, tl, to, tv, us, vc, vg, vu, ye, za
    'registrar whois server',
    // bd, sl, sr, sy, tc, uz, ws
    'whois server',
    // mx
    'whois tcp uri',
  ];

  protected function getRegistrarWHOISServerRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::REGISTRAR_WHOIS_SERVER_PATTERNS));
  }

  protected function getRegistrarWHOISServer(): string
  {
    return $this->extractFirstMatch($this->getRegistrarWHOISServerRegExp());
  }

  private const CREATION_DATE_PATTERNS = [
    // ac, ad, af, ag, ai, as, aw, bb, bf, bh, bi, bj, bm, bn, bw, by, bz, ca, cc, cd, ci, cl, cm
    // co, cv, cx, dm, do, dz, ec, et, fj, fm, fo, gd, ge, gh, gi, gl, gm, gn, gr, gs, gy, hn, hr
    // ht, id, ie, in, io, iq, jo, ke, ki, kn, kw, ky, la, lb, lc, ly, ma, me, mg, ml, mm, mn, mr
    // ms, mu, my, mz, nf, ng, nl, nz, pa, pg, pk, pr, ps, pt, pw, rw, sb, sc, sd, sg, sh, sl, so
    // sr, ss, sx, sy, tc, td, tl, tn, to, tv, us, uz, vc, vg, vi, vn, vu, ws, ye, za, zm
    'creation date',
    // am, ar, be, cr, cz, dk, ee, hu, ls, lt, mk, mw, tz, ve
    'registered',
    // ax, br, fi, fr, gf, is, it, mc, mq, no, nu, pl, pm, re, ru, se, si, sk, su, tf, ua, wf, yt
    'created',
    // bd, bo
    'activation date',
    // bt, nr, rs, sm, tt
    'registration date',
    // cn
    'registration time',
    // gw
    'submission date',
    // hk
    'domain name commencement date',
    // hm
    'domain creation date',
    // il
    'assigned',
    // jp, mx, nc, tr
    'created on',
    // kg
    'record created',
    // kr
    'registered date',
    // kz
    'domain created',
    // md, ro, ug, uk
    'registered on',
    // np
    'first registered date',
    // tg
    'activation',
    // th
    'created date',
  ];

  protected function getCreationDateRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::CREATION_DATE_PATTERNS));
  }

  protected function getCreationDate(): string
  {
    return $this->extractFirstMatch($this->getCreationDateRegExp());
  }

  protected function getCreationDateISO8601(): ?string
  {
    return $this->getISO8601($this->creationDate);
  }

  private const EXPIRATION_DATE_PATTERNS = [
    // ac, ad, af, ag, ai, as, bf, bh, bi, bj, bm, bw, bz, ca, cc, cd, ci, cm, co, cv, cx, dm, do
    // ec, et, fj, fm, fo, gd, ge, gh, gi, gl, gn, gs, gy, hn, ht, id, ie, in, io, iq, ke, ki, kn
    // kw, ky, la, lb, lc, lk, ly, ma, me, mg, ml, mm, mn, mr, ms, mu, my, mz, nf, ng, ni, pa, pg
    // pr, ps, pw, rw, sb, sc, sd, sg, sh, sl, so, sr, ss, sx, sy, tc, td, tl, to, tv, us, vc, vg
    // vi, vn, vu, ye, za, zm
    'registry expiry date',
    // am, ax, br, dk, fi, is, lt, nu, se, ua
    'expires',
    // ar, cr, cz, ee, ls, mk, mw, si, tz, ve
    'expire',
    // bb, hr, ws
    'registrar registration expiration date',
    // bd, dz, fr, gf, hk, hu, im, mq, pk, pm, re, tf, uk, wf, yt
    'expiry date',
    // bn, bt, by, cl, gr, gw, kr, mx, pt, rs, uz
    'expiration date',
    // bo
    'cutoff date',
    // cn
    'expiration time',
    // gt, nr, tg
    'expiration',
    // hm
    'domain expiration date',
    // il
    'validity',
    // it
    'expire date',
    // jp, mc, nc, ro, tr, ug
    'expires on',
    // kg
    'record expires on',
    // ru, su
    'paid-till',
    // sk
    'valid until',
    // th
    'exp date',
    // tm
    'expiry',
  ];

  protected function getExpirationDateRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::EXPIRATION_DATE_PATTERNS));
  }

  protected function getExpirationDate(): string
  {
    return $this->extractFirstMatch($this->getExpirationDateRegExp());
  }

  protected function getExpirationDateISO8601(): ?string
  {
    return $this->getISO8601($this->expirationDate);
  }

  private const UPDATED_DATE_PATTERNS = [
    // ac, ad, af, ag, ai, aw, bb, bf, bh, bi, bj, bm, bw, bz, ca, cc, cd, ci, cm, co, cv, cx, dm
    // do, ec, et, fj, fm, fo, gd, gh, gi, gl, gn, gs, gy, hn, hr, ht, id, ie, in, io, iq, jo, ke
    // ki, kn, kw, ky, la, lb, lc, ly, ma, me, mg, ml, mm, mn, mr, ms, mu, my, mz, nf, ng, nl, nz
    // pa, pg, pr, ps, pw, rw, sb, sc, sd, sg, sh, so, ss, sx, sy, td, th, tl, to, tv, us, uz, vc
    // vg, vi, vu, ws, ye, za, zm
    'updated date',
    // am, au, kz, pl
    'last modified',
    // ar, at, br, cr, cz, de, ee, ls, mk, mw, tz, ve
    'changed',
    // ax, fi, nu, se, ua
    'modified',
    // bn
    'modified date',
    // by
    'update date',
    // fr, gf, mq, pm, re, tf, wf, yt
    'last-update',
    // gr, kr, np
    'last updated date',
    // it, mc
    'last update',
    // jp, no, uk
    'last updated',
    // kg
    'record last updated on',
    // mx, nc
    'last updated on',
    // rs
    'modification date',
    // sk
    'updated',
  ];

  protected function getUpdatedDateRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::UPDATED_DATE_PATTERNS));
  }

  protected function getUpdatedDate(?string $subject = null): string
  {
    return $this->extractFirstMatch($this->getUpdatedDateRegExp(), $subject);
  }

  protected function getUpdatedDateISO8601(): ?string
  {
    return $this->getISO8601($this->updatedDate);
  }

  private const AVAILABLE_DATE_PATTERNS = [
    // ax, fi
    'available',
    // nu, se
    'date_to_release',
    // ru, su
    'free-date',
  ];

  protected function getAvailableDateRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::AVAILABLE_DATE_PATTERNS));
  }

  protected function getAvailableDate(): string
  {
    return $this->extractFirstMatch($this->getAvailableDateRegExp());
  }

  protected function getAvailableDateISO8601(): ?string
  {
    return $this->getISO8601($this->availableDate);
  }

  private const STATUS_PATTERNS = [
    // ac, ad, af, ag, ai, as, bb, bf, bh, bi, bj, bm, bn, bw, bz, ca, cc, cd, ci, cm, cn, co, cv
    // cx, dm, do, ec, et, fj, fm, fo, gd, ge, gg, gh, gi, gl, gn, gs, gt, gy, hk, hn, ht, id, ie
    // in, io, iq, je, jo, ke, ki, kn, kr, kw, ky, la, lb, lc, ly, ma, me, mg, ml, mm, mn, mr, ms
    // mu, my, mz, nf, ng, nz, pa, pe, pg, pr, ps, pt, pw, qa, ro, rs, rw, sb, sc, sd, sg, sh, sk
    // so, ss, sx, sy, tc, td, tl, tn, to, tr, tv, tw, us, vc, vg, vi, vn, vu, ws, ye, za, zm
    'domain status',
    // ae, am, au, aw, ax, br, cr, cz, de, dk, ee, fi, gw, hu, il, it, jp, ls, lt, lv, mc, mk, mw
    // mx, nl, nu, pf, pk, se, si, sm, sr, st, tg, th, tm, tz, ua, ug, uz
    'status',
    // bg
    'registration status',
    // md
    'domain state',
    // xn--j1amh
    'registry status',
  ];

  private const STATUS_URL_PATTERN = '#^(.+)\s+(?:(https?://\S+)|\((https?://[^\s)]+)\))#i';

  protected function getStatusRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::STATUS_PATTERNS));
  }

  /** @return list<array{text:string, url:string}> */
  protected function getStatus(?string $subject = null): array
  {
    return $this->uniqueStatus(array_map(
      fn($status) => preg_match(self::STATUS_URL_PATTERN, $status, $matches)
        ? ['text' => $matches[1], 'url' => $matches[2] ?: $matches[3]]
        : ['text' => $status, 'url' => ''],
      $this->extractAllMatches($this->getStatusRegExp(), $subject),
    ));
  }

  /**
   * @param non-empty-string $separator
   * @param non-empty-string|null $subSeparator
   *
   * @return list<array{text:string, url:string}>
   */
  protected function getStatusFromExplode(string $separator, ?string $subSeparator = null): array
  {
    return $this->uniqueStatus(array_map(
      fn($status) => [
        'text' => $subSeparator ? explode($subSeparator, $status)[0] : $status,
        'url' => '',
      ],
      $this->uniqueList(explode($separator, $this->extractFirstMatch($this->getStatusRegExp()))),
    ));
  }

  private const STATUS_MAP = [
    'Active' => [
      'aliases' => [
        'active',
        'actif', // ga, sn
        'activo', // pa
        'activ&eacute;', // tg
      ],
      'fragment' => 'ok',
    ],
    'Add Period' => [
      'aliases' => ['addperiod'],
      'fragment' => 'addPeriod',
    ],
    'Auto Renew Period' => [
      'aliases' => ['autorenewperiod'],
      'fragment' => 'autoRenewPeriod',
    ],
    'Client Delete Prohibited' => [
      'aliases' => [
        'clientdeleteprohibited',
        'deleteprohibitedbyregistrar', // gg
      ],
      'fragment' => 'clientDeleteProhibited',
    ],
    'Client Hold' => [
      'aliases' => ['clienthold'],
      'fragment' => 'clientHold',
    ],
    'Client Renew Prohibited' => [
      'aliases' => ['clientrenewprohibited'],
      'fragment' => 'clientRenewProhibited',
    ],
    'Client Transfer Prohibited' => [
      'aliases' => [
        'clienttransferprohibited',
        'transferprohibitedbyregistrar', // gg
        'registranttransferprohibited', // ro
      ],
      'fragment' => 'clientTransferProhibited',
    ],
    'Client Update Prohibited' => [
      'aliases' => [
        'clientupdateprohibited',
        'updateprohibitedbyregistrar', // gg
      ],
      'fragment' => 'clientUpdateProhibited',
    ],
    'Inactive' => [
      'aliases' => [
        'inactive',
        'deactivated', // dk
      ],
      'fragment' => 'inactive',
    ],
    'OK' => [
      'aliases' => [
        'ok',
        'ok(paidandinzone)', // ee
      ],
      'fragment' => 'ok',
    ],
    'Pending Create' => [
      'aliases' => ['pendingcreate'],
      'fragment' => 'pendingCreate',
    ],
    'Pending Delete' => [
      'aliases' => [
        'pendingdelete',
        'tobedeleted', // ls, mk, mw, tz, ve
      ],
      'fragment' => 'pendingDelete',
    ],
    'Pending Renew' => [
      'aliases' => ['pendingrenew'],
      'fragment' => 'pendingRenew',
    ],
    'Pending Restore' => [
      'aliases' => ['pendingrestore'],
      'fragment' => 'pendingRestore',
    ],
    'Pending Transfer' => [
      'aliases' => ['pendingtransfer'],
      'fragment' => 'pendingTransfer',
    ],
    'Pending Update' => [
      'aliases' => ['pendingupdate'],
      'fragment' => 'pendingUpdate',
    ],
    'Redemption Period' => [
      'aliases' => [
        'redemptionperiod',
        'rédemption', // sn
      ],
      'fragment' => 'redemptionPeriod',
    ],
    'Renew Period' => [
      'aliases' => ['renewperiod'],
      'fragment' => 'renewPeriod',
    ],
    'Server Delete Prohibited' => [
      'aliases' => ['serverdeleteprohibited'],
      'fragment' => 'serverDeleteProhibited',
    ],
    'Server Hold' => [
      'aliases' => [
        'serverhold',
        'onhold', // am, kg
        'suspended', // ge, jp, tr
        'dnshold', // it
        'hold', // ro
        '***thisregistrationhasbeensuspended.***', // uk
      ],
      'fragment' => 'serverHold',
    ],
    'Server Renew Prohibited' => [
      'aliases' => [
        'serverrenewprohibited',
        'renewprohibited', // ro
      ],
      'fragment' => 'serverRenewProhibited',
    ],
    'Server Transfer Prohibited' => [
      'aliases' => [
        'servertransferprohibited',
        'transferprohibitedbyregistry', // gg
        'transferlocked', // il
        'transferprohibited', // ro
      ],
      'fragment' => 'serverTransferProhibited',
    ],
    'Server Update Prohibited' => [
      'aliases' => [
        'serverupdateprohibited',
        'updateprohibitedbyregistry', // gg
        'updateprohibited', // ro
      ],
      'fragment' => 'serverUpdateProhibited',
    ],
    'Transfer Period' => [
      'aliases' => ['transferperiod'],
      'fragment' => 'transferPeriod',
    ],
  ];

  protected function formatStatus(): void
  {
    $statusMap = [];

    foreach (self::STATUS_MAP as $text => $value) {
      foreach ($value['aliases'] as $alias) {
        $statusMap[$alias] = [
          'text' => $text,
          'url' => "https://icann.org/epp#{$value['fragment']}",
        ];
      }
    }

    foreach ($this->status as $i => $item) {
      $target = $statusMap[preg_replace('/[\s_]+/', '', strtolower($item['text']))] ?? null;

      if (!$target) {
        continue;
      }

      $this->status[$i]['text'] = $target['text'];

      if (!$item['url'] || $item['url'] === 'https://icann.org/epp#active') {
        $this->status[$i]['url'] = $target['url'];
      }
    }
  }

  private const STATUS_GROUPS = [
    'gracePeriod' => ['Auto Renew Period'],
    'redemptionPeriod' => ['Redemption Period'],
    'pendingDelete' => ['Pending Delete'],
    'hold' => ['Client Hold', 'Server Hold'],
    'inactive' => ['Inactive'],
  ];

  protected function hasStatus(string $group): bool
  {
    foreach ($this->status as $item) {
      if (in_array($item['text'], self::STATUS_GROUPS[$group], true)) {
        return true;
      }
    }

    return false;
  }

  private const NAME_SERVERS_PATTERNS = [
    // ac, ad, ae, af, ag, ai, as, au, bb, bf, bh, bi, bj, bm, bw, by, bz, ca, cc, cd, ci, cl, cm
    // cn, co, cv, cx, dm, do, ec, et, fj, fm, fo, gd, ge, gh, gi, gl, gm, gn, gs, gy, hm, hn, hr
    // ht, id, ie, im, in, io, iq, jo, jp, ke, ki, kn, kw, ky, kz, la, lb, lc, ly, ma, me, mg, ml
    // mm, mn, mr, ms, mu, my, mz, nf, ng, nz, om, pa, pe, pg, pk, pr, ps, pt, pw, qa, rw, sa, sb
    // sc, sd, sg, sh, sl, so, sr, ss, st, sx, sy, tc, td, th, tl, to, tv, us, vc, vg, vi, vn, vu
    // ws, ye, za, zm
    'name server',
    // ar, at, ax, br, cr, cz, de, ee, fi, fr, gf, il, ir, is, ls, lu, lv, mc, mk, mq, mw, nu, pm
    // re, ru, se, su, tf, tz, ua, ve, wf, yt
    'nserver',
    // dk
    'hostname',
    // gr, lt, md, ro, si, sk, ug
    'nameserver',
    // kr
    'host name',
  ];

  protected function getNameServersRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::NAME_SERVERS_PATTERNS));
  }

  /** @return list<string> */
  protected function getNameServers(?string $subject = null): array
  {
    return $this->uniqueList(array_map(
      fn($nameServer) => strtolower(rtrim(preg_split('/[ \t]+/', $nameServer)[0], '.')),
      $this->extractAllMatches($this->getNameServersRegExp(), $subject),
    ));
  }

  /**
   * @param non-empty-string $separator
   * @param non-empty-string $subSeparator
   *
   * @return list<string>
   */
  protected function getNameServersFromExplode(string $separator, string $subSeparator = ' '): array
  {
    return $this->uniqueList(array_map(
      fn($nameServer) => strtolower(rtrim(explode($subSeparator, $nameServer)[0], '.')),
      $this->uniqueList(explode($separator, $this->extractFirstMatch($this->getNameServersRegExp()))),
    ));
  }

  private const DNSSEC_SIGNED_PATTERNS = [
    // ac, ad, af, ag, ai, as, at, au, aw, bg, bh, bi, bj, bw, bz, ca, cc, ci, cn, co, cx, dk, dm
    // ec, fi, fm, fo, ga, gd, gi, gl, gs, gy, hk, hn, ht, id, ie, il, in, io, is, ke, ki, kr, kw
    // ky, la, lb, lc, mc, md, me, mg, ml, mm, mn, mr, mu, my, nf, nl, no, nu, nz, pg, pl, pr, pw
    // ro, sa, sb, sc, se, sg, sh, sk, sn, ss, sx, th, tl, tn, tv, us, vc, vn, vu, za, zm
    'dnssec',
    // gr
    'delegation signed',
    // it
    'signed',
    // rs
    'dnssec signed',
  ];

  private const DNSSEC_SIGNED_EXTRA_PATTERNS = [
    // br
    'dsrecord',
    // cr, cz, de, ee, tz, ve
    'dnskey',
    // fr, gf, mq, pm, re, tf, wf, yt
    'key1-tag',
    // jp
    'signing key',
    // kg, ua, iana
    'ds-rdata',
    // lt, si
    'ds',
    // mx
    'ds record',
  ];

  private const DNSSEC_SIGNED_VALUES = [
    // ac, ad, af, ag, ai, as, au, bh, bi, bj, bw, bz, ca, cc, ci, cn, co, cx, dm, ec, fm, fo, ga
    // gd, gi, gl, gs, gy, hk, hn, ht, ie, in, io, ke, ki, kw, ky, la, lb, lc, me, mg, ml, mm, mn
    // mr, mu, my, nf, nz, pg, pr, pw, sa, sb, sc, sg, sh, sn, ss, sx, th, tl, tv, us, vc, vn, vu
    // za, zm
    'signeddelegation',
    // at, id, il, kr, mc, no, pl, tn, uk
    'signed',
    // aw, it, nl, rs, sk
    'yes',
    // bg, md, ro
    'active',
    // dk, fi, is, nu, se
    'signed delegation',
    // gr
    'true',
  ];

  protected function getDNSSECSignedRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::DNSSEC_SIGNED_PATTERNS));
  }

  protected function getDNSSECSignedExtraRegExp(): string
  {
    return $this->getBaseRegExp(implode('|', self::DNSSEC_SIGNED_EXTRA_PATTERNS));
  }

  protected function getDNSSECSigned(?string $subject = null): ?bool
  {
    $target = $subject ?? $this->whoisData;

    $value = $this->extractFirstMatch($this->getDNSSECSignedRegExp(), $target);
    if ($value) {
      return in_array(strtolower($value), self::DNSSEC_SIGNED_VALUES, true);
    }

    return preg_match($this->getDNSSECSignedExtraRegExp(), $target, $matches)
      ? (bool)trim($matches[1])
      : null;
  }

  private const PLACEHOLDER_VALUES = [
    // whois.bf
    'http://registrarurl',
    // *.gov.il
    'n/a',
    // lv, whois.nu
    '-',
    // nc, sr
    'none',
    // whois.pl
    'not defined',
  ];

  private const SANITIZABLE_FIELDS = [
    'domain',
    'registryWebsite',
    'registryWHOISServer',
    'registryRDAPServer',
    'registrar',
    'registrarURL',
    'registrarIANAId',
    'registrarWHOISServer',
    'registrarRDAPServer',
    'creationDate',
    'expirationDate',
    'updatedDate',
    'availableDate',
  ];

  private function isPlaceholder(string $value): bool
  {
    return in_array(strtolower($value), self::PLACEHOLDER_VALUES, true);
  }

  protected function sanitizeFields(): void
  {
    foreach (self::SANITIZABLE_FIELDS as $field) {
      if ($this->isPlaceholder($this->$field)) {
        $this->$field = '';
      }
    }

    $this->status = array_values(array_filter(
      $this->status,
      fn($item) => !$this->isPlaceholder($item['text']),
    ));

    $this->nameServers = array_values(array_filter(
      $this->nameServers,
      fn($nameServer) => !$this->isPlaceholder($nameServer),
    ));
  }

  public function getUnknown(): bool
  {
    return !$this->registrar &&
      !$this->creationDate &&
      !$this->expirationDate &&
      !$this->updatedDate &&
      !$this->availableDate &&
      !$this->status &&
      !$this->nameServers;
  }

  protected function extractFirstMatch(string $regExp, ?string $subject = null): string
  {
    return preg_match($regExp, $subject ?? $this->whoisData, $matches)
      ? trim($matches[1] ?? '')
      : '';
  }

  /** @return list<string> */
  protected function extractAllMatches(string $regExp, ?string $subject = null): array
  {
    preg_match_all($regExp, $subject ?? $this->whoisData, $matches);

    return $this->uniqueList($matches[1] ?? []);
  }

  protected function getISO8601(string $dateStr): ?string
  {
    // In RDAP, the expiration date of whois.tw is 'Z'
    if (!$dateStr || $dateStr === 'Z') {
      return null;
    }

    try {
      $hasTime = preg_match('/\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?/', $dateStr);
      $timezone = new DateTimeZone($hasTime ? $this->timezone : 'UTC');

      $date = $this->dateFormat === null
        ? new DateTime($dateStr, $timezone)
        : DateTime::createFromFormat($this->dateFormat, $dateStr, $timezone);

      if ($date === false) {
        return null;
      }

      $date->setTimezone(new DateTimeZone('UTC'));

      return $date->format($hasTime ? 'Y-m-d\TH:i:s\Z' : 'Y-m-d');
    } catch (Throwable) {
      return null;
    }
  }

  protected function getDateDiffText(?string $start, ?string $end): string
  {
    if (!$start || !$end) {
      return '';
    }

    try {
      $timezone = new DateTimeZone('UTC');

      $interval = (new DateTime($start, $timezone))->diff(new DateTime($end, $timezone));

      $sign = $interval->invert ? '-' : '';

      if (!$interval->y && !$interval->m && !$interval->d) {
        return $interval->h
          ? $sign . $this->plural($interval->h, 'hour')
          : $sign . $this->plural($interval->i, 'minute');
      }

      $parts = [];

      foreach (['y' => 'year', 'm' => 'month', 'd' => 'day'] as $property => $unit) {
        if ($interval->$property) {
          $parts[] = $this->plural($interval->$property, $unit);
        }
      }

      $diffText = $sign . implode(' ', $parts);
      $daysText = $sign . $this->plural($interval->days, 'day');

      return $diffText === $daysText ? $diffText : "$diffText ($daysText)";
    } catch (Throwable) {
      return '';
    }
  }

  private function plural(int $value, string $unit): string
  {
    return "$value $unit" . ($value === 1 ? '' : 's');
  }

  protected function getDateDiffSeconds(?string $start, ?string $end): ?int
  {
    if (!$start || !$end) {
      return null;
    }

    try {
      $timezone = new DateTimeZone('UTC');

      return (new DateTime($end, $timezone))->getTimestamp()
        - (new DateTime($start, $timezone))->getTimestamp();
    } catch (Throwable) {
      return null;
    }
  }

  /** @return list<array{text:string, url:string}> */
  protected function uniqueStatus(array $status): array
  {
    $texts = [];

    foreach ($status as $item) {
      $texts[$item['text']] ??= $item;
    }

    return array_values($texts);
  }

  /** @return list<string> */
  protected function uniqueList(array $items): array
  {
    return array_values(array_unique(array_filter(array_map('trim', $items))));
  }
}
