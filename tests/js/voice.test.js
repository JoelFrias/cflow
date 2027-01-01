// tests/js/voice.test.js — lo que se dicta → movimientos propuestos (assets/js/voice-parser.js).
const test = require('node:test');
const assert = require('node:assert/strict');
const { parse } = require('../../assets/js/voice-parser.js');

const ctx = {
  today: '2026-12-30',   // miércoles
  accounts: [
    { id: 1, name: 'Efectivo', type: 'cash', currency_code: 'DOP' },
    { id: 2, name: 'Cuenta Popular', type: 'bank', currency_code: 'DOP' },
    { id: 3, name: 'Banreservas', type: 'bank', currency_code: 'DOP' },
  ],
  cards: [
    { id: 7, name: 'Visa Popular', type: 'credit_card' },
    { id: 8, name: 'Mastercard BHD', type: 'credit_card' },
  ],
  incomeCategories: [{ id: 20, name: 'Salario' }, { id: 21, name: 'Otros ingresos' }, { id: 22, name: 'Ajuste a favor', is_adjustment: 1 }],
  expenseCategories: [
    { id: 30, name: 'Alimentación' }, { id: 31, name: 'Transporte' }, { id: 32, name: 'Salud' }, { id: 33, name: 'Entretenimiento' },
    { id: 34, name: 'Vivienda' }, { id: 35, name: 'Pago de deuda' }, { id: 36, name: 'Otros gastos' },
  ],
};
const one = text => { const r = parse(text, ctx); assert.equal(r.length, 1, `${text} → ${JSON.stringify(r)}`); return r[0]; };
const has = (item, expected) => Object.entries(expected).forEach(([k, v]) => assert.equal(item[k], v, `${k} en ${JSON.stringify(item)}`));

test('gasto con tarjeta nombrada', () => {
  has(one('Gasté 500 en comida con la Visa Popular'), { kind: 'card', amount: 500, cardId: 7, currency: 'DOP', categoryId: 30, description: 'Comida', date: '2026-12-30' });
});

test('dos gastos: la fecha y el efectivo valen para ambos', () => {
  const r = parse('Ayer gasté 1,200 en gasolina y 300 en taxi, todo en efectivo', ctx);
  assert.equal(r.length, 2);
  has(r[0], { kind: 'expense', amount: 1200, accountId: 1, categoryId: 31, date: '2026-12-29', description: 'Gasolina' });
  has(r[1], { kind: 'expense', amount: 300, accountId: 1, categoryId: 31, date: '2026-12-29', description: 'Taxi' });
});

test('ingreso con montos en palabras', () => {
  has(one('Me pagaron veinticinco mil pesos de sueldo en la cuenta Popular'), { kind: 'income', amount: 25000, accountId: 2, categoryId: 20, description: 'Sueldo' });
  has(one('recibí 3 mil quinientos en efectivo'), { kind: 'income', amount: 3500, accountId: 1, categoryId: 21, categoryGuessed: true });
});

test('transferencias, retiros y depósitos', () => {
  has(one('Pasé dos mil quinientos de Banreservas a efectivo'), { kind: 'transfer', amount: 2500, accountId: 3, toAccountId: 1 });
  has(one('Retiré 3000 del Popular'), { kind: 'transfer', amount: 3000, accountId: 2, toAccountId: 1 });
  has(one('Deposité 1500 en Banreservas'), { kind: 'transfer', amount: 1500, accountId: 1, toAccountId: 3 });
});

test('una cantidad no es un monto', () => {
  has(one('Compré 12 huevos por 150 pesos en efectivo'), { amount: 150, description: '12 huevos', categoryId: 30, accountId: 1 });
  has(one('compré 2 panes de 50'), { amount: 50 });
});

test('pagar la tarjeta no es un gasto con la tarjeta', () => {
  has(one('Pagué 5000 de la tarjeta Visa'), { kind: 'card_payment', amount: 5000 });
  has(one('pagué la Visa Popular, 2000'), { kind: 'card_payment' });
  has(one('pagué 500 de gasolina con la tarjeta BHD'), { kind: 'card', cardId: 8, categoryId: 31 });
});

