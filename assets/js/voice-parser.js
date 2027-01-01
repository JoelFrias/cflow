// assets/js/voice-parser.js — Convierte una nota dictada en movimientos propuestos. Sin IA ni servicios externos: son
// reglas para el español (RD). Aquí no se guarda nada: la persona revisa y confirma (assets/js/voice-modal.js).
(function (root) {
    'use strict';

    const norm = s => s.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
    const words = list => new Set(list.split(' '));

    const UNITS = { un: 1, uno: 1, una: 1, dos: 2, tres: 3, cuatro: 4, cinco: 5, seis: 6, siete: 7, ocho: 8, nueve: 9,
        diez: 10, once: 11, doce: 12, trece: 13, catorce: 14, quince: 15, dieciseis: 16, diecisiete: 17, dieciocho: 18,
        diecinueve: 19, veinte: 20, veintiun: 21, veintiuno: 21, veintiuna: 21, veintidos: 22, veintitres: 23,
        veinticuatro: 24, veinticinco: 25, veintiseis: 26, veintisiete: 27, veintiocho: 28, veintinueve: 29 };
    const TENS = { treinta: 30, cuarenta: 40, cincuenta: 50, sesenta: 60, setenta: 70, ochenta: 80, noventa: 90 };
    const HUNDREDS = { cien: 100, ciento: 100, doscientos: 200, trescientos: 300, cuatrocientos: 400, quinientos: 500,
        seiscientos: 600, setecientos: 700, ochocientos: 800, novecientos: 900, doscientas: 200, trescientas: 300,
        cuatrocientas: 400, quinientas: 500, seiscientas: 600, setecientas: 700, ochocientas: 800, novecientas: 900 };

    const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    const WEEKDAYS = ['domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];

    const SEPARATORS = words('y e luego despues tambien ademas');
    const VERBS = words('gaste gasto pague pago compre di costo costaron fueron recibi cobre ingresaron ingreso entro entraron '
        + 'gane transferi transferir pase movi retire saque deposite pagaron depositaron transfirieron dieron dio enviaron envio '
        + 'mandaron mando cobraron cobro devolvieron vendi abone salde realice hice efectue');
    // Palabras que no aportan a la descripción, y las que se recortan de sus bordes
    const FILLERS = words('me le peso pesos dolar dolares dominicanos usd dop total todo tambien ademas luego despues usando '
        + 'anota anotame anotar apunta apuntame apuntar registra registrame registrar agrega agregame agregar pon ponme poner quiero');
    const EDGES = words('en de del por para con la el los las un una unos unas a al y e que lo fue desde hacia mi su');
    const GENERIC = words('cuenta tarjeta de del la el mi las los credito debito banco ahorro ahorros corriente nomina y en');
    const PAY_CONTEXT = words('con desde de del en a al hacia para cuenta tarjeta usando');

    // Palabra dicha → nombres de categoría que suelen corresponderle
    const HINTS = [
        ['comida almuerzo cena desayuno merienda supermercado super colmado restaurante pizza cafe pan queso huevos arroz carne pollo frutas vegetales refresco jugo',
            'alimentacion comida supermercado restaurante colmado'],
        ['gasolina combustible gas gasoil taxi uber indrive didi pasaje guagua metro peaje parqueo mecanico carro vehiculo moto aceite gomas',
            'transporte gasolina combustible vehiculo'],
        ['alquiler renta hipoteca casa apartamento muebles', 'vivienda alquiler hogar casa'],
        ['luz agua internet telefono cable electricidad recarga celular basura', 'servicios vivienda'],
        ['medicina medicamento medicamentos farmacia medico doctor consulta dentista clinica hospital', 'salud farmacia medic'],
        ['colegio universidad curso libro libros escuela matricula clases', 'educacion'],
        ['cine netflix spotify juego juegos fiesta bar cerveza salida concierto viaje hotel', 'entretenimiento ocio diversion'],
        ['sueldo salario quincena nomina', 'salario sueldo nomina'],
        ['impuesto impuestos dgii', 'impuesto'],
    ].map(([said, names]) => ({ said: words(said), names: names.split(' ') }));

    function tokenize(text) {
        const found = String(text).normalize('NFC').match(/(?:RD|US)\$|\$|\d+(?:[.,]\d+)*|\p{L}+|[.,;:!?\n]/giu) || [];
        return found.map(raw => ({ raw, n: norm(raw) }));
    }

    function digits(s) {
        if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) return Number(s.replace(/,/g, ''));
        if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(s)) return Number(s.replace(/\./g, '').replace(',', '.'));
        return Number(s.replace(',', '.'));
    }

    // ── Cuentas y tarjetas nombradas ────────────────────────────────────────
    const LETTERS = { b: 'be', c: 'ce', d: 'de', f: 'efe', g: 'ge', h: 'hache', j: 'jota', k: 'ka', l: 'ele', m: 'eme', n: 'ene',
        p: 'pe', q: 'cu', r: 'erre', s: 'ese', t: 'te', v: 'uve', w: 'doble', x: 'equis', y: 'ye', z: 'zeta' };

    function aliases(entity) {
        const full = tokenize(entity.name).map(t => t.n);
        const core = full.filter(w => !GENERIC.has(w));
        const out = [{ words: full, score: 3 }];
        if (core.length && core.length < full.length) out.push({ words: core, score: 2 });
        if (core.length > 1) core.filter(w => w.length > 2).forEach(w => out.push({ words: [w], score: 1 }));
        if (!core.length) {                                             // «Cuenta de Ahorro» se dice «ahorro»
            const rest = full.filter(w => !/^(cuenta|tarjeta|de|del|la|el|mi|las|los|y|en)$/.test(w));
            if (rest.length) out.push({ words: rest, score: 2 });
        }
        full.filter(w => /^(ahorros?|nomina|corriente)$/.test(w)).forEach(w => out.push({ words: [w], score: 1, generic: true }));
        core.filter(w => /^[b-df-hj-np-tv-z]{2,5}$/.test(w))                // siglas deletreadas: «be hache de»
            .forEach(w => out.push({ words: [...w].map(c => LETTERS[c]), score: 1 }));
        return out;
    }

    /** Letras que hay que cambiar, quitar o poner para pasar de una palabra a otra. */
    function distance(a, b) {
        let row = Array.from({ length: b.length + 1 }, (_, i) => i);
        for (let i = 1; i <= a.length; i++) {
            const next = [i];
            for (let j = 1; j <= b.length; j++) next[j] = Math.min(row[j] + 1, next[j - 1] + 1, row[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
            row = next;
        }
        return row[b.length];
    }

    /** Cómo suena en español: «celle» y «zelle», «bimenca» y «vimenca», «quik» y «qik», «escotia» y «scotia». */
    const sound = w => w.replace(/^es(?=[^aeiou])/, 's').replace(/qu(?=[ei])/g, 'k').replace(/c(?=[ei])/g, 's')
        .replace(/c(?!h)|q/g, 'k').replace(/ku(?=[ei])/g, 'k').replace(/g(?=[ei])/g, 'j').replace(/(?<!c)h/g, '')
        .replace(/z/g, 's').replace(/v/g, 'b').replace(/ll/g, 'y').replace(/(.)\1+/g, '$1');
    const bare = w => w.replace(/^(banko|bank|ban)|bank$/g, '');                   // «scotia» es «Scotiabank»

    /** Parecido de lo oído con un nombre, ambos sin espacios: 1 igual, 0.8 suena igual, 0.5 casi igual, 0 distinto. */
    function likeness(heard, name) {
        if (heard === name) return 1;                                               // también «ban reservas»
        if (/\d/.test(heard + name)) return 0;                                      // los números, exactos
        const a = sound(heard), b = sound(name);
        if (a === b && a.length >= 3 || heard === name + 's' || name === heard + 's') return 0.8;
        const max = name.length >= 9 ? 2 : name.length >= 5 ? 1 : 0;
        if (max && distance(a, b) <= max) return 0.5;
        return bare(a) === bare(b) && bare(a).length >= 5 ? 0.5 : 0;               // «banco de reservas»
    }

    const PUNCTUATION = /^([.,;:!?\n]|\$)$/;
    const isPlain = t => !VERBS.has(t.n) && !EDGES.has(t.n) && !FILLERS.has(t.n) && !PAY_CONTEXT.has(t.n);

    function markEntities(tokens, entities) {
        const found = [];
        entities.forEach(e => aliases(e).forEach(a => {
            const name = a.words.join('');
            const longest = Math.max(a.words.length + 1, name.length <= 5 ? name.length : 0);     // «b h d», «a pap»
            for (let i = 0; i < tokens.length; i++) {
                for (let len = 1; len <= longest && i + len <= tokens.length; len++) {
                    const part = tokens.slice(i, i + len);
                    if (part.some(t => PUNCTUATION.test(t.n))) break;
                    const heard = part.map(t => t.n).join('');
                    // lo aproximado nunca empieza ni termina en «en», «con», un verbo…
                    if (heard !== name && !(isPlain(part[0]) && isPlain(part[len - 1]))) continue;
                    const like = likeness(heard, name);
                    if (like) found.push({ e, start: i, len, like, score: a.score, generic: a.generic, digits: /^\d+$/.test(name) });
                }
            }
        }));
        found.sort((a, b) => b.like - a.like || b.len - a.len || b.score - a.score || a.start - b.start);

        found.forEach(m => {
            if (tokens.slice(m.start, m.start + m.len).some(t => t.ent)) return;
            const before = tokens.slice(Math.max(0, m.start - 3), m.start).map(t => t.n);
            if (m.digits) {                        // «la 1313» es la cuenta; «de 1313 pesos», un monto
                if (!before.slice(-2).some(w => /^(la|cuenta|tarjeta|terminada|numero)$/.test(w))) return;
                if (/^(peso|pesos|dolar|dolares)$/.test(tokens[m.start + m.len]?.n ?? '')) return;
            } else if (m.generic) {
                if (!before.some(w => /^(cuenta|con|desde|en)$/.test(w))) return;          // «con la nómina», no «la nómina»
            } else if (m.score < 3 || m.like < 1) {                                       // solo como medio de pago
                if (/^(un|una|unos|unas)$/.test(before.at(-1) ?? '')) return;             // «en una caja de leche»
                if (!before.some(w => PAY_CONTEXT.has(w))) return;
            }
            let same = found.filter(o => o.start === m.start && o.len === m.len && o.like === m.like);
            const context = before.concat(tokens.slice(m.start, m.start + m.len).map(t => t.n));
            const wanted = context.some(w => /^(tarjeta|visa|mastercard|amex)$/.test(w)) ? 'card' : context.includes('cuenta') ? 'account' : null;
            if (wanted && same.some(o => o.e.group === wanted)) same = same.filter(o => o.e.group === wanted);
            const best = Math.max(...same.map(o => o.score));
            same = same.filter(o => o.score === best);
            const ids = [...new Set(same.map(o => o.e.group + ':' + o.e.id))];
            const ref = ids.length === 1 ? same[0].e : { group: same[0].e.group, id: null };   // empate: que elija la persona
            const mark = { ref, start: m.start };
            for (let k = m.start; k < m.start + m.len; k++) tokens[k].ent = mark;
        });
    }

    // ── Números escritos con palabras («dos mil quinientos», «20 mil») ──────
    function readNumber(tokens, i) {
        let total = 0, current = 0, j = i, fromDigits = false;
        while (j < tokens.length && !tokens[j].ent) {
            const n = tokens[j].n;
            const afterThousands = total > 0 && current === 0;
            if (/^\d/.test(n) && (j === i || afterThousands && digits(n) < 1000)) { current = digits(n); fromDigits = true; }
            else if (n === 'mil' && current < 1000) { total += (current || 1) * 1000; current = 0; fromDigits = false; }
            else if ((n === 'millon' || n === 'millones') && j > i) { total = (total + current || 1) * 1e6; current = 0; fromDigits = false; }
            else if (fromDigits) break;
            else if (n in HUNDREDS && current === 0) current = HUNDREDS[n];
            else if (n in TENS && current % 100 === 0) {
                current += TENS[n];
                if (tokens[j + 1]?.n === 'y' && UNITS[tokens[j + 2]?.n] < 10) { current += UNITS[tokens[j + 2].n]; j += 2; }
            }
            else if (n in UNITS && current % 100 === 0) current += UNITS[n];
            else break;
            j++;
        }
        return { value: total + current, end: j };
    }

    function joinNumbers(tokens) {
        const out = [];
        for (let i = 0; i < tokens.length;) {
            const t = tokens[i];
            const { value, end } = t.ent ? { value: 0, end: i } : readNumber(tokens, i);
            // «un» / «una» sueltos son artículos, salvo delante de una moneda («un dólar»)
            const article = end === i + 1 && /^(un|una|uno)$/.test(t.n) && !/^(peso|dolar)$/.test(tokens[i + 1]?.n ?? '');
            if (end > i && !article) {
                out.push({ raw: tokens.slice(i, end).map(x => x.raw).join(' '), n: '#', num: value });
                i = end;
            } else { out.push(t); i++; }
        }
        // «500 con 50 centavos»
        for (let i = 0; i + 3 < out.length; i++) {
            if (out[i].n === '#' && out[i + 1].n === 'con' && out[i + 2].num < 100 && out[i + 3].n === 'centavos') {
                out[i].num += out[i + 2].num / 100;
                out.splice(i + 1, 3);
            }
        }
        out.forEach((t, i) => {
            if (t.n !== '#') return;
            const prev = out[i - 1]?.n ?? '', next = out[i + 1]?.n ?? '';
            if (prev === 'us$' || /^(dolar|dolares|usd)$/.test(next)) t.cur = 'USD';
            else if (prev === 'rd$' || /^(peso|pesos|dop)$/.test(next)) t.cur = 'DOP';
            t.marked = !!t.cur || prev === '$';
        });
        return out;
    }

    // ── Fechas («ayer», «el lunes», «el 15 de marzo») ───────────────────────
    function markDates(tokens, today) {
        const [y, m, d] = today.split('-').map(Number);
        const base = new Date(y, m - 1, d);
        const iso = date => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
        const ago = days => iso(new Date(y, m - 1, d - days));
        const n = i => tokens[i]?.n ?? '';
        const set = (from, to, date) => {
            for (let k = from; k <= to; k++) { tokens[k].used = true; tokens[k].date = date; }
        };

        tokens.forEach((t, i) => {
            if (t.used || t.ent) return;
            if (t.n === 'hoy') set(i, i, today);
            else if (t.n === 'anteayer' || t.n === 'antier') set(i, i, ago(2));
            else if (t.n === 'antes' && n(i + 1) === 'de' && n(i + 2) === 'ayer') set(i, i + 2, ago(2));
            else if (t.n === 'ayer' || t.n === 'anoche') set(i, i, ago(1));
            else if (t.n === 'hace') {
                const count = tokens[i + 1]?.num ?? (/^(un|una)$/.test(n(i + 1)) ? 1 : 0);
                if (count && /^dias?$/.test(n(i + 2))) set(i, i + 2, ago(count));
                else if (count && /^semanas?$/.test(n(i + 2))) set(i, i + 2, ago(7 * count));
            }
            else if (t.n === 'semana' && n(i - 1) === 'la' && n(i + 1) === 'pasada') set(i - 1, i + 1, ago(7));
            else if (WEEKDAYS.includes(t.n) && n(i - 1) === 'el') {
                set(i - 1, n(i + 1) === 'pasado' ? i + 1 : i, ago((base.getDay() - WEEKDAYS.indexOf(t.n) + 7) % 7 || 7));
            }
            else {
                const day = t.n === 'primero' ? 1 : t.num;
                if (!Number.isInteger(day) || day < 1 || day > 31 || t.marked) return;
                const month = n(i + 1) === 'de' ? MONTHS.indexOf(n(i + 2) === 'setiembre' ? 'septiembre' : n(i + 2)) : -1;
                const start = n(i - 1) === 'el' ? i - 1 : n(i - 1) === 'dia' && n(i - 2) === 'el' ? i - 2 : i;
                if (month >= 0) {
                    const year = tokens[i + 4]?.num > 2000 && n(i + 3) === 'de' ? tokens[i + 4].num : 0;
                    let when = new Date(year || y, month, day);
                    if (!year && when > base) when = new Date(y - 1, month, day);
                    set(start, i + (year ? 4 : 2), iso(when));
                } else if (start < i && !/^(peso|pesos|dolar|dolares|por)$/.test(n(i + 1))) {
                    set(start, i, iso(new Date(y, day > d ? m - 2 : m - 1, day)));
                }
            }
        });
    }

    // ── Órdenes y muletillas: se entienden, pero no son parte de la descripción ──
    const TAX_ASK = words('con mas sin agrega agregale agregar agregando anade anadele suma sumale incluye incluyendo aplica aplicale ponle cobra cobrale cobro');
    const TAX_LINK = words('y el la un de del cobro impuesto impuestos no me le');
    const CATEGORY_ASK = words('pon pone pongo ponga ponlo ponle ponme poner agrega agregalo asigna asignale usa coloca colocalo mete metelo '
        + 'en a con como la el una un de y que sea va');
    const AMOUNT_NOUN = /^(monto|valor|cantidad|suma|total)$/;
    const SERVICES = words('internet luz agua telefono cable electricidad celular basura gas alquiler renta seguro');

    /** Estas palabras ya se atendieron: no cuentan como descripción, monto ni separador. */
    function consume(tokens, from, to) {
        for (let k = from; k <= to; k++) { tokens[k].used = true; tokens[k].meta = true; }
    }

    /** «con el impuesto», «más el cobro de la DGII», «sin impuesto». «Pagué 500 de impuestos» sigue siendo un gasto. */
    function markTax(tokens) {
        const n = i => tokens[i]?.n ?? '';
        tokens.forEach((t, i) => {
            if (t.used || t.ent || !/^(impuestos?|dgii)$/.test(t.n)) return;
            let from = i, asked = false;
            while (from > 0 && !tokens[from - 1].used && !tokens[from - 1].ent && (TAX_ASK.has(n(from - 1)) || TAX_LINK.has(n(from - 1)))) {
                from--;
                if (TAX_ASK.has(n(from))) asked = true;
            }
            if (!asked) return;
            let to = i;
            if (/^del?$/.test(n(to + 1))) {
                const at = n(to + 2) === 'la' ? to + 3 : to + 2;
                if (n(at) === 'dgii') to = at;
            }
            const no = tokens.slice(from, i).some(x => x.n === 'sin' || x.n === 'no');
            const all = /^todos?$/.test(n(from - 1));
            consume(tokens, all ? from - 1 : from, to);
            tokens[from].tax = { add: !no, all };
        });
    }

    /** «ponlo en la categoría de servicios»: guarda lo pedido aunque no exista una categoría así. */
    function markCategory(tokens, categories) {
        const n = i => tokens[i]?.n ?? '';
        const names = categories.map(c => tokenize(c.name).map(t => t.n));
        tokens.forEach((t, i) => {
            if (t.used || t.ent || t.n !== 'categoria') return;
            let from = i;
            while (from > 0 && !tokens[from - 1].used && !tokens[from - 1].ent && CATEGORY_ASK.has(n(from - 1))) from--;
            let start = i + 1;
            while (/^(de|del|la|es|sea|:)$/.test(n(start))) start++;
            // primero un nombre completo («pago de servicios»); si no, hasta tres palabras sueltas
            let length = Math.max(0, ...names.filter(name => name.every((w, k) => tokens[start + k] && sameWord(n(start + k), w))).map(name => name.length));
            if (!length) {
                while (length < 3) {
                    const x = tokens[start + length];
                    if (!x || x.used || x.ent || x.n === '#' || PUNCTUATION.test(x.n) || SEPARATORS.has(x.n) || VERBS.has(x.n) || PAY_CONTEXT.has(x.n)) break;
                    length++;
                }
            }
            const asked = tokens.slice(start, start + length).map(x => ({ n: x.n, raw: x.raw }));
            consume(tokens, from, start + length - 1);
            if (asked.length) tokens[from].asked = asked;
        });
    }

    /** «… y lo gasté en efectivo», «… en efectivo»: ahí termina la descripción dictada. */
    function startsPayment(tokens, i) {
        const n = k => tokens[k]?.n ?? '';
        if (/^(en|con)$/.test(n(i))) return n(i + 1) === 'efectivo';
        return n(i) === 'y' && VERBS.has(n(/^(lo|la|los|las)$/.test(n(i + 1)) ? i + 2 : i + 1));
    }

    /** «con la descripción regalo de mamá», «por concepto de internet». */
    function markDescription(tokens) {
        const n = i => tokens[i]?.n ?? '';
        tokens.forEach((t, i) => {
            if (t.used || t.ent || !/^(descripcion|concepto)$/.test(t.n)) return;
            let from = i;
            while (from > 0 && !tokens[from - 1].used && /^(con|como|la|el|de|por|y|pon|ponle|ponga|pongo)$/.test(n(from - 1))) from--;
            let start = i + 1;
            while (/^(de|es|sea|:)$/.test(n(start))) start++;
            let end = start;
            while (tokens[end] && !tokens[end].used && !tokens[end].ent && !/^([.,;:!?\n])$/.test(n(end))
                && !(n(end) === '#' && tokens[end].marked) && !startsPayment(tokens, end)) end++;
            const said = tokens.slice(start, end).map(x => x.raw).join(' ');
            consume(tokens, from, end - 1);
            if (said) tokens[from].text = said[0].toUpperCase() + said.slice(1);
        });
    }

    /** «con un monto de», «realicé un (pago)», «esta mañana», «por favor». */
    function markNoise(tokens, today) {
        const n = i => tokens[i]?.n ?? '';
        tokens.forEach((t, i) => {
            if (t.used || t.ent) return;
            if (AMOUNT_NOUN.test(t.n)) {
                let to = n(i + 1) === 'de' ? i + 1 : i;
                if (tokens[to + 1]?.n !== '#' && !/^(rd\$|us\$|\$)$/.test(n(to + 1))) return;
                let from = i;
                while (from > 0 && /^(con|por|de|un|una|el|la)$/.test(n(from - 1))) from--;
                consume(tokens, from, to);
            } else if (/^(pago|compra|transferencia|deposito|retiro)$/.test(t.n) && /^(un|una|el|la)$/.test(n(i - 1))) {
                t.noun = true;                                   // «un pago»: aquí «pago» es la cosa, no la acción
                consume(tokens, /^(realice|hice|efectue|hizo|hicieron)$/.test(n(i - 2)) ? i - 2 : i - 1, i - 1);
            } else if (t.n === 'esta' && /^(manana|tarde|noche)$/.test(n(i + 1))) {
                for (let k = i; k <= i + 1; k++) { tokens[k].used = true; tokens[k].date = today; }
            } else if (t.n === 'por' && n(i + 1) === 'favor') consume(tokens, i, i + 1);
        });
    }

    // ── Separar la nota en un trozo por movimiento ──────────────────────────
    function isAmount(t, prev) {
        return t.n === '#' && !t.used && t.num > 0 && (t.num >= 10 || t.marked || VERBS.has(prev) || prev === 'por');
    }
    const amountsIn = chunk => chunk.filter((t, i) => isAmount(t, chunk[i - 1]?.n ?? ''));

    const hasContent = chunk => chunk.some(t => !t.used && !t.ent && t.n !== '#'
        && !VERBS.has(t.n) && !FILLERS.has(t.n) && !EDGES.has(t.n) && !PAY_CONTEXT.has(t.n) && !/^(rd\$|us\$|\$)$/.test(t.n));

    function split(tokens) {
        let chunks = [[]];
        tokens.forEach(t => {
            if (!t.ent && !t.used && (/^[.,;:!?\n]$/.test(t.n) || SEPARATORS.has(t.n))) chunks.push([]);
            else chunks[chunks.length - 1].push(t);
        });
        chunks = chunks.filter(c => c.length);

        // los trozos sin monto se unen a su movimiento
        const out = [];
        let pending = [];
        chunks.forEach(chunk => {
            const whole = pending.concat(chunk);
            if (amountsIn(chunk).length) { out.push(whole); pending = []; return; }
            const startsWithVerb = VERBS.has(chunk[0].n);
            if (out.length && startsWithVerb && hasContent(chunk)) { out.push(whole); pending = []; }   // «y compré ropa»: falta el monto
            else if (!out.length || (startsWithVerb || chunk.some(t => t.date)) && !hasContent(chunk)) pending = whole;
            else { out[out.length - 1].push(...whole); pending = []; }
        });
        if (pending.length) {
            if (out.length) out[out.length - 1].push(...pending);
            else if (pending.some(t => VERBS.has(t.n))) out.push(pending);
        }
        return out.flatMap(splitByAmounts);
    }

    /** Los números de un trozo que son dinero: en «12 huevos por 150» o «2 panes de 50» el primero es una cantidad. */
    function moneyIn(chunk) {
        let found = chunk.map((t, i) => ({ t, i })).filter(({ t, i }) => isAmount(t, chunk[i - 1]?.n ?? ''));
        if (found.length < 2) return found;
        const prev = a => chunk[a.i - 1]?.n ?? '';
        const next = a => chunk[a.i + 1]?.n ?? '';
        const strong = a => a.t.marked || prev(a) === 'por';
        const counts = a => next(a) !== '' && !EDGES.has(next(a)) && !FILLERS.has(next(a));      // va delante de un nombre
        found = found.filter(a => a.t.marked || !counts(a) || !found.some(b => b.i > a.i && (strong(b) || prev(b) === 'de' || a.t.num < 10)));
        if (found.some(strong)) {                                                                 // «iphone 15 por 40 mil»
            found = found.filter(a => strong(a) || !counts(a) && (!prev(a) || VERBS.has(prev(a)) || /^(en|de)$/.test(next(a))));
        }
        return found;
    }

    /** «gasté 500 en taxi 300 en comida»: dos montos sin «y» ni coma. */
    function splitByAmounts(chunk) {
        const parts = [];
        let from = 0;
        moneyIn(chunk).slice(1).forEach(({ i }) => {
            let cut = i;
            while (cut > from && (VERBS.has(chunk[cut - 1].n) || /^(por|rd\$|us\$|\$)$/.test(chunk[cut - 1].n))) cut--;
            parts.push(chunk.slice(from, cut));
            from = cut;
        });
        parts.push(chunk.slice(from));
        return parts.filter(p => p.length);
    }

    // ── Entender cada trozo ─────────────────────────────────────────────────
    function kindOfMoney(text) {
        if (/\bme (cobr|quitaron|descontaron)/.test(text)) return 'expense';
        if (/\ble (transferi|deposite|envie|mande|pase)\b/.test(text)) return 'expense';
        if (/\bme (pag|deposit|transfir|dieron|dio|envi|mand|devolv|reembols|regalaron|hizo|hicieron)/.test(text)
            || /\b(recibi|cobre|ingresaron|entro|entraron|gane|vendi)\b/.test(text)) return 'income';
        if (/\b(gaste|pague|compre|di|costo|costaron)\b/.test(text)) return 'expense';
        if (/\b(transferi|transferir|transferencia|pase|movi|retire|retiro|saque|deposite)\b/.test(text)) return 'transfer';
        if (/\b(sueldo|salario|quincena|nomina|ingreso)\b/.test(text)) return 'income';
        return null;
    }

    /** ¿Lo que se paga ES la tarjeta? («pagué la visa»), no «pagué con la visa». */
    function paysTheCard(chunk, text) {
        if (!/\b(pague|pago|abone|abono|salde)\b/.test(text) || /\bme pag/.test(text)) return false;
        const at = chunk.findIndex(t => t.ent?.ref.group === 'card' || t.n === 'tarjeta');
        if (at < 0) return false;
        return !chunk.slice(Math.max(0, at - 4), at).some(t => /^(con|en|usando|por)$/.test(t.n));
    }

    const CATEGORY_NOISE = words('otros otro gasto gastos ingreso ingresos pago pagos varios general');

    /** «libros»/«libro», «trasporte»/«transporte». */
    function sameWord(heard, name) {
        if ([heard, heard + 's', heard + 'es'].includes(name) || [name + 's', name + 'es'].includes(heard)) return true;
        return sound(heard) === sound(name) || name.length >= 6 && distance(sound(heard), sound(name)) <= (name.length >= 10 ? 2 : 1);
    }

    /** La categoría cuyo nombre más se parece a lo dicho; si ninguna, la que suele corresponder; si no, «Otros». */
    function pickCategory(chunk, list) {
        const said = chunk.filter(t => !t.ent && !t.used && t.n !== '#' && isPlain(t)).map(t => t.n);
        const heard = said.concat(said.slice(1).map((w, i) => said[i] + w));            // «super mercado»
        const usable = list.filter(c => !Number(c.is_adjustment) && !/pago de deuda|^ajuste/.test(norm(c.name)));
        const named = usable
            .map(c => {
                const w = tokenize(c.name).map(t => t.n).filter(x => !GENERIC.has(x) && !EDGES.has(x) && !CATEGORY_NOISE.has(x));
                const hits = w.filter(x => heard.some(h => sameWord(h, x))).length;
                return { c, hits, part: hits / w.length };
            })
            .filter(x => x.hits)
            .sort((a, b) => (b.part === 1) - (a.part === 1) || b.hits - a.hits || b.part - a.part)[0];
        if (named) return { id: named.c.id, guessed: false };
        for (const hint of HINTS) {
            if (!said.some(w => hint.said.has(w))) continue;
            for (const name of hint.names) {
                const match = usable.find(c => norm(c.name).includes(name));
                if (match) return { id: match.id, guessed: false };
            }
        }
        const other = usable.find(c => /^otros/.test(norm(c.name)));
        return { id: other ? other.id : null, guessed: true };
    }

    function describe(chunk, amount) {
        const skip = new Set();
        chunk.forEach((t, i) => {
            if (!t.ent) return;
            skip.add(i);
            for (let k = i - 1; k >= 0 && (PAY_CONTEXT.has(chunk[k].n) || /^(la|el|mi|su|credito|debito|banco)$/.test(chunk[k].n)); k--) skip.add(k);
            if (chunk[i + 1]?.n === 'de' && /^(credito|debito)$/.test(chunk[i + 2]?.n ?? '')) { skip.add(i + 1); skip.add(i + 2); }
        });
        const kept = chunk.filter((t, i) => {
            if (t === amount || skip.has(i) || t.used || /^(rd\$|us\$|\$|[.,;:!?\n])$/.test(t.n)) return false;
            if (/^(tarjeta|efectivo)$/.test(t.n)) return false;
            return t.noun || !VERBS.has(t.n) && !FILLERS.has(t.n);
        });
        while (kept.length && EDGES.has(kept[0].n)) kept.shift();
        while (kept.length && EDGES.has(kept[kept.length - 1].n)) kept.pop();
        const said = kept.map(t => t.raw);
        // «pago a Internet» → «Pago de Internet» (a una persona se le sigue pagando «a»)
        const to = kept.findIndex((t, i) => /^(a|al)$/.test(t.n) && kept[i - 1]?.n === 'pago'
            && SERVICES.has(kept[i + 1]?.n === 'la' ? kept[i + 2]?.n : kept[i + 1]?.n));
        if (to >= 0) said[to] = kept[to].n === 'al' ? 'del' : 'de';
        const text = said.join(' ');
        return text ? text[0].toUpperCase() + text.slice(1) : '';
    }

    /**
     * @param {string} text  lo dictado
     * @param {{today:string, accounts:object[], cards:object[], incomeCategories:object[], expenseCategories:object[]}} ctx
     * @returns {object[]} movimientos propuestos; lo que no se entendió queda en null para que la persona lo complete
     */
    function parse(text, ctx) {
        const accounts = ctx.accounts.map(a => ({ ...a, group: 'account' }));
        const cards = ctx.cards.map(c => ({ ...c, group: 'card' }));
        const only = list => (list.length === 1 ? list[0] : null);
        const cash = only(accounts.filter(a => a.type === 'cash'));

        let tokens = tokenize(text);
        markEntities(tokens, accounts.concat(cards));
        tokens = joinNumbers(tokens);
        markTax(tokens);
        markCategory(tokens, ctx.expenseCategories.concat(ctx.incomeCategories));
        markDescription(tokens);
        markNoise(tokens, ctx.today);
        markDates(tokens, ctx.today);
        tokens.forEach((t, i) => {                        // «en efectivo», «con la tarjeta» sin decir cuál
            if (t.ent || t.used) return;
            if (t.n === 'efectivo' && cash) t.ent = { ref: cash, start: i };
            else if (t.n === 'tarjeta') t.ent = { ref: only(cards) ?? { group: 'card', id: null }, start: i };
        });

        let previousKind = null;
        const items = split(tokens).map(chunk => {
            const said = chunk.filter(t => !t.meta).map(t => t.n).join(' ');
            const asked = chunk.find(t => t.asked)?.asked ?? null;
            const marks = [...new Set(chunk.filter(t => t.ent).map(t => t.ent))];
            // «la tarjeta visa» es una sola tarjeta: gana la que tiene nombre
            const card = marks.find(m => m.ref.group === 'card' && m.ref.id) ?? marks.find(m => m.ref.group === 'card');
            const named = marks.filter(m => m.ref.group === 'account');

            let money = kindOfMoney(said);
            const category = money === null && pickCategory(chunk, ctx.expenseCategories).guessed === false;
            const askedIncome = asked && pickCategory(asked, ctx.expenseCategories).guessed && !pickCategory(asked, ctx.incomeCategories).guessed;
            money ??= askedIncome ? 'income' : category ? 'expense' : (previousKind === 'income' ? 'income' : 'expense');
            previousKind = money;

            let kind = money;
            if (card) kind = money === 'income' ? 'card_credit' : money === 'transfer' ? 'card_payment' : 'card';
            if (card && paysTheCard(chunk, said)) kind = 'card_payment';

            const sums = moneyIn(chunk);
            const amount = (sums.find(a => a.t.marked) ?? sums.find(a => chunk[a.i - 1]?.n === 'por') ?? sums[0])?.t;

            const item = {
                kind, amount: amount ? amount.num : null, currency: amount?.cur ?? null,
                accountId: null, toAccountId: null, cardId: card?.ref.id ?? null,
                categoryId: null, categoryGuessed: false, categoryMissing: null,
                addTax: chunk.find(t => t.tax)?.tax.add ?? false,
                date: chunk.find(t => t.date)?.date ?? null,
                description: chunk.find(t => t.text)?.text ?? describe(chunk, amount),
                phrase: chunk.map(t => t.raw).join(' ').replace(/ ([.,;:!?])/g, '$1').replace(/(RD\$|US\$|\$) /g, '$1'),
            };

            if (kind === 'transfer') {
                const before = m => {
                    const at = chunk.findIndex(t => t.ent === m);
                    return chunk.slice(Math.max(0, at - 3), at).map(t => t.n).reverse().find(w => !/^(la|el|mi|su|cuenta)$/.test(w));
                };
                let from = named.find(m => /^(de|desde|del)$/.test(before(m) ?? ''));
                let to = named.find(m => m !== from && /^(a|al|hacia|para|en)$/.test(before(m) ?? ''));
                from ??= named.find(m => m !== to);
                to ??= named.find(m => m !== from);
                item.accountId = from?.ref.id ?? null;
                item.toAccountId = to?.ref.id ?? null;
                if (/\b(retire|retiro|saque)\b/.test(said) && !item.toAccountId) item.toAccountId = cash?.id ?? null;
                if (/\bdeposite\b/.test(said) && named.length === 1) {
                    item.toAccountId = named[0].ref.id;
                    item.accountId = cash && cash.id !== named[0].ref.id ? cash.id : null;
                }
            } else if (kind === 'expense' || kind === 'income') {
                item.accountId = named[0]?.ref.id ?? null;
            }
            if (kind === 'expense' || kind === 'income' || kind === 'card' || kind === 'card_credit') {
                const list = kind === 'income' || kind === 'card_credit' ? ctx.incomeCategories : ctx.expenseCategories;
                let picked = asked && pickCategory(asked, list);
                if (!picked || picked.guessed) {
                    picked = pickCategory(chunk, list);
                    if (asked) {                                  // pidió una que no tiene: se propone otra y se avisa
                        item.categoryMissing = asked.map(t => t.raw).join(' ');
                        picked = { id: picked.id, guessed: true };
                    }
                }
                item.categoryId = picked.id;
                item.categoryGuessed = picked.guessed;
            }
            return item;
        });

        if (tokens.some(t => t.tax?.all && t.tax.add)) items.forEach(i => { i.addTax = true; });   // «todo con impuesto»

        // La fecha y el medio de pago dichos una sola vez valen para todos («500 en pan y 300 en taxi, todo ayer en efectivo»)
        const dates = [...new Set(items.map(i => i.date).filter(Boolean))];
        let last = ctx.today;
        items.forEach(i => { i.date ??= dates.length === 1 ? dates[0] : last; last = i.date; });

        const spending = i => i.kind === 'expense' || i.kind === 'card';
        for (const same of [items.filter(spending), items.filter(i => i.kind === 'income')]) {
            const stated = [...new Set(same.filter(i => i.accountId || i.cardId).map(i => i.cardId ? 'c' + i.cardId : 'a' + i.accountId))];
            if (stated.length !== 1) continue;
            const source = same.find(i => i.accountId || i.cardId);
            same.filter(i => !i.accountId && !i.cardId && i.kind !== 'card').forEach(i => {
                if (source.cardId) { i.kind = 'card'; i.cardId = source.cardId; }
                else i.accountId = source.accountId;
            });
        }
        const single = only(accounts);
        items.forEach(i => {
            if ((i.kind === 'expense' || i.kind === 'income') && !i.accountId && single) i.accountId = single.id;
            if (i.kind === 'card' || i.kind === 'card_credit') i.currency ??= 'DOP';
        });
        return items;
    }

    const api = Object.freeze({ parse });
    root.CFVoice = api;
    if (typeof module !== 'undefined') module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
