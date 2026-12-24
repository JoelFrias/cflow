<?php
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testMoneyInRoundsAndStripsCommas(): void
    {
        $this->assertSame(1234.57, money_in('1,234.567'));
        $this->assertSame(0.0, money_in('abc'));
        $this->assertSame(0.0, money_in(null));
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