test('dólares, fechas y categorías habituales', () => {
  has(one('Pagué US$20 de Netflix con la mastercard'), { kind: 'card', cardId: 8, currency: 'USD', amount: 20, categoryId: 33, description: 'Netflix' });
  has(one('el 15 gasté quinientos en la farmacia'), { date: '2026-12-15', amount: 500, categoryId: 32, description: 'Farmacia' });
  has(one('el lunes pagué 12,000 de alquiler'), { date: '2026-12-28', amount: 12000, categoryId: 34 });
  has(one('hace tres días gasté 75 en el colmado'), { date: '2026-12-27', amount: 75 });
  has(one('el 3 de enero gasté 100'), { date: '2026-01-03', amount: 100 });
});

test('lo que falta queda vacío para completarlo', () => {
  has(one('gasté 500 en comida con la tarjeta'), { kind: 'card', cardId: null });
  has(one('gasté 500 en comida'), { accountId: null });
  const r = parse('gasté 500 en comida y compré ropa', ctx);
  assert.equal(r.length, 2);
  has(r[1], { amount: null, description: 'Ropa' });
});

test('varias acciones seguidas, con y sin conectores', () => {
  assert.deepEqual(parse('gasté 500 en taxi 300 en comida', ctx).map(i => i.amount), [500, 300]);
  assert.deepEqual(parse('gasté 500 en pan y queso', ctx).map(i => [i.amount, i.description]), [[500, 'Pan queso']]);
  assert.deepEqual(parse('Ayer gasté 200 en el colmado. Hoy 90 en el metro', ctx).map(i => i.date), ['2026-12-29', '2026-12-30']);
});

test('las órdenes al teléfono no entran en la descripción', () => {
  has(one('Anota 800 de gasolina con la visa'), { kind: 'card', description: 'Gasolina' });
  has(one('Ponme un gasto de 1500 en el supermercado'), { amount: 1500, description: 'Supermercado' });
});

test('el nombre de la cuenta vale separado, parecido o por su número', () => {
  const mine = { ...ctx, accounts: [ctx.accounts[0], { id: 5, name: 'Banreservas (1313)', type: 'bank', currency_code: 'DOP' }, ctx.accounts[1]] };
  for (const how of ['desde Ban Reservas', 'con van reservas', 'en el banco de reservas', 'desde Ban Reserva', 'con la 1313', 'desde ban reservas 1313', 'con reservas']) {
    const r = parse(`gasté 500 en comida ${how}`, mine);
    assert.equal(r.length, 1, how);
    assert.equal(r[0].accountId, 5, how);
    assert.equal(r[0].amount, 500, how);
    assert.equal(r[0].description, 'Comida', how);
  }
  has(parse('gasté 1313 pesos en comida', mine)[0], { amount: 1313, accountId: null });
});

test('dos cuentas del mismo banco: solo el número decide', () => {
  const two = { ...ctx, accounts: [{ id: 5, name: 'Banreservas (1313)', type: 'bank', currency_code: 'DOP' }, { id: 6, name: 'Banreservas (4545)', type: 'bank', currency_code: 'DOP' }] };
  has(parse('gasté 500 en comida con ban reservas', two)[0], { accountId: null });
  has(parse('gasté 500 en comida con ban reservas 4545', two)[0], { accountId: 6 });
});

test('la categoría más parecida a lo dicho', () => {
  const mine = { ...ctx, expenseCategories: [...ctx.expenseCategories, { id: 40, name: 'Gasolina y peajes' }, { id: 41, name: 'Supermercado' }, { id: 42, name: 'Mascotas' }] };
  const pick = text => parse(text, mine)[0].categoryId;
  assert.equal(pick('gasté 500 en gasolina'), 40);
  assert.equal(pick('gasté 500 en el super mercado'), 41);
  assert.equal(pick('gasté 500 de trasporte'), 31);
  assert.equal(pick('gasté 500 en la mascota'), 42);
  assert.equal(pick('ponme un gasto de 500 en el colmado'), 30);
});

