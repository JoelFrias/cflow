<?php
class CategoryRenameTest extends DbTestCase
{
    public function testOwnCategoryCanBeRenamed(): void
    {
        $u = $this->makeUser();
        $id = (int) category_create($this->pdo, $u, 'Cafe', 'expense', null)['id'];
        $this->assertSame('Café', category_rename($this->pdo, $u, $id, 'Café'));
        $this->assertSame('Café', $this->pdo->query("SELECT name FROM categories WHERE id = $id")->fetchColumn());
    }

    public function testSystemForeignAndDuplicatedNamesAreRejected(): void
    {
        $u = $this->makeUser(); $o = $this->makeUser();
        $mine   = (int) category_create($this->pdo, $u, 'Mascotas', 'expense', null)['id'];
        $theirs = (int) category_create($this->pdo, $o, 'Ajena', 'expense', null)['id'];
        foreach ([[5, 'Otra'], [$theirs, 'Otra'], [$mine, ''], [$mine, 'Transporte']] as [$id, $name]) {
            try { category_rename($this->pdo, $u, $id, $name); $this->fail("renombró {$id} a «{$name}»"); }
            catch (ApiException $e) { $this->addToAssertionCount(1); }
        }
    }
}
