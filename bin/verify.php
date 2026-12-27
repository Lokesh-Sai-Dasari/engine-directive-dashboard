<?php
declare(strict_types=1);
// php bin/verify.php   How many replacements would be missed by reading only the summary? Uses the texts that sync.php saved.
foreach (['Reader', 'Store'] as $f) require __DIR__ . "/../src/$f.php";
$db = (new Store(__DIR__ . '/../data/directives.sqlite'))->db;
$t = ['directives' => 0, 'replacements in legal text' => 0, 'also in summary' => 0, 'only in legal text' => 0, 'only in summary' => 0];
$examples = [];
foreach ($db->query('SELECT number, document, summary FROM directive')->fetchAll() as $d) {
    $legal = Reader::legal((string)@file_get_contents(__DIR__ . "/../data/text/$d[document].txt"));
    if ($legal === null) continue;
    $legal = array_diff($legal, [$d['number']]); $short = array_diff(Reader::replaced($d['summary']), [$d['number']]);
    $t['directives']++; $t['replacements in legal text'] += count($legal); $t['also in summary'] += count(array_intersect($legal, $short));
    $t['only in legal text'] += count(array_diff($legal, $short));
    foreach (array_diff($short, $legal) as $x) { $t['only in summary']++; $examples[] = "$d[number] ($d[document]) summary says it replaces $x"; }
}
echo json_encode($t, JSON_PRETTY_PRINT), "\n", implode("\n", $examples), "\n";
