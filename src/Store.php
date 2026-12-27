<?php
declare(strict_types=1);

/** SQLite storage and the queries behind the dashboard. */
final class Store
{
    public readonly PDO $db;

    public function __construct(string $path)
    {
        $this->db = new PDO("sqlite:$path", options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA foreign_keys = ON;
            CREATE TABLE IF NOT EXISTS directive(number TEXT PRIMARY KEY, document TEXT NOT NULL, title TEXT NOT NULL, maker TEXT NOT NULL, kind TEXT NOT NULL,
                published TEXT NOT NULL, effective TEXT, summary TEXT NOT NULL, url TEXT NOT NULL, urgent INTEGER NOT NULL, correction INTEGER NOT NULL);
            CREATE TABLE IF NOT EXISTS replacement(newer TEXT NOT NULL REFERENCES directive(number) ON DELETE CASCADE, older TEXT NOT NULL, PRIMARY KEY(newer, older));
            CREATE INDEX IF NOT EXISTS replacement_older ON replacement(older);
            CREATE INDEX IF NOT EXISTS directive_maker ON directive(maker, published);');
    }

    /** Saves a batch in one transaction. A correction never overwrites the full notice. @return array{added:int,changed:int} */
    public function save(array $rows): array
    {
        $count = ['added' => 0, 'changed' => 0];
        $cols = ['number', 'document', 'title', 'maker', 'kind', 'published', 'effective', 'summary', 'url', 'urgent', 'correction'];
        $find = $this->db->prepare('SELECT * FROM directive WHERE number = ?');
        $links = $this->db->prepare('SELECT older FROM replacement WHERE newer = ? ORDER BY older');
        $put = $this->db->prepare('INSERT INTO directive(' . implode(',', $cols) . ') VALUES(:' . implode(',:', $cols) . ') ON CONFLICT(number) DO UPDATE SET '
            . implode(',', array_map(fn($c) => "$c=excluded.$c", array_slice($cols, 1))));
        $this->db->beginTransaction();
        try {
            foreach ($rows as $r) {
                $find->execute([$r['number']]);
                $old = $find->fetch() ?: null;
                $find->closeCursor();
                // Two documents can carry one number (a correction, or a notice printed again). The first full notice wins, whatever the order.
                if ($old && $old['document'] !== $r['document'] && [$old['correction'], $old['published']] <= [$r['correction'], $r['published']]) continue;
                $new = array_intersect_key($r, array_flip($cols));
                $links->execute([$r['number']]);
                $before = $links->fetchAll(PDO::FETCH_COLUMN);
                $after = $r['replaces'];
                sort($after);
                if ($old && $before === $after && array_map('strval', $old) === array_map('strval', array_replace($old, $new))) continue;
                $put->execute($new);
                $this->db->prepare('DELETE FROM replacement WHERE newer = ?')->execute([$r['number']]);
                foreach ($r['replaces'] as $older) $this->db->prepare('INSERT INTO replacement VALUES(?, ?)')->execute([$r['number'], $older]);
                $count[$old ? 'changed' : 'added']++;
            }
            $this->db->commit();
        } catch (Throwable $e) { $this->db->rollBack(); throw $e; }
        return $count;
    }

    /** @return array{0:string,1:array} */
    private function where(array $f): array
    {
        $w = ['1=1']; $a = [];
        if (($f['maker'] ?? '') !== '') { $w[] = 'd.maker = :maker'; $a['maker'] = $f['maker']; }
        if (($f['kind'] ?? '') !== '') { $w[] = 'd.kind = :kind'; $a['kind'] = $f['kind']; }
        if (($f['q'] ?? '') !== '') { $w[] = "(d.summary LIKE :q ESCAPE '!' OR d.title LIKE :q ESCAPE '!' OR d.number LIKE :q ESCAPE '!')"; $a['q'] = '%' . strtr($f['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'; }
        if (($f['status'] ?? '') === 'current') $w[] = 'NOT EXISTS(SELECT 1 FROM replacement r WHERE r.older = d.number)';
        if (($f['status'] ?? '') === 'replaced') $w[] = 'EXISTS(SELECT 1 FROM replacement r WHERE r.older = d.number)';
        return [implode(' AND ', $w), $a];
    }

    private function all(string $sql, array $a = []): array { $s = $this->db->prepare($sql); $s->execute($a); return $s->fetchAll(); }

    public function search(array $f, int $page = 1, int $size = 20): array
    {
        [$w, $a] = $this->where($f);
        $total = (int)$this->all("SELECT COUNT(*) n FROM directive d WHERE $w", $a)[0]['n'];
        $rows = $this->all("SELECT d.*, (SELECT MIN(newer) FROM replacement r WHERE r.older = d.number) AS replaced_by FROM directive d WHERE $w
            ORDER BY d.published DESC, d.number DESC LIMIT " . max(1, min(100, $size)) . ' OFFSET ' . (max(1, $page) - 1) * max(1, min(100, $size)), $a);
        return ['total' => $total, 'rows' => $rows];
    }

    /** Every directive linked to this one, oldest first, by following replacements in both directions. */
    public function chain(string $number): array
    {
        return $this->all('WITH RECURSIVE back(n) AS (SELECT :n UNION SELECT older FROM replacement JOIN back ON newer = n),
                forward(n) AS (SELECT :n UNION SELECT newer FROM replacement JOIN forward ON older = n)
            SELECT x.n AS number, d.published, d.title, d.url, NOT EXISTS(SELECT 1 FROM replacement r WHERE r.older = x.n) AS current
            FROM (SELECT n FROM back UNION SELECT n FROM forward) x LEFT JOIN directive d ON d.number = x.n ORDER BY x.n', ['n' => $number]);
    }

    public function summary(): array
    {
        return [
            'totals' => $this->all('SELECT COUNT(*) directives, SUM(EXISTS(SELECT 1 FROM replacement r WHERE r.older = d.number)) replaced, MIN(published) first, MAX(published) last,
                (SELECT COUNT(*) FROM replacement) links FROM directive d')[0],
            'years' => $this->all("SELECT CAST(substr(published,1,4) AS INTEGER) year, COUNT(*) directives, SUM(EXISTS(SELECT 1 FROM replacement r WHERE r.newer = d.number)) replacing, SUM(urgent) urgent FROM directive d GROUP BY 1 ORDER BY 1"),
            'makers' => $this->all('SELECT maker, COUNT(*) directives, SUM(NOT EXISTS(SELECT 1 FROM replacement r WHERE r.older = d.number)) current FROM directive d GROUP BY maker ORDER BY current DESC, maker'),
        ];
    }
}
