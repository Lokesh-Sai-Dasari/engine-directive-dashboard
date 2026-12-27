# Results

27 December 2026, Windows 11 laptop, PHP 8.4.29, PHPUnit 12.5: 16 tests passed.

`php bin/sync.php`: 2,493 airworthiness directive rules read, 1,099 about engines, 1,055 distinct directives stored (the rest are corrections and repeated notices). A second run added 0 and changed 0. Seven notices have no legal text that could be found.

`php bin/verify.php`, on 1,051 directives whose legal text was found:

| Replacements | Count |
|---|---|
| Named in the legal text | 307 |
| Also named in the summary | 177 |
| Only in the legal text | 130 |
| Only in the summary | 1 (a revision of its own original) |

The database holds 327 replacement links, including revisions such as R1 replacing the original. 247 of the replaced directives are in this data; the others are older than 2006 or not about engines by title.

A bug found on the way: the first version showed no replacements at all before 2011, because older notices write "Affected ADs (b)" and not "(b) Affected ADs". Afterwards, notices whose summary announces a replacement but which had no link fell from 79 to 2 (2008-16-05 and 2010-07-01).
