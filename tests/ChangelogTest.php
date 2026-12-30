<?php
/** Novedades (lib/changelog.php): bien escritas y mostradas solo a quien no las ha visto. */
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../lib/changelog.php';

class ChangelogTest extends TestCase
{
    public function testEntriesAreNumberedNewestFirstAndComplete(): void
    {
        $numbers = array_column(CHANGELOG, 'n');
        $sorted  = $numbers;
        rsort($sorted);
        $this->assertSame($sorted, $numbers, 'lo más nuevo va arriba');
        $this->assertSame(count($numbers), count(array_unique($numbers)), '«n» no se repite');
        $this->assertSame($numbers[0], changelog_latest());
        foreach (CHANGELOG as $e) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $e['date']);
            $this->assertNotSame('', trim($e['title']));
            $this->assertNotEmpty(array_intersect_key($e, CHANGELOG_KINDS), "la entrada {$e['n']} no cuenta nada");
            $this->assertSame([], array_diff(array_keys($e), ['n', 'date', 'title', ...array_keys(CHANGELOG_KINDS)]), 'clave mal escrita');
        }
    }

    public function testShowsOnlyWhatIsNewForThatPerson(): void
    {
        $log = [['n' => 3, 'date' => '2026-05-01'], ['n' => 2, 'date' => '2026-03-01'], ['n' => 1, 'date' => '2026-01-01']];
        $n   = fn(int $seen, string $created) => array_column(changelog_pending($seen, $created, $log), 'n');
        $this->assertSame([3, 2, 1], $n(0, '2025-12-01 10:00:00'));
        $this->assertSame([3], $n(2, '2025-12-01 10:00:00'));
        $this->assertSame([], $n(3, '2025-12-01 10:00:00'));
        $this->assertSame([3], $n(0, '2026-04-10 09:00:00'), 'lo anterior a crear la cuenta no es novedad');
        $this->assertSame([], $n(0, '2026-06-01 09:00:00'), 'una cuenta recién creada no ve nada');
    }

    public function testALongAbsenceDoesNotBecomeAWallOfText(): void
    {
        $log = array_map(fn(int $i) => ['n' => $i, 'date' => '2026-02-01'], range(12, 1));
        $this->assertCount(CHANGELOG_SHOWN, changelog_pending(0, '2026-01-01', $log));
    }
}
