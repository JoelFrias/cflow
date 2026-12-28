// tests/e2e/seed.js — Conjunto de datos FIJO que comparten golden.js y shots.js (fechas fijas, montos redondos).
// `call(nombre, url, params)` registra la respuesta de cada escritura (golden.js) o simplemente la ejecuta (shots.js).
const { api } = require('./lib');

const FAR = '2030-01-01';                       // vencimientos lejanos → no dependen de la fecha de hoy
const D = { a: '2026-03-10', b: '2026-03-12', c: '2026-03-15', d: '2026-03-20', e: '2026-07-05', f: '2026-07-06', g: '2026-07-07', h: '2026-12-20', i: '2026-12-21' };
const RANGE = { period: 'custom', date_from: '2026-01-01', date_to: '2026-12-31' };

async function seed(page, call) {
  const acc = async (name, type, cur, ini) => (await call('w:create_account ' + name, 'ajax/accounts.php', { action: 'create_account', name, type, currency_code: cur, initial_balance: ini }));
  await acc('Banco', 'bank', 'DOP', '10000'); await acc('Caja', 'cash', 'DOP', '0'); await acc('Dólares', 'bank', 'USD', '200');
  const accounts = (await api(page, 'ajax/accounts.php', { action: 'get_accounts' })).accounts;
  const A = n => accounts.find(a => a.name === n).id;
  const form = await api(page, 'ajax/transactions.php', { action: 'get_form_data' });
  const sal = form.income_categories.find(c => c.name === 'Salario').id, ali = form.expense_categories.find(c => c.name === 'Alimentación').id, tra = form.expense_categories.find(c => c.name === 'Transporte').id;
  const tx = (name, p) => call('w:add_transaction ' + name, 'ajax/transactions.php', { action: 'add_transaction', ...p });
  await tx('salario', { account_id: A('Banco'), category_id: sal, type: 'income', amount: '5000', date: D.a, description: 'Salario marzo' });
  await tx('comida', { account_id: A('Banco'), category_id: ali, type: 'expense', amount: '1200', date: D.b, description: 'Supermercado' });
  await tx('transporte', { account_id: A('Banco'), category_id: tra, type: 'expense', amount: '300', date: D.e, description: 'Gasolina' });
  await tx('transferencia', { account_id: A('Banco'), type: 'transfer', transfer_to: A('Caja'), amount: '500', date: D.f, description: 'A la caja' });
  await tx('gasto usd', { account_id: A('Dólares'), category_id: ali, type: 'expense', amount: '20', date: D.g, description: 'Compra en dólares', equivalent_amount: '1200' });
  await tx('ingreso', { account_id: A('Banco'), category_id: sal, type: 'income', amount: '800', date: D.h, description: 'Extra' });
  await tx('error saldo', { account_id: A('Caja'), category_id: ali, type: 'expense', amount: '999999', date: D.h });
  await call('w:add_category', 'ajax/categories.php', { action: 'add_category', name: 'Cat Golden', type: 'expense' });

  await call('w:create_card Visa', 'ajax/cards.php', { action: 'create_card', name: 'Visa', type: 'credit_card', credit_limit_usd: '1000', credit_limit_dop: '70000', initial_usd: '10', initial_dop: '500' });
  const visa = (await api(page, 'ajax/cards.php', { action: 'get_cards' })).cards.find(c => c.name === 'Visa').id;
  await call('w:add_card_expense', 'ajax/cards.php', { action: 'add_card_expense', card_id: visa, currency: 'DOP', amount: '300', category_id: ali, date: D.c, description: 'Cena' });
  await call('w:add_card_credit', 'ajax/cards.php', { action: 'add_card_credit', card_id: visa, currency: 'DOP', amount: '50', category_id: sal, date: D.c, description: 'Devolución' });
  await call('w:pay_card', 'ajax/cards.php', { action: 'pay_card', card_id: visa, account_id: A('Banco'), pay_dop: '200', pay_usd: '0', payment_date: D.d });
  await call('w:adjust_account', 'ajax/adjustments.php', { action: 'adjust_account', account_id: A('Banco'), new_balance: '12000', date: D.i, note: 'Ajuste golden' });
  await call('w:adjust_card', 'ajax/adjustments.php', { action: 'adjust_card', card_id: visa, currency: 'USD', new_debt: '25', date: D.i, note: 'Ajuste tarjeta' });

  const debt = await call('w:add_debt', 'ajax/debts.php', { action: 'add_debt', creditor: 'Préstamo', total_amount: '1000', interest_rate: '0', due_date: FAR });
  await call('w:pay_debt', 'ajax/debts.php', { action: 'pay_debt', debt_id: debt.debt_id, account_id: A('Banco'), amount: '300', payment_date: D.d });
  const goal = await call('w:add_goal', 'ajax/goals.php', { action: 'add_goal', name: 'Meta', target_amount: '1000', deadline: FAR });
  const goalId = (await api(page, 'ajax/goals.php', { action: 'get_goals' })).goals.find(g => g.name === 'Meta').id;
  await call('w:add_contribution', 'ajax/goals.php', { action: 'add_contribution', goal_id: goalId, account_id: A('Banco'), amount: '200', contribution_date: D.d });
  await call('w:budget set', 'ajax/budgets.php', { action: 'set', category_id: ali, amount: '500' });
  await call('w:recurring create', 'ajax/recurring.php', { action: 'create', account_id: A('Banco'), category_id: tra, type: 'expense', amount: '10', frequency: 'monthly', start_date: FAR, description: 'Suscripción' });
  await call('w:reminder add', 'ajax/reminders.php', { action: 'add', title: 'Recordatorio', description: 'golden', reminder_date: FAR });

  return { A, visa, goalId, debt, ali, tra, sal };
}

module.exports = { seed, FAR, D, RANGE };
