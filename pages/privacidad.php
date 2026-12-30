<?php
// privacidad.php — Política de privacidad (pública, indexable). Texto escrito sobre lo que CFlow hace de verdad:
// si cambia el tratamiento de datos (nuevo proveedor, nueva cookie…), actualiza este archivo y la fecha.
require_once __DIR__ . '/../lib/public_page.php';

const PRIVACY_UPDATED = '30 de diciembre de 2026';
$ga = site_analytics_id() !== '';

public_page_start([
    'title'       => 'Política de privacidad · CFlow',
    'description' => 'Qué datos guarda CFlow, para qué los usa, con quién los comparte, qué cookies emplea y cómo ejercer tus derechos.',
    'path'        => 'privacidad',
]);
?>
        <article class="pub-doc">
            <h1>Política de privacidad</h1>
            <p class="pub-meta">Última actualización: <?= PRIVACY_UPDATED ?></p>
            <p>En CFlow tus finanzas son tuyas. Esta política explica, en lenguaje sencillo, qué datos guardamos, para qué, con quién se comparten y qué puedes hacer con ellos.</p>

            <ul class="pub-toc">
                <li><a href="#responsable">Responsable</a></li><li><a href="#datos">Datos</a></li><li><a href="#uso">Uso</a></li>
                <li><a href="#terceros">Terceros</a></li><li><a href="#cookies">Cookies</a></li><li><a href="#conservacion">Conservación</a></li>
                <li><a href="#seguridad">Seguridad</a></li><li><a href="#derechos">Tus derechos</a></li><li><a href="#cambios">Cambios</a></li>
            </ul>

            <h2 id="responsable">1. Quién es el responsable</h2>
            <p><?= public_owner_html() ?> en la República Dominicana. Es el responsable del tratamiento de los datos descritos aquí. <?= public_contact_html() ?></p>

            <h2 id="datos">2. Qué datos recopilamos</h2>
            <ul>
                <li><strong>Datos de tu cuenta:</strong> nombre, nombre de usuario, correo electrónico y contraseña. La contraseña se guarda cifrada (hash); nadie, ni nosotros, puede leerla.</li>
                <li><strong>Datos financieros que tú escribes:</strong> cuentas y saldos, transacciones, tarjetas (nombre y límites), categorías, presupuestos, metas de ahorro, deudas, recordatorios y transacciones recurrentes. CFlow <strong>no</strong> te pide números de tarjeta, códigos de seguridad ni claves bancarias, y no se conecta a tus bancos: todo lo que ves lo introdujiste tú.</li>
                <li><strong>Fechas de uso:</strong> cuándo entraste por última vez y tu última actividad.</li>
                <li><strong>Preferencias de la app:</strong> los avisos que cerraste, cómo ordenaste tu Inicio y las novedades que ya viste.</li>
                <li><strong>Lo que nos escribes:</strong> los errores y sugerencias que envíes desde la app, con la fecha y el tipo de navegador.</li>
                <li><strong>Fallos de la app:</strong> cuando algo falla se anota el mensaje del error, la sección, la fecha y el tipo de navegador, sin tu usuario y quitando correos, cifras y textos entre comillas.</li>
                <li><strong>Correos enviados:</strong> qué tipo de correo te enviamos, cuándo, si salió y tu dirección oculta en parte.</li>
                <li><strong>Datos técnicos:</strong> tu dirección IP, que se guarda temporalmente (se borra pasadas 24 horas) para limitar intentos de acceso y de registro abusivos; la cookie de sesión; y los registros básicos del servidor de alojamiento.</li>
<?php if ($ga): ?>
                <li><strong>Analítica (solo si la aceptas):</strong> páginas o secciones que visitas, tipo de dispositivo y navegador, y ubicación aproximada, mediante Google Analytics. No enviamos montos, nombres de cuentas, descripciones ni ningún contenido financiero.</li>
<?php endif; ?>
            </ul>

            <h2 id="uso">3. Para qué los usamos</h2>
            <ul>
                <li>Prestarte el servicio: mostrar tus cuentas, calcular saldos, generar estados de cuenta y avisos.</li>
                <li>Mantener la seguridad: autenticarte, proteger tu cuenta y frenar abusos y spam.</li>
                <li>Escribirte sobre tu cuenta: confirmar tu correo y ayudarte a recuperar la contraseña.</li>
