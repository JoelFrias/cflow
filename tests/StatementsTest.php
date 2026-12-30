<?php
/**
 * Estado de cuenta (lib/statements.php: datos, lib/statement_pdf.php: dibujo), movidos desde ajax/generate_statement.php en E5.
 * Que el PDF salga igual que antes se verificó byte a byte (streams descomprimidos) contra el código anterior;
 * aquí quedan las reglas de los saldos y una comprobación del contenido del documento.
 */
class StatementsTest extends DbTestCase
{
    private function born(int $account, string $date): void
    {
        $this->pdo->prepare("UPDATE accounts SET created_at = ? WHERE id = ?")->execute([$date . ' 10:00:00', $account]);
    }

    private function acct(int $id, int $uid): array
    {
        $a = statement_account($this->pdo, $uid, $id);
        $this->assertNotNull($a);
        return $a;
    }

    /** Cuenta A (RD$ 1000 al inicio) con movimientos en febrero y marzo de 2026, y B (RD$ 0) que recibe una transferencia. */
    private function scenario(): array
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 1000);
        $b = (int) account_create($this->pdo, $u, 'Caja', 'cash', 'DOP', 0)['id'];
        $this->born($a, '2026-01-15'); $this->born($b, '2026-01-15');
        $this->create($u, ['account_id' => $a, 'type' => 'income',  'category_id' => 1, 'amount' => '500', 'date' => '2026-02-10', 'description' => 'Salario']);
        $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => 5, 'amount' => '200', 'date' => '2026-03-05', 'description' => '']);
        $this->create($u, ['account_id' => $a, 'type' => 'transfer', 'category_id' => null, 'amount' => '300', 'date' => '2026-03-10', 'transfer_to' => $b, 'description' => '']);
        $this->create($u, ['account_id' => $a, 'type' => 'income',  'category_id' => 1, 'amount' => '50',  'date' => '2026-03-20', 'description' => 'Reembolso']);
        return [$u, $a, $b];
    }

    // ── statement_account ────────────────────────────────────────────────────────────────────────

    public function testAccountLookupIsScopedToTheUserAndRealAccounts(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 10);
        $card = (int) card_create($this->pdo, $u, 'Visa', 'credit_card', null, '1000')['id'];
        $off = $this->makeAccount($u, 'DOP', 10);
        $this->pdo->prepare("UPDATE accounts SET is_active = 0 WHERE id = ?")->execute([$off]);

        $r = statement_account($this->pdo, $u, $a);
        $this->assertSame(['RD$', 'Peso Dominicano'], [$r['symbol'], $r['currency_name']]);
        $this->assertNull(statement_account($this->pdo, $o, $a), 'cuenta de otro usuario');
        $this->assertNull(statement_account($this->pdo, $u, $off), 'cuenta desactivada');
        $this->assertNull(statement_account($this->pdo, $u, $card), 'las tarjetas no tienen moneda: no hay estado de cuenta');
        $this->assertNull(statement_account($this->pdo, $u, 999999999));
    }

    // ── statement_data ───────────────────────────────────────────────────────────────────────────

    public function testOpeningRunningAndClosingBalances(): void
    {
        [$u, $a] = $this->scenario();
        $d = statement_data($this->pdo, $this->acct($a, $u), 3, 2026);

        $this->assertFalse($d['before_creation']);
        $this->assertFalse($d['opening_month']);
        $this->assertSame(1500.0, $d['opening'], '1000 inicial + 500 de febrero');
        $this->assertSame(50.0, $d['total_credits']);
        $this->assertSame(500.0, $d['total_debits'], '200 de gasto + 300 de transferencia saliente');
        $this->assertSame(1050.0, $d['closing']);
        $this->assertSame($this->balance($a), $d['closing'], 'el cierre del último mes coincide con el saldo actual');
        $this->assertSame(['2026-03-05', '2026-03-10', '2026-03-20'], array_column($d['rows'], 'date'));
        $this->assertSame([1300.0, 1000.0, 1050.0], array_column($d['rows'], 'balance'));
        // (assertEquals: sin crédito/débito el valor es el entero 0 del código original; el PDF lo convierte a decimal)
        $this->assertEquals([0, 0, 50.0], array_column($d['rows'], 'credit'));
        $this->assertEquals([200.0, 300.0, 0], array_column($d['rows'], 'debit'));
        $this->assertSame(['2026-03-05' => 1300.0, '2026-03-10' => 1000.0, '2026-03-20' => 1050.0], $d['daily']);
        $this->assertSame(['2026-03-01', '2026-03-31'], [$d['date_from'], $d['date_to']]);
        $this->assertSame(['Marzo', 'Estado_acc_DOP_Marzo_2026.pdf', 'Efectivo'], [$d['month_name'], $d['filename'], $d['type_name']]);
    }

    public function testDescriptionsFallBackToCategoryOrTransferText(): void
    {
        [$u, $a, $b] = $this->scenario();
        $rows = statement_data($this->pdo, $this->acct($a, $u), 3, 2026)['rows'];
        $this->assertSame(['Alimentación', 'Transferencia a Caja', 'Reembolso'], array_column($rows, 'description'));
        $rowsB = statement_data($this->pdo, $this->acct($b, $u), 3, 2026);
        $this->assertSame(['Transferencia recibida'], array_column($rowsB['rows'], 'description'));
        $this->assertSame([300.0, 0.0, 300.0, 300.0], [$rowsB['rows'][0]['credit'], $rowsB['opening'], $rowsB['total_credits'], $rowsB['closing']], 'la cuenta destino la recibe como crédito');
    }

    public function testMonthsWithoutMovementsKeepTheBalance(): void
    {
        [$u, $a] = $this->scenario();
        $d = statement_data($this->pdo, $this->acct($a, $u), 7, 2026);
        $this->assertEquals([[], [], 1050.0, 1050.0, 0, 0], [$d['rows'], $d['daily'], $d['opening'], $d['closing'], $d['total_credits'], $d['total_debits']]);
        $feb = statement_data($this->pdo, $this->acct($a, $u), 2, 2026);
        $this->assertSame([1000.0, 1500.0], [$feb['opening'], $feb['closing']]);
    }

    public function testMonthBeforeCreationAndOpeningMonth(): void
    {
        [$u, $a] = $this->scenario();
        $this->born($a, '2026-03-15');
        $this->assertTrue(statement_data($this->pdo, $this->acct($a, $u), 2, 2026)['before_creation']);
        $this->assertTrue(statement_data($this->pdo, $this->acct($a, $u), 12, 2025)['before_creation']);
        $this->assertSame([], statement_data($this->pdo, $this->acct($a, $u), 2, 2026)['rows'], 'antes de crearse no se consulta nada');
        $open = statement_data($this->pdo, $this->acct($a, $u), 3, 2026);
        $this->assertFalse($open['before_creation']);
        $this->assertTrue($open['opening_month']);
        $this->assertFalse(statement_data($this->pdo, $this->acct($a, $u), 4, 2026)['opening_month']);
        $this->assertSame('2026-03-15', $open['created']);
    }

    public function testCrossCurrencyTransferCreditsTheDestinationAmount(): void
    {
        $u = $this->makeUser();
        $dop = $this->makeAccount($u, 'DOP', 5000); $usd = $this->makeAccount($u, 'USD', 0);
        $this->born($dop, '2026-01-01'); $this->born($usd, '2026-01-01');
        $this->create($u, ['account_id' => $dop, 'type' => 'transfer', 'category_id' => null, 'amount' => '3000', 'equivalent_amount' => '50', 'transfer_to' => $usd, 'date' => '2026-03-15']);

        $out = statement_data($this->pdo, $this->acct($dop, $u), 3, 2026);
        $in  = statement_data($this->pdo, $this->acct($usd, $u), 3, 2026);
        $this->assertSame([3000.0, 2000.0], [$out['total_debits'], $out['closing']]);
        $this->assertSame([50.0, 50.0, 'US$'], [$in['total_credits'], $in['closing'], $in['symbol']], 'el destino recibe el monto equivalente en su moneda');
    }

    public function testUnknownAccountTypeNameFallsBackToTheRawType(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 1);
        $acc = $this->acct($a, $u);
        $acc['type'] = 'otro_tipo';
        $this->assertSame('otro_tipo', statement_data($this->pdo, $acc, 3, 2026)['type_name']);
    }

    // ── statement_pdf ────────────────────────────────────────────────────────────────────────────

    /** Texto de todos los streams del PDF (FPDF los comprime con zlib). */
    private function pdfText(BankStatement $pdf): string
    {
        $raw = $pdf->Output('S');
        $this->assertStringStartsWith('%PDF-', $raw);
        // FPDF separa con «\n»: aceptar «\r\n» recortaba el último byte comprimido cuando valía 0x0D (fallaba según la hora)
        preg_match_all('/stream\n(.*?)\nendstream/s', $raw, $m);
        return implode("\n", array_map(fn($s) => (string) @gzuncompress($s), $m[1]));
    }

    public function testPdfContainsTheStatementFigures(): void
    {
        [$u, $a] = $this->scenario();
        $pdf = statement_pdf(statement_data($this->pdo, $this->acct($a, $u), 3, 2026));
        $text = $this->pdfText($pdf);
        $this->assertSame(1, $pdf->PageNo());
        foreach (['ESTADO DE CUENTA', 'RD$ 1,500.00', 'RD$ 1,050.00', 'Transferencia a Caja', 'Reembolso', '05/03/2026', 'Balance Inicial del Per' . chr(237) . 'odo', 'acc-DOP'] as $needle) {
            $this->assertStringContainsString($needle, $text, "el PDF debería contener «{$needle}»");
        }
        $this->assertStringNotContainsString('apertura', $text, 'marzo no es el mes de apertura');
    }

    public function testPdfOfTheOpeningMonthSaysSo(): void
    {
        [$u, $a] = $this->scenario();
        $this->born($a, '2026-03-02');
        $text = $this->pdfText(statement_pdf(statement_data($this->pdo, $this->acct($a, $u), 3, 2026)));
        $this->assertStringContainsString('Mes de apertura de la cuenta', $text);
    }

    public function testPdfBeforeCreationIsASinglePageNotice(): void
    {
        [$u, $a] = $this->scenario();
        $this->born($a, '2026-06-20');
        $pdf = statement_pdf(statement_data($this->pdo, $this->acct($a, $u), 3, 2026));
        $text = $this->pdfText($pdf);
        $this->assertSame(1, $pdf->PageNo());
        $this->assertStringContainsString('Sin datos para este per' . chr(237) . 'odo', $text);
        $this->assertStringContainsString('fue creada el Junio 20, 2026', $text);
        $this->assertStringNotContainsString('RESUMEN', $text);
    }

    public function testPdfOfAnEmptyMonthShowsTheEmptyNotice(): void
    {
        [$u, $a] = $this->scenario();
        $text = $this->pdfText(statement_pdf(statement_data($this->pdo, $this->acct($a, $u), 7, 2026)));
        $this->assertStringContainsString('No hay transacciones registradas en este per' . chr(237) . 'odo.', $text);
        $this->assertStringNotContainsString('BALANCE CIERRE', $text);
    }

    public function testLongStatementsBreakIntoPagesAndRepeatTheTableHeader(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 100000);
        $this->born($a, '2026-01-01');
        for ($i = 1; $i <= 70; $i++) {
            $this->create($u, ['account_id' => $a, 'type' => $i % 3 ? 'expense' : 'income', 'category_id' => $i % 3 ? 5 : 1, 'amount' => (string) $i,
                'date' => sprintf('2026-03-%02d', 1 + $i % 28), 'description' => "Mov $i " . str_repeat('x', $i % 9 === 0 ? 80 : 0)]);
        }
        $pdf = statement_pdf(statement_data($this->pdo, $this->acct($a, $u), 3, 2026));
        $text = $this->pdfText($pdf);
        $this->assertGreaterThanOrEqual(3, $pdf->PageNo());
        $this->assertGreaterThanOrEqual(3, substr_count($text, 'FECHA'), 'la cabecera de la tabla se repite en cada página');
        $this->assertStringContainsString('BALANCE CIERRE DE D', $text);
        // «Mov 9 » ocupa 6 caracteres: cortada a 55 quedan exactamente 49 «x»
        $this->assertStringContainsString(str_repeat('x', 49), $text);
        $this->assertStringNotContainsString(str_repeat('x', 50), $text, 'las descripciones se cortan a 55 caracteres');
        $this->assertStringContainsString('Pag. ' . $pdf->PageNo(), $text);
    }

    public function testNegativeBalancesAreDrawnInRed(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', -50);
        $this->born($a, '2026-01-01');
        $this->pdo->prepare("INSERT INTO transactions (user_id, account_id, category_id, type, amount, original_amount, original_currency, converted_amount_dop, date, description)
                             VALUES (?, ?, 1, 'income', 20, 20, 'DOP', 20, '2026-03-05', 'Pequeño')")->execute([$u, $a]);
        $text = $this->pdfText(statement_pdf(statement_data($this->pdo, $this->acct($a, $u), 3, 2026)));
        $this->assertStringContainsString('-50.00', $text);
        $this->assertStringContainsString('0.600 0.106 0.106 rg', $text, 'el color rojo (153,27,27) se aplica al saldo negativo');
    }

    public function testEncodingHelperTransliteratesAccents(): void
    {
        $this->assertSame("Caf\xe9 \xf1and\xfa", statement_enc('Café ñandú'));
        $this->assertSame('1,234,567.80', statement_amt(1234567.8));
        $this->assertSame('Marzo 5, 2026', statement_date('2026-03-05'));
        $this->assertSame('05/03/2026', statement_date_short('2026-03-05'));
        $this->assertSame('', statement_date(''));
    }
}
