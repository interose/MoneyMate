<?php

namespace App\Lib\Bank;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Finds the logo of a bank on its website (apple-touch-icon, icon links,
 * /favicon.ico) and stores it under public/uploads/bank-logos.
 */
final class BankLogoFetcher
{
    private const PUBLIC_DIR = 'uploads/bank-logos';
    private const MAX_BYTES = 512 * 1024;
    private const IMAGE_TYPES = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.project_dir%/public')] private readonly string $publicDir,
    ) {
    }

    /**
     * Guesses the bank website from the FinTS URL: fints.dkb.de -> dkb.de.
     */
    public static function guessWebsite(?string $fintsUrl): ?string
    {
        $host = parse_url((string) $fintsUrl, PHP_URL_HOST);
        if (!$host || filter_var($host, FILTER_VALIDATE_IP)) {
            return null;
        }

        $labels = explode('.', strtolower($host));

        return implode('.', array_slice($labels, -2));
    }

    /**
     * @return string|null public path of the stored logo, null if none was found
     */
    public function fetch(string $website, string $name): ?string
    {
        $base = $this->normalize($website);
        if (null === $base) {
            return null;
        }

        foreach ($this->candidates($base) as $url) {
            $image = $this->download($url);
            if (null !== $image) {
                return $this->store($image['body'], $image['extension'], $name);
            }
        }

        return null;
    }

    private function normalize(string $website): ?string
    {
        $website = trim($website);
        if (!preg_match('~^https?://~i', $website)) {
            $website = 'https://'.$website;
        }

        $parts = parse_url($website);
        if (!isset($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        return strtolower($parts['scheme']).'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * Icon URLs from the start page, biggest first, then the well-known locations.
     *
     * @return string[]
     */
    private function candidates(string $base): array
    {
        $icons = [];

        try {
            $html = $this->client->request('GET', $base.'/', ['timeout' => 8, 'max_redirects' => 5])->getContent();
            preg_match_all('~<link\b[^>]*>~i', $html, $links);

            foreach ($links[0] as $link) {
                if (!preg_match('~rel=["\']?([^"\'>]+)~i', $link, $rel) || !preg_match('~href=["\']?([^"\'\s>]+)~i', $link, $href)) {
                    continue;
                }
                $rel = strtolower($rel[1]);
                if (!str_contains($rel, 'icon')) {
                    continue;
                }

                preg_match('~sizes=["\']?(\d+)~i', $link, $size);
                $score = (int) ($size[1] ?? 0) + (str_contains($rel, 'apple-touch-icon') ? 1000 : 0);
                $icons[$this->absolute($base, html_entity_decode($href[1]))] = $score;
            }
        } catch (\Throwable $e) {
            $this->logger->info('Bank logo: start page of {base} not readable: {message}', ['base' => $base, 'message' => $e->getMessage()]);
        }

        arsort($icons);

        return array_unique([...array_keys($icons), $base.'/apple-touch-icon.png', $base.'/favicon.ico']);
    }

    private function absolute(string $base, string $href): string
    {
        if (preg_match('~^https?://~i', $href)) {
            return $href;
        }
        if (str_starts_with($href, '//')) {
            return 'https:'.$href;
        }

        return $base.'/'.ltrim($href, '/');
    }

    /**
     * @return array{body: string, extension: string}|null
     */
    private function download(string $url): ?array
    {
        if (!preg_match('~^https?://~i', $url)) {
            return null;
        }

        try {
            $response = $this->client->request('GET', $url, ['timeout' => 8, 'max_redirects' => 5]);
            if (200 !== $response->getStatusCode()) {
                return null;
            }

            $type = strtolower(trim(explode(';', $response->getHeaders()['content-type'][0] ?? '')[0]));
            $body = $response->getContent();
        } catch (\Throwable $e) {
            $this->logger->info('Bank logo: {url} not readable: {message}', ['url' => $url, 'message' => $e->getMessage()]);

            return null;
        }

        if (!isset(self::IMAGE_TYPES[$type]) || '' === $body || strlen($body) > self::MAX_BYTES) {
            return null;
        }

        return ['body' => $body, 'extension' => self::IMAGE_TYPES[$type]];
    }

    private function store(string $body, string $extension, string $name): string
    {
        $slug = trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($name)), '-') ?: 'bank';
        $file = sprintf('%s/%s-%s.%s', self::PUBLIC_DIR, $slug, substr(sha1($body), 0, 8), $extension);

        (new Filesystem())->dumpFile($this->publicDir.'/'.$file, $body);

        return '/'.$file;
    }
}
