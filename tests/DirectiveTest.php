<?php
declare(strict_types=1);
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
foreach (['Reader', 'Store'] as $f) require_once __DIR__ . "/../src/$f.php";

final class DirectiveTest extends TestCase
{
    private static function record(string $n, string $abstract = 'We are adopting a new airworthiness directive (AD).', string $title = 'Airworthiness Directives; Engine Alliance Turbofan Engines', array $more = []): array
    {
        return $more + ['title' => $title, 'document_number' => "doc-$n", 'publication_date' => substr($n, 0, 4) . '-06-01', 'abstract' => $abstract, 'docket_ids' => ['Docket No. FAA-2019-0048', "AD $n"], 'effective_on' => null, 'html_url' => 'https://example.org', 'action' => 'Final rule.'];
    }
    private static function store(array ...$records): Store { $s = new Store(':memory:'); $s->save(array_map(Reader::read(...), $records)); return $s; }

    public static function sentences(): array
    {
        return [
            ['We are superseding Airworthiness Directive (AD) 2018-11-16 for all engines.', ['2018-11-16']],
            ['The FAA is superseding AD 2024-19- 14, which applied to certain engines.', ['2024-19-14']],
            ['This AD supersedes AD 2010-01-02 and AD 2011-03-04R1.', ['2010-01-02', '2011-03-04R1']],
            ['We are adopting a new AD. AD 2010-01-02 remains in effect and is not changed.', []],
            ['We are superseding an existing AD. AD 98-24-05 required an inspection.', []],
            ['Call 800-24-1234 about superseding work.', []],
        ];
    }
    #[DataProvider('sentences')]
    public function testFindsOnlyReplacedDirectives(string $text, array $want): void { $this->assertSame($want, Reader::replaced($text)); }

    public function testReadsReplacementsFromTheLegalText(): void
    {
        $amend = "PART 39\nSec. 39.13 [Amended]\n2. The FAA amends Sec. 39.13 by removing Airworthiness Directive (AD) 2010-01-02,\nAmendment 39-16000 (75 FR 1), and adding the following new AD: 2012-03-04 Maker: Amendment 39-17000. (a) Effective Date This AD is effective May 1. (b) Affected ADs ";
        $this->assertSame(['2010-01-02'], Reader::legal($amend . 'This AD supersedes AD 2010-01-02. (c) Applicability All.'));
        $this->assertSame(['2010-01-02', '2011-05-51'], Reader::legal($amend . 'This AD supersedes emergency AD 2011-05-51. (c) Applicability All.'));
        $this->assertSame(['2010-01-02'], Reader::legal($amend . 'AD 2009-09-09 is affected by this AD. (c) Applicability All.'));
        $this->assertSame([], Reader::legal('Sec. 39.13 [Amended] 2. The FAA amends Sec. 39.13 by adding the following new AD: 2012-03-04 (a) Effective Date May 1. (b) Affected ADs None. (c) Applicability'));
        $this->assertNull(Reader::legal('A notice with no amendment in it.'));
    }

    public function testKeepsEnginesAndDropsAirplanes(): void
    {
        $this->assertNull(Reader::read(self::record('2020-01-01', title: 'Airworthiness Directives; The Boeing Company Airplanes')));
        $this->assertNull(Reader::read(self::record('2020-01-01', title: 'Special Conditions: Engine Controls')));
        $this->assertSame('Engine Alliance', Reader::read(self::record('2020-01-01'))['maker']);
    }

    public function testOneCompanyUnderSeveralNames(): void
    {
        $this->assertSame('Safran Helicopter Engines', Reader::maker('Turbomeca S.A. Turboshaft Engines'));
        $this->assertSame('Pratt & Whitney Canada', Reader::maker('Pratt & Whitney Canada Corp. Engines'));
        $this->assertSame('Pratt & Whitney', Reader::maker('Pratt & Whitney Division Turbofan Engines'));
    }

