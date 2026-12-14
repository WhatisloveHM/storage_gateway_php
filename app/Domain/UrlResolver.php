<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class UrlResolver
{
    public function decide(Category $c, Visibility $v, StorageTarget $t, bool $forcePresign): UrlDecision
    {
        $domain = $this->nonEmptyDomain($t->cdnDomain);
        $useCdn = $c === Category::Image
            && $v === Visibility::Public
            && $t->cdnEnabled
            && $domain !== null
            && !$forcePresign;

        return $useCdn
            ? new UrlDecision(UrlKind::Cdn, $domain)
            : new UrlDecision(UrlKind::Presigned, null);
    }

    public function forDownload(): UrlDecision
    {
        return new UrlDecision(UrlKind::Presigned, null);
    }

    public function cdnUrl(string $domain, string $key): string
    {
        $domain = preg_replace('#^https?://#i', '', $domain);
        $domain = rtrim((string) $domain, '/');
        return 'https://' . $domain . '/' . ltrim($key, '/');
    }

    private function nonEmptyDomain(?string $domain): ?string
    {
        if ($domain === null) {
            return null;
        }
        $domain = trim($domain);
        return $domain === '' ? null : $domain;
    }
}
