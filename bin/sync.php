<?php
declare(strict_types=1);
// php bin/sync.php [first year]   Copies engine directives into data/directives.sqlite. Safe to run again.
foreach (['Reader', 'Store', 'Register'] as $f) require __DIR__ . "/../src/$f.php";
@mkdir(__DIR__ . '/../data/text', recursive: true);
$store = new Store(__DIR__ . '/../data/directives.sqlite');
$sum = ['read' => 0, 'engine directives' => 0, 'added' => 0, 'changed' => 0, 'no legal text' => 0];
foreach (Register::rules((int)($argv[1] ?? 2006), (int)date('Y')) as $year => $rows) {
    $kept = [];
    foreach ($rows as $row) {
        if (!$d = Reader::read($row)) continue;
        // The full text of a published rule never changes, so it is fetched once and kept.
        $file = __DIR__ . '/../data/text/' . preg_replace('/[^\w-]/', '', $d['document']) . '.txt';
        if (!is_file($file)) {
            file_put_contents($file, Register::get($row['raw_text_url']));
            usleep(700_000); // be a polite guest: this is a free public service
        }
        $legal = Reader::legal((string)file_get_contents($file));
        if ($legal === null) { $sum['no legal text']++; }
        // Either place is enough: the legal text names directives the summary leaves out, and a few emergency ones appear only in the summary.
        else $d['replaces'] = array_values(array_diff(array_unique([...$legal, ...$d['replaces']]), [$d['number']]));
        $kept[] = $d;
    }
    $c = $store->save($kept);
    $sum['read'] += count($rows); $sum['engine directives'] += count($kept); $sum['added'] += $c['added']; $sum['changed'] += $c['changed'];
    echo "$year: " . count($kept) . ' of ' . count($rows) . "\n";
}
echo json_encode($sum), "\n";
