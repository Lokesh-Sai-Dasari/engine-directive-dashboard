<?php
declare(strict_types=1);

/** The Federal Register's public API: no key needed. */
final class Register
{
    public static function get(string $url, int $tries = 6): string
    {
        for ($i = 1; ; $i++) {
            $c = curl_init($url);
            $wait = 0;
            curl_setopt_array($c, [CURLOPT_HEADERFUNCTION => function ($c, string $h) use (&$wait): int {
                if (preg_match('/^retry-after:\s*(\d+)/i', $h, $m)) $wait = (int)$m[1];
                return strlen($h);
            }, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60, CURLOPT_USERAGENT => 'engine-directive-dashboard']);
            $body = curl_exec($c);
            $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
            if (is_string($body) && $code === 200) return $body;
            if ($i >= $tries || ($code >= 400 && $code < 500 && $code !== 429)) throw new RuntimeException("GET $url failed: HTTP $code " . curl_error($c));
            sleep(min(300, max($wait, $code === 429 ? 30 * $i : 2 ** $i))); // wait as long as the server asks
        }
    }

    /** One request per year, because the API stops at 2,000 results per search. @return iterable<int,array> */
    public static function rules(int $from, int $to): iterable
    {
        for ($year = $from; $year <= $to; $year++) {
            $q = ['per_page' => 1000, 'conditions' => ['agencies' => ['federal-aviation-administration'], 'type' => ['RULE'], 'term' => '"airworthiness directives" engines', 'publication_date' => ['year' => $year]],
                'fields' => ['title', 'document_number', 'publication_date', 'abstract', 'docket_ids', 'effective_on', 'html_url', 'correction_of', 'action', 'raw_text_url']];
            $url = 'https://www.federalregister.gov/api/v1/documents.json?' . preg_replace('/%5B\d+%5D=/', '%5B%5D=', http_build_query($q)); // this API wants [] and not [0]
            $rows = [];
            while ($url) {
                $page = json_decode(self::get($url), true, flags: JSON_THROW_ON_ERROR);
                array_push($rows, ...($page['results'] ?? []));
                $url = $page['next_page_url'] ?? null;
            }
            yield $year => $rows;
        }
    }
}
