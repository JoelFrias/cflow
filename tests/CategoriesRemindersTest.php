<?php
class CategoriesRemindersTest extends DbTestCase
{
    // ── Categorías ──
    public function testCreateCategoryAndParentRules(): void
    {
        $u = $this->makeUser();
        $c = category_create($this->pdo, $u, 'Mascotas', 'expense', null);
        $this->assertSame('Mascotas', $c['name']);
        $sub = category_create($this->pdo, $u, 'Veterinario', 'expense', (int) $c['id']);
        $this->assertSame('Mascotas', $sub['parent_name']);
        $sub2 = category_create($this->pdo, $u, 'Supermercado', 'expense', 5);       // padre global (Alimentación)
        $this->assertSame('Alimentación', $sub2['parent_name']);

        foreach ([
            ['x', 'income', (int) $c['id']],      // padre de otro tipo
            ['x', 'expense', 3],                  // padre de ajuste
            ['x', 'expense', 999999],             // padre inexistente
            ['Mascotas', 'expense', null],        // duplicado propio
            ['Alimentación', 'expense', null],    // duplicado de una del sistema
            ['', 'expense', null], [str_repeat('a', 101), 'expense', null], ['x', 'otro', null],
        ] as [$n, $t, $p]) {
            try { category_create($this->pdo, $u, $n, $t, $p); $this->fail("aceptó $n/$t/" . var_export($p, true)); }
            catch (ApiException $e) { $this->assertTrue(true); }
        }
    }

    public function testCannotUseAnotherUsersCategoryAsParent(): void
    {
        $a = $this->makeUser(); $b = $this->makeUser();
        $c = category_create($this->pdo, $a, 'Privada', 'expense', null);
        $this->expectException(ApiException::class);
        category_create($this->pdo, $b, 'Hija', 'expense', (int) $c['id']);
    }

    // ── Recordatorios ──
    public function testReminderValidation(): void
    {
        $u = $this->makeUser();
        foreach ([['', '2026-01-01', null], ['x', '2026-02-31', null], ['x', '2026-01-01', 'daily'], [str_repeat('a', 151), '2026-01-01', null]] as [$t, $d, $i]) {
            try { reminder_create($this->pdo, $u, $t, '', $d, $i); $this->fail("aceptó $t/$d/$i"); } catch (ApiException $e) { $this->assertTrue(true); }
        }
        $r = reminder_create($this->pdo, $u, 'Pagar luz', 'x', '2026-03-10', 'monthly');
        $this->assertSame(1, (int) $r['is_recurring']);
    }

    public function testCompletingRecurringCreatesNextOccurrenceAfterToday(): void
    {
        $u = $this->makeUser();
        $r = reminder_create($this->pdo, $u, 'Renta', '', '2026-01-31', 'monthly');
        $out = reminder_complete($this->pdo, $u, (int) $r['id'], '2026-03-05');     // se completó tarde
        $this->assertSame(1, (int) $out['completed']['completed']);
        $this->assertSame(0, (int) $out['completed']['is_recurring']);               // el histórico no se repite
        $this->assertSame('2026-03-31', $out['next']['reminder_date']);              // día ancla 31, primera fecha > hoy
        $this->assertSame(1, (int) $out['next']['is_recurring']);
        $this->assertSame(0, (int) $out['next']['completed']);
        $this->assertSame(2, (int) $this->pdo->query("SELECT COUNT(*) FROM reminders")->fetchColumn());
    }

    public function testCompletingOneTimeReminderAndGuards(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $r = reminder_create($this->pdo, $u, 'Cita', '', '2026-01-10', null);
        $out = reminder_complete($this->pdo, $u, (int) $r['id'], '2026-01-10');
        $this->assertNull($out['next']);
        foreach ([fn() => reminder_complete($this->pdo, $u, (int) $r['id']), fn() => reminder_complete($this->pdo, $o, (int) $r['id']), fn() => reminder_delete($this->pdo, $o, (int) $r['id'])] as $f) {
            try { $f(); $this->fail('operación no permitida'); } catch (ApiException $e) { $this->assertTrue(true); }
        }
        reminder_delete($this->pdo, $u, (int) $r['id']);
        $this->assertSame(0, (int) $this->pdo->query("SELECT COUNT(*) FROM reminders")->fetchColumn());
    }

    public function testRateLimitKeyIsShortenedForHugeUsernames(): void
    {
        $this->assertSame('login:user:abc', rl_key('login:user:abc'));
        $long = 'login:user:' . str_repeat('ñ', 400);
        $this->assertLessThanOrEqual(190, strlen(rl_key($long)));
        rl_hit($this->pdo, $long);                                                    // antes: "Data too long"
        $this->assertSame(0, rl_blocked($this->pdo, $long, 5, 60));
    }
}
