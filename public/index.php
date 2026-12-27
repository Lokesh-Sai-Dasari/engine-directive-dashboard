<?php
declare(strict_types=1);
require __DIR__ . '/../src/Store.php';
$h = fn(mixed $s): string => htmlspecialchars((string)$s, ENT_QUOTES);
$s = (new Store(__DIR__ . '/../data/directives.sqlite'))->summary();
$t = $s['totals'];
$max = max(array_column($s['years'], 'directives') ?: [1]);
$makers = array_slice($s['makers'], 0, 10);
$top = max(array_column($makers, 'directives') ?: [1]);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Engine safety directives</title><link rel="stylesheet" href="app.css"></head><body>
<header><h1>Engine safety directives</h1>
<p><?= number_format((int)$t['directives']) ?> FAA airworthiness directives about aircraft engines, <?= $h(substr((string)$t['first'], 0, 4)) ?> to <?= $h($t['last']) ?>. <b><?= number_format((int)$t['replaced']) ?> have been replaced by a newer one</b> and should no longer be followed.</p></header>
<main>
<section class="charts">
<figure><figcaption>Directives published each year <span class="key"><i class="a"></i>new <i class="b"></i>replacing an older one</span></figcaption>
<div class="years"><?php foreach ($s['years'] as $y): $r = (int)$y['replacing']; $n = (int)$y['directives']; ?>
<div title="<?= $h("$y[year]: $n directives, $r replacing an older one") ?>"><span class="num"><?= $n ?></span><span class="b" style="height:<?= round(150 * $r / $max, 1) ?>px"></span><span class="a" style="height:<?= round(150 * ($n - $r) / $max, 1) ?>px"></span><span class="lab"><?= $h(substr((string)$y['year'], 2)) ?></span></div>
<?php endforeach ?></div></figure>
<figure><figcaption>Directives not yet replaced, by maker <span class="key"><i class="a"></i>not replaced <i class="c"></i>replaced</span></figcaption>
<?php foreach ($makers as $m): $c = (int)$m['current']; $n = (int)$m['directives']; ?>
<button type="button" class="maker" data-maker="<?= $h($m['maker']) ?>"><span><?= $h($m['maker']) ?></span><span class="bar"><i class="a" style="width:<?= round(100 * $c / $top, 1) ?>%"></i><i class="c" style="width:<?= round(100 * ($n - $c) / $top, 1) ?>%"></i></span><span class="num"><?= $c ?></span></button>
<?php endforeach ?></figure></section>
<section><h2>Look up a directive</h2>
<form id="f"><label>Search <input type="search" name="q" placeholder="Number, part or engine model"></label>
<label>Maker <select name="maker"><option value="">All</option><?php foreach ($s['makers'] as $m): ?><option><?= $h($m['maker']) ?></option><?php endforeach ?></select></label>
<label>Engine type <select name="kind"><option value="">All</option><?php foreach (['turbofan', 'turboshaft', 'turboprop', 'turbojet', 'piston'] as $k): ?><option><?= $k ?></option><?php endforeach ?></select></label>
<label>Status <select name="status"><option value="">All</option><option value="current">Not replaced</option><option value="replaced">Replaced</option></select></label></form>
<p id="count" aria-live="polite"></p><div id="list"></div><nav><button id="prev">Previous</button> <button id="next">Next</button></nav></section>
<p class="note">Always check the FAA's own record before acting. This page reads notices automatically and can be wrong.</p>
</main><script src="app.js"></script></body></html>
