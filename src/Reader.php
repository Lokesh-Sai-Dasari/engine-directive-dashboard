<?php
declare(strict_types=1);

/** Turns one Federal Register record into the fields a support team needs. */
final class Reader
{
    /** Names change over the years; these are the companies behind them today, as the notices themselves describe. */
    private const MAKERS = [
        'CFM International' => '/^CFM/i', 'International Aero Engines' => '/^(International Aero|IAE)/i', 'Engine Alliance' => '/^Engine Alliance/i',
        'GE Aviation Czech' => '/^GE Aviation Czech|^(WALTER|MOTORLET)/i', 'General Electric' => '/^(General Electric|GE )/i',
        'Pratt & Whitney Canada' => '/^Pratt (&|and) Whitney Canada/i', 'Pratt & Whitney' => '/^Pratt (&|and) Whitney/i',
        'Rolls-Royce Deutschland' => '/^Rolls-Royce.*Deutschland/i', 'Rolls-Royce Corporation' => '/^Rolls-Royce (Corporation|Corp)|^Allison/i', 'Rolls-Royce plc' => '/^Rolls-Royce/i',
        'Safran Helicopter Engines' => '/^(Safran Helicopter|Turbomeca)/i', 'Safran Aircraft Engines' => '/^(Safran Aircraft|SNECMA)/i',
        'Honeywell' => '/^(Honeywell|AlliedSignal|Allied Signal|Garrett)/i', 'Lycoming' => '/^(Textron )?Lycoming/i', 'Continental' => '/^(Continental|Teledyne)/i',
        'Austro Engine' => '/^Austro/i', 'Rotax' => '/^(BRP|Bombardier-Rotax|Rotax)/i', 'Williams International' => '/^Williams/i', 'Technify / Thielert' => '/^(Technify|Thielert)/i',
    ];

    /** @return array<string,mixed>|null null when the record is not a directive about engines */
    public static function read(array $r): ?array
    {
        $title = self::squash((string)($r['title'] ?? ''));
        if (!preg_match('/^Airworthiness Directives?\s*[;:,.]?\s*(.+)$/i', $title, $m)) return null;
        $subject = $m[1];
        if (!preg_match('/engines?\b|turbo(fan|jet|prop|shaft)/i', $subject)) return null;
        $number = null;
        foreach ((array)($r['docket_ids'] ?? []) as $id) {
            if ($number = self::numbers((string)$id)[0] ?? null) break;
        }
        if ($number === null) return null;
        $text = self::squash((string)($r['abstract'] ?? ''));
        return [
            'number' => $number, 'document' => (string)$r['document_number'], 'title' => $subject, 'maker' => self::maker($subject), 'kind' => self::kind($subject . ' ' . $text),
            'published' => (string)$r['publication_date'], 'effective' => $r['effective_on'] ?? null, 'summary' => $text, 'url' => (string)($r['html_url'] ?? ''),
            // "Request for comments" on a final rule means it took effect without the usual notice period first.
            'urgent' => stripos((string)($r['action'] ?? ''), 'request for comments') !== false ? 1 : 0,
            'correction' => (!empty($r['correction_of']) || stripos((string)($r['action'] ?? ''), 'correction') !== false) ? 1 : 0,
            'replaces' => array_values(array_diff(array_unique(array_filter([...self::replaced($text), self::revises($number)])), [$number])),
        ];
    }

    /**
     * Directives ended by this rule, read from its legal text, which names them even when the summary only says "an existing AD".
     * Two places count: the amendment ("Removing Airworthiness Directive 2018-11-16 ..., and adding") and the paragraph "Affected ADs",
     * which also covers emergency directives that were mailed to owners and never printed in the Code.
     * @return list<string>|null null when the legal part cannot be found
     */
    public static function legal(string $fullText): ?array
    {
        $t = self::squash(html_entity_decode(strip_tags($fullText)));
        if (!preg_match('/39\.13 \[(?:Amended|Corrected)\](.{0,9000})/iu', $t, $m)) return null;
        $out = [];
        if (preg_match('/^.{0,400}?remov(?:ing|e)\b(.{0,1500}?)(?:\badding\b|\badd\b|\(a\) )/i', $m[1], $x)) $out = self::numbers($x[1]);
        // Until 2011 the heading stood before the letter ("Affected ADs (b) This AD supersedes ..."), and afterwards behind it.
        if (preg_match('/(?:\(b\) (?:Affected|Related) (?:ADs?|Airworthiness Directives?)|(?:Affected|Related) (?:ADs?|Airworthiness Directives?) \(b\))(.{0,900}?)\(c\) /i', $m[1], $x)) {
            foreach (preg_split('/(?<=[.;])\s+(?=[A-Z(])/', $x[1]) ?: [] as $line) {
                if (preg_match('/\b(supersede[sd]?|superseding|replaces)\b/i', $line)) $out = array_merge($out, self::numbers($line));
            }
        }
        return array_values(array_unique($out));
    }

    /** Revision 1 takes the place of the original, revision 2 of revision 1. */
    public static function revises(string $number): ?string
    {
        if (!preg_match('/^(.+)R(\d)$/', $number, $m)) return null;
        return (int)$m[2] > 1 ? $m[1] . 'R' . ((int)$m[2] - 1) : $m[1];
    }

    /** Directive numbers such as 2018-11-16. Line breaks in the source leave spaces inside some of them ("2024-19- 14"). @return list<string> */
    public static function numbers(string $text): array
    {
        preg_match_all('/\b((?:19|20)\d{2}|\d{2})\s?-\s?(\d{2})\s?-\s?(\d{2})(R\d)?\b/', $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) {
            $year = strlen($x[1]) === 2 ? ((int)$x[1] > 40 ? '19' : '20') . $x[1] : $x[1];
            if ((int)$x[2] >= 1 && (int)$x[2] <= 27) $out[] = "$year-$x[2]-$x[3]" . ($x[4] ?? '');
        }
        return array_values(array_unique($out));
    }

    /** Only sentences that say a directive is being replaced count. Others mention earlier directives without ending them. @return list<string> */
    public static function replaced(string $text): array
    {
        $out = [];
        foreach (preg_split('/(?<=[.;])\s+(?=[A-Z])/', $text) ?: [] as $s) {
            if (preg_match('/\b(supersed(es|ing|e)|removes an existing|removing|rescind(s|ing))\b/i', $s)) $out = array_merge($out, self::numbers($s));
        }
        return array_values(array_unique($out));
    }

    public static function maker(string $subject): string
    {
        foreach (self::MAKERS as $name => $pattern) if (preg_match($pattern, $subject)) return $name;
        return trim(preg_replace('/[\s,(]+(\(.*|Model.*|Various.*|Turbo.*|Reciprocating.*|Aircraft.*|Engines?.*)$/i', '', $subject) ?? $subject) ?: 'Other';
    }

    private static function kind(string $t): string
    {
        foreach (['turbofan', 'turboshaft', 'turboprop', 'turbojet'] as $k) if (stripos($t, $k) !== false) return $k;
        return preg_match('/reciprocating|piston|diesel/i', $t) ? 'piston' : 'not stated';
    }

    private static function squash(string $s): string { return trim(preg_replace('/\s+/', ' ', $s) ?? $s); }
}