test('nombres de cualquier tipo, como los escriba el dictado', () => {
  const heard = {
    'Scotiabank': ['scotia', 'escotia bank'], 'BHD León': ['be hache de', 'b h d'], 'Qik': ['kik', 'quik'],
    'Asociación Popular (APAP)': ['a pap'], 'Cuenta de Ahorro': ['ahorros'], 'Santa Cruz Nómina': ['la nómina', 'santacruz'],
    'Vimenca': ['bimensa'], 'Zelle': ['celle'], 'Caja Chica': ['cajachica'], '💰 Guardadito': ['guardadido'],
  };
  const accounts = Object.keys(heard).map((name, i) => ({ id: i + 1, name, type: 'bank', currency_code: 'DOP' }));
  const mine = { ...ctx, accounts, cards: [] };
  Object.values(heard).forEach((ways, i) => ways.forEach(way => assert.equal(parse(`gasté 500 en comida con ${way}`, mine)[0].accountId, i + 1, way)));

  for (const none of ['compré 500 en una caja de leche', 'me pagaron la nómina 20000', 'ahora gasté 100 en gas',
    'gasté 500 en la casa', 'compré 100 en el supermercado', 'pagué 600 del cable']) {
    assert.equal(parse(none, mine)[0].accountId, null, none);
  }
});

test('sin ningún movimiento no propone nada', () => {
  assert.deepEqual(parse('hola, probando el micrófono', ctx), []);
  assert.deepEqual(parse('', ctx), []);
});

test('la orden de categoría no entra en la descripción', () => {
  const said = 'Realicé un pago a Internet con un monto de 1500 pesos, pongo una categoría de servicios';
  const mine = { ...ctx, expenseCategories: [...ctx.expenseCategories, { id: 50, name: 'Servicios' }] };
  const r = parse(said, mine);
  assert.equal(r.length, 1, JSON.stringify(r));
  has(r[0], { kind: 'expense', amount: 1500, categoryId: 50, description: 'Pago de Internet', categoryMissing: null });
  has(one(said), { amount: 1500, description: 'Pago de Internet', categoryMissing: 'servicios', categoryGuessed: true });
  has(one('gasté 300 en un regalo, ponlo en la categoría salud'), { categoryId: 32, description: 'Regalo' });
  has(one('500 categoría transporte con la descripción viaje al pueblo'), { categoryId: 31, description: 'Viaje al pueblo' });
  has(one('hice un pago a Juan por un valor de 200'), { description: 'Pago a Juan', amount: 200 });
  has(one('me hicieron un pago de 3000'), { kind: 'income', amount: 3000, description: 'Pago' });
});

test('la descripción dictada termina donde se dice cómo se pagó', () => {
  has(one('Es un gasto de 100 pesos en comida pone descripción compra de comida familiar y lo gasté en efectivo'),
    { amount: 100, accountId: 1, categoryId: 30, description: 'Compra de comida familiar' });
  has(one('gasté 200 con la descripción pan y queso en efectivo'), { amount: 200, accountId: 1, description: 'Pan y queso' });
});

test('el impuesto de la DGII se marca solo cuando se pide', () => {
  has(one('gasté 500 en comida con el impuesto'), { addTax: true, description: 'Comida', categoryId: 30 });
  has(one('Pasé 1000 de Banreservas a efectivo y agrega el cobro de la DGII'), { kind: 'transfer', addTax: true, amount: 1000 });
  has(one('gasté 500 en comida sin impuesto'), { addTax: false, description: 'Comida' });
  has(one('pagué 2000 de impuestos'), { addTax: false, description: 'Impuestos' });
  assert.deepEqual(parse('gasté 500 en pan y 300 en taxi, todo con impuesto', ctx).map(i => i.addTax), [true, true]);
});
