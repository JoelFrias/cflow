-- Se eliminan las tasas de cambio: en operaciones con USD el usuario indica el equivalente en RD$.
-- Antes de borrar la columna, se completa el monto destino de transferencias antiguas entre monedas
-- distintas con la última tasa conocida (única forma de conservar el efecto ya aplicado a los saldos).
UPDATE transactions t
  JOIN accounts s   ON s.id = t.account_id
  JOIN accounts d   ON d.id = t.transfer_to_account
  JOIN currencies cs ON cs.code = s.currency_code
  JOIN currencies cd ON cd.code = d.currency_code
   SET t.dest_amount = ROUND(t.amount * cs.exchange_rate_to_dop / cd.exchange_rate_to_dop, 2)
 WHERE t.type = 'transfer' AND t.dest_amount IS NULL;

ALTER TABLE transactions DROP COLUMN exchange_rate_used;
ALTER TABLE currencies DROP COLUMN exchange_rate_to_dop;