<?php if ($ga): ?>
                <li>Mejorar CFlow, entendiendo qué secciones se usan más (únicamente si aceptas la analítica).</li>
<?php endif; ?>
            </ul>
            <p>La base legal es la ejecución del servicio que solicitas al crear tu cuenta, tu consentimiento para lo que sea opcional y nuestro interés legítimo en mantener el servicio seguro. <strong>No vendemos tus datos ni los usamos para publicidad.</strong></p>

            <h2 id="terceros">4. Con quién se comparten</h2>
            <p>Solo con los proveedores técnicos necesarios para que CFlow funcione:</p>
            <ul>
                <li><strong>Alojamiento:</strong> InfinityFree (iFastNet), donde se almacenan la aplicación y la base de datos.</li>
                <li><strong>Dictado por voz:</strong> al usar el botón del micrófono, lo que hablas lo convierte a texto tu teclado o tu navegador (Apple, Google u otro, según el dispositivo), con sus propias condiciones. CFlow no recibe ni guarda el audio: solo los movimientos que confirmes.</li>
                <li><strong>Correo (Google, Gmail):</strong> envía los correos para confirmar tu dirección y recuperar la contraseña, y nos entrega los errores y sugerencias que envíes desde la app (tu mensaje, nombre, usuario, correo y tipo de navegador). La app no adjunta tus datos financieros.</li>
                <li><strong>Redes de distribución de contenido (jsDelivr, cdnjs, jQuery CDN):</strong> entregan las librerías de la interfaz (Bootstrap, iconos, gráficos). Al descargarlas reciben tu IP y datos básicos del navegador, como en cualquier sitio web.</li>
<?php if ($ga): ?>
                <li><strong>Google Analytics:</strong> solo si aceptas la analítica. Google puede tratar los datos en servidores fuera de la República Dominicana.</li>
<?php endif; ?>
            </ul>
            <p>Algunos de estos proveedores operan fuera del país; al usar CFlow aceptas esa transferencia técnica. Podemos divulgar datos si una autoridad competente lo exige conforme a la ley.</p>

            <h2 id="cookies">5. Cookies y almacenamiento local</h2>
            <div class="pub-table-wrap" tabindex="0" role="region" aria-label="Tabla de cookies que usa CFlow">
            <table class="pub-table">
                <thead><tr><th scope="col">Nombre</th><th scope="col">Para qué sirve</th><th scope="col">Tipo</th><th scope="col">Duración</th></tr></thead>
                <tbody>
                    <tr><td><code>PHPSESSID</code></td><td>Mantiene tu sesión iniciada.</td><td>Esencial</td><td>Hasta cerrar el navegador o 2 horas sin actividad</td></tr>
                    <tr><td><code>cf-remember</code></td><td>Solo si marcas «Mantener sesión iniciada»: te reconoce en ese dispositivo para no pedirte la contraseña.</td><td>Esencial</td><td>90 días desde la última vez que entras, o hasta que cierres sesión</td></tr>
                    <tr><td><code>cf-theme</code></td><td>Recuerda si prefieres tema claro u oscuro (almacenamiento local).</td><td>Funcional</td><td>Hasta que lo borres</td></tr>
                    <tr><td><code>cf-avisos</code></td><td>Recuerda qué avisos de la app ya cerraste (almacenamiento local).</td><td>Funcional</td><td>Hasta que lo borres</td></tr>
                    <tr><td><code>cf-prefs-*</code></td><td>Recuerda tus preferencias de la app: avisos cerrados, orden del Inicio y novedades vistas (almacenamiento local).</td><td>Funcional</td><td>Hasta que lo borres</td></tr>
                    <tr><td><code>cf-consent</code></td><td>Recuerda tu decisión sobre las cookies (almacenamiento local).</td><td>Funcional</td><td>Hasta que lo borres</td></tr>
<?php if ($ga): ?>
                    <tr><td><code>_ga</code>, <code>_ga_*</code></td><td>Google Analytics: distingue visitas para medir el uso.</td><td>Analítica (opcional)</td><td>Hasta 2 años</td></tr>
<?php endif; ?>
                </tbody>
            </table>
            </div>
<?php if ($ga): ?>
            <p>La analítica <strong>no se activa</strong> hasta que la aceptas en el aviso de cookies. Puedes cambiar tu decisión cuando quieras con el botón <strong>Cookies</strong> del pie de página; al rechazarla se desactiva y se borran sus cookies.</p>
