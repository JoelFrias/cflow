<?php
/** Preferencias de cada persona (lib/prefs.php): qué se acepta y que se guardan por cuenta. */
require_once __DIR__ . '/DbTestCase.php';
require_once __DIR__ . '/../lib/prefs.php';

class PrefsTest extends DbTestCase
{
    public function testSavedPreferencesBelongToTheirAccountOnly(): void
    {
        $me = $this->makeUser();
        $this->assertSame([], prefs_get($this->pdo, $me));
        $prefs = prefs_close_note([], 'debit_card');
        prefs_save($this->pdo, $me, prefs_close_note($prefs, 'debit_card'));
        $this->assertSame(['closed' => ['debit_card']], prefs_get($this->pdo, $me), 'cerrar dos veces no repite');
        $this->assertSame([], prefs_get($this->pdo, $me + 999));
    }

    public function testTheDashboardLayoutKeepsOnlyKnownBlocks(): void
    {
        $saved = prefs_dashboard(['seen' => 1], json_encode(['order' => ['tip', 'consejo', 'balance', 'consejo', 7], 'hidden' => ['metas', '<x>']]));
        $this->assertSame(['order' => ['consejo', 'balance'], 'hidden' => ['metas']], $saved['dashboard']);
        $this->assertSame(1, $saved['seen'], 'lo demás no se toca');
    }

    public function testBadValuesAreRejected(): void
    {
        foreach ([
            fn() => prefs_close_note([], 'otro'),
            fn() => prefs_dashboard([], 'no es json'),
            fn() => prefs_dashboard([], json_encode(['order' => [str_repeat('x', 3000)]])),
            fn() => prefs_seen_news([], '-1', 3),
            fn() => prefs_seen_news([], ['1'], 3),
        ] as $i => $bad) {
            try { $bad(); $this->fail("caso $i aceptado"); } catch (ApiException) { $this->addToAssertionCount(1); }
        }
    }

    public function testSeenNewsNeverGoesBackNorPastTheLastOne(): void
    {
        $this->assertSame(3, prefs_seen_news([], '99', 3)['seen']);
        $this->assertSame(2, prefs_seen_news(['seen' => 2], '1', 3)['seen']);
    }

    /** Los bloques que se guardan son exactamente los que el Inicio marca con data-block. */
    public function testEveryDashboardBlockCanBeSaved(): void
    {
        $view = file_get_contents(__DIR__ . '/../views/modules/dashboard.php');
        preg_match_all('/data-block="([a-z]+)" data-label="[^"]+"/', $view, $m);
        $this->assertEqualsCanonicalizing(PREF_DASH_BLOCKS, $m[1]);
    }
}
