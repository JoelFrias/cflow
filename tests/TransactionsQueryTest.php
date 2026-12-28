<?php
/** tx_list / tx_form_data (movidos desde ajax/transactions.php en E5): filtros, paginación, aislamiento por usuario. */
class TransactionsQueryTest extends DbTestCase
{
    private const INC = 1;    // categoría global de ingreso
    private const EXP = 5;    // categoría global de gasto

    /** Tres movimientos con fechas, montos y textos distintos. */
    private function seedThree(int $u, int $a): array
    {
        $x = $this->create($u, ['account_id' => $a, 'type' => 'income',  'category_id' => self::INC, 'amount' => '1000', 'date' => '2026-03-01', 'description' => 'Salario marzo']);
        $y = $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => self::EXP, 'amount' => '200',  'date' => '2026-03-10', 'description' => 'Supermercado']);
        $z = $this->create($u, ['account_id' => $a, 'type' => 'expense', 'category_id' => self::EXP, 'amount' => '50',   'date' => '2026-03-10', 'description' => 'Gasolina']);
        return [$x['id'], $y['id'], $z['id']];
    }

    public function testListIsNewestFirstAndOnlyTheUsersOwn(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 5000);
        [$x, $y, $z] = $this->seedThree($u, $a);
        $this->create($o, ['account_id' => $this->makeAccount($o, 'DOP', 100), 'type' => 'income', 'category_id' => self::INC, 'amount' => '9']);

        $r = tx_list($this->pdo, $u, []);
        $this->assertSame([$z, $y, $x], array_map(fn($t) => (int) $t['id'], $r['transactions']), 'fecha DESC y, a igual fecha, id DESC');
        $this->assertSame(3, $r['total_records']);
        $this->assertSame([1, 1, 10], [$r['total_pages'], $r['page'], $r['limit']]);
        $first = $r['transactions'][0];
        $this->assertSame('Gasolina', $first['description']);
        $this->assertArrayHasKey('account_name', $first);
        $this->assertArrayHasKey('category_name', $first);
        $this->assertArrayHasKey('symbol', $first);
    }

    public function testFilters(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 5000); $b = $this->makeAccount($u, 'DOP', 100);
        $this->seedThree($u, $a);
        $count = fn(array $q) => tx_list($this->pdo, $u, $q)['total_records'];

        $this->assertSame(2, $count(['filter_type' => 'expense']));
        $this->assertSame(1, $count(['filter_type' => 'income']));
        $this->assertSame(3, $count(['filter_type' => 'nope']), 'un tipo inválido se ignora, no filtra a cero');
        $this->assertSame(3, $count(['filter_account' => (string) $a]));
        $this->assertSame(0, $count(['filter_account' => (string) $b]));
        $this->assertSame(2, $count(['filter_category' => (string) self::EXP]));
        $this->assertSame(2, $count(['filter_min_amount' => '100']), 'monto mínimo en RD$: 1000 y 200');
        $this->assertSame(1, $count(['filter_min_amount' => '100', 'filter_max_amount' => '500']));
        $this->assertSame(2, $count(['filter_date_from' => '2026-03-10']));
        $this->assertSame(1, $count(['filter_date_to' => '2026-03-05']));
        $this->assertSame(1, $count(['filter_search' => 'Super']), 'busca en la descripción');
        $this->assertSame(3, $count(['filter_search' => 'acc-DOP']), 'busca en el nombre de la cuenta');
        $this->assertSame(0, $count(['filter_search' => 'zzz']));
        $this->assertSame(1, $count(['filter_search' => 'Supermercado', 'filter_type' => 'expense']), 'los filtros se combinan con AND');
        $this->assertSame(0, $count(['filter_search' => 'Supermercado', 'filter_type' => 'income']), 'AND: ninguna cumple ambos');
    }

    public function testPaginationClampsLimitAndPage(): void
    {
        $u = $this->makeUser(); $a = $this->makeAccount($u, 'DOP', 100000);
        for ($i = 0; $i < 12; $i++) $this->create($u, ['account_id' => $a, 'type' => 'income', 'category_id' => self::INC, 'amount' => '1', 'description' => "n$i"]);

        $p1 = tx_list($this->pdo, $u, ['limit' => '10']);
        $this->assertCount(10, $p1['transactions']);
        $this->assertSame([12, 2], [$p1['total_records'], $p1['total_pages']]);
        $p2 = tx_list($this->pdo, $u, ['limit' => '10', 'page' => '2']);
        $this->assertCount(2, $p2['transactions']);
        $this->assertSame(2, $p2['page']);
        $this->assertSame(10, tx_list($this->pdo, $u, ['limit' => '7'])['limit'], 'límite no permitido → 10');
        $this->assertSame(25, tx_list($this->pdo, $u, ['limit' => '25'])['limit']);
        $this->assertSame(1, tx_list($this->pdo, $u, ['page' => '-4'])['page'], 'página < 1 → 1');
        $this->assertSame([], tx_list($this->pdo, $u, ['page' => '9'])['transactions'], 'página fuera de rango: vacía');
    }

    public function testEmptyListHasOnePage(): void
    {
        $r = tx_list($this->pdo, $this->makeUser(), []);
        $this->assertSame([[], 0, 1], [$r['transactions'], $r['total_records'], $r['total_pages']]);
    }

    public function testInvalidDateFiltersAreRejectedWithTheSameMessages(): void
    {
        $u = $this->makeUser();
        foreach ([[['filter_date_from' => '2026-02-31'], 'fecha de inicio'], [['filter_date_to' => 'ayer'], 'fecha de fin'],
                  [['filter_date_from' => '2026-05-02', 'filter_date_to' => '2026-05-01'], 'no puede ser posterior']] as [$q, $msg]) {
            try { tx_list($this->pdo, $u, $q); $this->fail(json_encode($q)); }
            catch (ApiException $e) { $this->assertStringContainsString($msg, $e->getMessage()); }
        }
    }

    public function testTransfersExposeTheDestinationAccountName(): void
    {
        $u = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 500);
        $b = account_create($this->pdo, $u, 'Ahorros', 'bank', 'DOP', 0)['id'];
        $this->create($u, ['account_id' => $a, 'type' => 'transfer', 'category_id' => null, 'amount' => '100', 'transfer_to' => $b]);
        $t = tx_list($this->pdo, $u, ['filter_type' => 'transfer'])['transactions'][0];
        $this->assertSame('Ahorros', $t['transfer_to_account_name']);
        $this->assertSame((int) $b, (int) $t['transfer_to_account']);
    }

    public function testFormDataHasAccountsWithoutCardsCategoriesAndCurrencies(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $a = $this->makeAccount($u, 'DOP', 10);
        $this->makeAccount($o, 'DOP', 99);
        card_create($this->pdo, $u, 'Visa', 'credit_card', '1000', '50000');
        $mine = category_create($this->pdo, $u, 'Mi categoría', 'expense', null);
        category_create($this->pdo, $o, 'Ajena', 'expense', null);
        $off = category_create($this->pdo, $u, 'Apagada', 'income', null);
        $this->pdo->prepare('UPDATE categories SET is_active = 0 WHERE id = ?')->execute([$off['id']]);

        $d = tx_form_data($this->pdo, $u);
        $this->assertSame([$a], array_map(fn($x) => (int) $x['id'], $d['accounts']), 'sin tarjetas ni cuentas de otros');
        $this->assertSame('RD$', $d['accounts'][0]['symbol']);
        $exp = array_column($d['expense_categories'], 'name');
        $inc = array_column($d['income_categories'], 'name');
        $this->assertContains('Mi categoría', $exp);
        $this->assertNotContains('Ajena', $exp);
        $this->assertNotContains('Apagada', $inc, 'las desactivadas no se ofrecen');
        $this->assertNotContains('Mi categoría', $inc);
        foreach ($d['income_categories'] as $c) $this->assertSame('income', $c['type']);
        foreach ($d['expense_categories'] as $c) $this->assertSame('expense', $c['type']);
        $this->assertContains('USD', array_column($d['currencies'], 'code'));
        // las categorías del sistema marcadas is_adjustment=1 SÍ viajan: es la interfaz la que las oculta
        $adj = array_column(array_filter(array_merge($d['income_categories'], $d['expense_categories']), fn($c) => (int) $c['is_adjustment'] === 1), 'name');
        sort($adj);
        $this->assertSame(['Ajuste a favor', 'Ajuste en contra', 'Pago de deuda'], $adj);
    }
}
