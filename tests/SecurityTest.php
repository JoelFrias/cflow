<?php
final class SecurityTest extends DbTestCase
{
    public function testPasswordPolicy(): void
    {
        $this->assertNotNull(password_policy_error('corta1'));
        $this->assertNotNull(password_policy_error('soloLetrasLargas'));
        $this->assertNotNull(password_policy_error('1234567890'));
        $this->assertNull(password_policy_error('Abcdef123'));
    }

    public function testRateLimitBlocksAndClears(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(0, rl_blocked($this->pdo, 'k', 3, 60));
            rl_hit($this->pdo, 'k');
        }
        $this->assertGreaterThan(0, rl_blocked($this->pdo, 'k', 3, 60));
        $this->assertSame(0, rl_blocked($this->pdo, 'otro', 3, 60));
        rl_clear($this->pdo, 'k');
        $this->assertSame(0, rl_blocked($this->pdo, 'k', 3, 60));
    }

    public function testCategoryUsableOwnershipAndGlobals(): void
    {
        $a = $this->makeUser(); $b = $this->makeUser();
        $this->pdo->prepare("INSERT INTO categories (user_id, name, type) VALUES (?, 'mia', 'expense')")->execute([$a]);
        $mine = (int) $this->pdo->lastInsertId();

        $this->assertTrue(category_usable($this->pdo, $mine, $a));
        $this->assertFalse(category_usable($this->pdo, $mine, $b), 'categoría de otro usuario');
        $this->assertTrue(category_usable($this->pdo, 5, $b), 'global');
        $this->assertFalse(category_usable($this->pdo, 99999, $a), 'inexistente');
        $this->assertTrue(category_usable($this->pdo, null, $a));
    }
}