<?php else: ?>
            <p>No usamos cookies de analítica, publicidad ni seguimiento. Si algún día las incorporamos, te pediremos tu consentimiento antes de activarlas. Puedes ver este aviso de nuevo con el botón <strong>Cookies</strong> del pie de página.</p>
<?php endif; ?>

            <h2 id="conservacion">6. Cuánto tiempo guardamos tus datos</h2>
            <p>Mientras tu cuenta esté activa. Puedes eliminarla tú mismo en cualquier momento desde <em>Mi Perfil → Eliminar mi cuenta de CFlow</em>: al confirmar con tu contraseña se borran <strong>de inmediato y de forma definitiva</strong> tu usuario, tu correo y todos tus datos financieros (cuentas, tarjetas, transacciones, presupuestos, metas, deudas, recordatorios y categorías) de nuestra base de datos. No se puede deshacer, así que antes puedes descargar tus movimientos en CSV. Para recuperar el servicio ante una pérdida, quien administra guarda copias de seguridad de la base: lo que habías registrado puede seguir en una copia anterior hasta que se elimine, en un máximo de 90 días, y no se usa para nada más. Los registros de intentos de acceso se eliminan automáticamente pasadas 24 horas. Los de correos enviados y fallos de la app se eliminan a los 30 días, y tus errores y sugerencias, al borrar tu cuenta (la copia que llega por correo se conserva en el buzón de quien administra). Si te registras y no confirmas tu correo, la cuenta no se crea: esos datos (nombre, usuario, correo y la contraseña cifrada) se guardan mientras el enlace vale, 24 horas, y después se eliminan. Las copias de seguridad y los registros del proveedor de alojamiento no los controlamos nosotros y pueden conservar datos durante un tiempo limitado hasta que el proveedor los rota.</p>

            <h2 id="seguridad">7. Seguridad</h2>
            <p>Quien administra CFlow usa un panel protegido con contraseña y un código de verificación. Desde él ve los datos de tu cuenta (nombre, usuario, correo, fechas, estado y cuántos registros tienes, no tus montos ni tus descripciones) y los errores y sugerencias que envíes y puede suspenderla, cerrar sus sesiones, enviarte el correo para cambiar la contraseña o borrarla. Aparte, para no perder información, puede descargar copias de seguridad completas de la base de datos, que sí contienen todo lo que registraste; las guarda en privado y solo las usa para restaurar. Lo que hace en el panel queda registrado.</p>
            <p>Aplicamos medidas razonables: conexión cifrada (HTTPS), contraseñas con hash, protección contra falsificación de peticiones (CSRF), límite de intentos de acceso y sesiones que caducan por inactividad (salvo que marques «Mantener sesión iniciada»). Ningún sistema es 100 % infalible: elige una contraseña única y no la compartas.</p>

            <h2 id="derechos">8. Tus derechos</h2>
            <p>Conforme a la Ley núm. 172-13 sobre Protección Integral de los Datos Personales de la República Dominicana, puedes solicitar el <strong>acceso</strong>, la <strong>rectificación</strong>, la <strong>actualización</strong>, la <strong>supresión</strong> de tus datos y <strong>oponerte</strong> a su tratamiento, así como retirar en cualquier momento un consentimiento que hayas dado. Puedes <strong>corregir</strong> tu nombre, correo y contraseña, <strong>descargar</strong> tus movimientos (CSV) y <strong>eliminar</strong> tu cuenta con todos tus datos desde <em>Mi Perfil</em>, sin pedir permiso a nadie. También puedes pedir una copia de todo lo que guardamos de ti: te la enviamos a tu correo confirmado. Si no puedes entrar a tu cuenta o necesitas algo más, <?= lcfirst(public_contact_html()) ?></p>

            <h2 id="menores">9. Menores de edad</h2>
            <p>CFlow no está dirigido a menores de edad. Si crees que un menor creó una cuenta, avísanos para eliminarla (quien tenga acceso a la cuenta también puede borrarla desde <em>Mi Perfil</em>).</p>

            <h2 id="cambios">10. Cambios en esta política</h2>
            <p>Si cambiamos algo importante, actualizaremos la fecha de arriba y, cuando corresponda, te lo avisaremos en la aplicación. El uso de CFlow después del cambio implica que lo aceptas.</p>

            <p class="pub-note">Consulta también los <a href="/terminos">Términos y condiciones</a>.</p>
        </article>
<?php public_page_end();