    public function testChainShowsWhichDirectiveStillApplies(): void
    {
        $s = self::store(self::record('2018-11-16'), self::record('2019-03-04', 'We are superseding AD 2018-11-16.'), self::record('2021-05-06', 'The FAA is superseding AD 2019-03-04.'), self::record('2020-01-01'));
        foreach (['2018-11-16', '2019-03-04', '2021-05-06'] as $n) {
            $c = $s->chain($n);
            $this->assertSame(['2018-11-16', '2019-03-04', '2021-05-06'], array_column($c, 'number'));
            $this->assertSame([0, 0, 1], array_column($c, 'current'));
        }
        $this->assertSame(2, $s->search(['status' => 'current'])['total']);
        $this->assertSame(['2019-03-04' => '2021-05-06', '2018-11-16' => '2019-03-04'], array_column($s->search(['status' => 'replaced'])['rows'], 'replaced_by', 'number'));
    }

    public function testSavingAgainChangesNothing(): void
    {
        $r = array_map(Reader::read(...), [self::record('2018-11-16'), self::record('2019-03-04', 'We are superseding AD 2018-11-16.')]);
        $s = new Store(':memory:');
        $this->assertSame(['added' => 2, 'changed' => 0], $s->save($r));
        $this->assertSame(['added' => 0, 'changed' => 0], $s->save($r));
        $this->assertSame(1, (int)$s->summary()['totals']['links']);
    }

    public function testACorrectionDoesNotReplaceTheFullNotice(): void
    {
        $s = self::store(self::record('2019-03-04', 'We are superseding AD 2018-11-16.'), self::record('2019-03-04', 'The FAA is correcting a typo.', more: ['action' => 'Final rule; correction.', 'document_number' => 'c-1']));
        $this->assertStringContainsString('superseding', $s->search([])['rows'][0]['summary']);
        // The other order gives the same answer.
        $s = self::store(self::record('2019-03-04', 'The FAA is correcting a typo.', more: ['action' => 'Final rule; correction.', 'document_number' => 'c-1']), self::record('2019-03-04', 'We are superseding AD 2018-11-16.'));
        $this->assertStringContainsString('superseding', $s->search([])['rows'][0]['summary']);
    }

    public function testSearchTreatsWildcardsAndQuotesAsText(): void
    {
        $s = self::store(self::record('2020-01-01', "Inspect 100% of blades; don't fly before."));
        $this->assertSame(1, $s->search(['q' => '100%'])['total']);
        $this->assertSame(0, $s->search(['q' => '1%0'])['total']);
        $this->assertSame(0, $s->search(['q' => "' OR 1=1 --"])['total']);
    }

    public function testTheLayoutUsedBefore2011IsReadToo(): void
    {
        $t = 'Sec. 39.13 [Amended] 0 2. The FAA amends Sec. 39.13 by removing Amendment 39-14431 (70 FR 76385, December 27, 2005), and by adding a new airworthiness directive, to read as follows: 2006-12-07 Lycoming Engines: Amendment 39-14632. Effective Date (a) This airworthiness directive (AD) becomes effective July 11, 2006. Affected ADs (b) This AD supersedes 2005-26-10, Amendment 39-14431. Applicability (c) This AD applies to';
        $this->assertSame(['2005-26-10'], Reader::legal($t));
        $this->assertSame([], Reader::legal(str_replace('This AD supersedes 2005-26-10, Amendment 39-14431.', 'None.', $t)));
    }

    public function testARevisionTakesThePlaceOfTheOneBefore(): void
    {
        $this->assertSame('2006-02-08', Reader::revises('2006-02-08R1'));
        $this->assertSame('2006-02-08R1', Reader::revises('2006-02-08R2'));
        $this->assertNull(Reader::revises('2006-02-08'));
    }

    public function testANewlyFoundReplacementIsSavedEvenIfNothingElseChanged(): void
    {
        $s = self::store(self::record('2020-01-01'));
        $again = Reader::read(self::record('2020-01-01'));
        $again['replaces'] = ['2018-01-02'];
        $this->assertSame(['added' => 0, 'changed' => 1], $s->save([$again]));
        $this->assertSame(1, (int)$s->summary()['totals']['links']);
    }
}
