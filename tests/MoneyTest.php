<?php
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testMoneyInRoundsAndStripsCommas(): void
    {
        $this->assertSame(1234.57, money_in('1,234.567'));
        $this->assertSame(1234.57, money_in(' 1,234.567 '));
        $this->assertSame(-5.0, money_in('-5'));
        $this->assertSame(1000.0, money_in('1e3'));
        $this->assertSame(12.0, money_in(12));
    }

    public function testMoneyInTreatsBlankAsZeroForOptionalFields(): void
    {
        $this->assertSame(0.0, money_in(null));
        $this->assertSame(0.0, money_in(''));
        $this->assertSame(0.0, money_in('   '));
    }

    /** Antes «abc» se convertía en 0 sin avisar (un «nuevo saldo» mal escrito dejaba la cuenta en cero). */
    public function testMoneyInRejectsGarbage(): void
    {
        foreach (['abc', 'NaN', 'INF', '0x10', '1;2', "1'; DROP TABLE users;--", '12abc', 'RD$ 5', [], [1], true, new stdClass()] as $bad) {
            try {
                money_in($bad);
                $this->fail('money_in debía rechazar ' . var_export($bad, true));
            } catch (Exception $e) {
                $this->assertStringContainsString('Monto', $e->getMessage());
            }
        }
    }

    public function testRateIn(): void
    {
        $this->assertSame(0.0, rate_in(null));
        $this->assertSame(0.0, rate_in(''));
        $this->assertSame(12.5, rate_in('12.5'));
        $this->assertSame(12.5, rate_in('12,5'), 'coma decimal');
        foreach (['abc', 'NaN', 'INF', '1e999', '0x1', [], true] as $bad) {
            try { rate_in($bad); $this->fail('rate_in debía rechazar ' . var_export($bad, true)); } catch (Exception $e) { $this->assertStringContainsString('tasa', mb_strtolower($e->getMessage())); }
        }
    }

    public function testInputBlank(): void
    {
        $this->assertTrue(input_blank(null));
        $this->assertTrue(input_blank(''));
        $this->assertTrue(input_blank("  \t"));
        $this->assertFalse(input_blank('0'));
        $this->assertFalse(input_blank(0));
        $this->assertFalse(input_blank('abc'));
    }

    public function testMoneyInRejectsHugeAndInfinite(): void
    {
        $this->expectException(Exception::class);
        money_in('1e15');
    }

    public function testThereAreNoExchangeRatesAnymore(): void
    {
        $this->assertFalse(function_exists('getExchangeRate'));
        $this->assertFalse(function_exists('convertAmount'));
        global $pdo;
        $cols = $pdo->query("SHOW COLUMNS FROM currencies")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertNotContains('exchange_rate_to_dop', $cols);
    }

    public function testCurrencySymbol(): void
    {
        $this->assertSame('US$', getCurrencySymbol('USD'));
        $this->assertSame('XXX', getCurrencySymbol('XXX'));
    }

    public function testValidDate(): void
    {
        $this->assertTrue(valid_date('2026-02-28'));
        $this->assertFalse(valid_date('2026-02-31'));
        $this->assertFalse(valid_date('28/02/2026'));
    }
}
