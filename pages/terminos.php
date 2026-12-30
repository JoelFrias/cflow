<?php
// terminos.php — Términos y condiciones de uso (públicos, indexables).
require_once __DIR__ . '/../lib/public_page.php';

const TERMS_UPDATED = '30 de diciembre de 2026';

public_page_start([
    'title'       => 'Términos y condiciones · CFlow',
    'description' => 'Reglas de uso de CFlow: qué ofrece el servicio, tus responsabilidades, límites de responsabilidad y cómo cerrar tu cuenta.',
    'path'        => 'terminos',
]);
?>
        <article class="pub-doc">
            <h1>Términos y condiciones</h1>
            <p class="pub-meta">Última actualización: <?= TERMS_UPDATED ?></p>
            <p>Al crear una cuenta o usar CFlow aceptas estos términos. Si no estás de acuerdo, por favor no uses el servicio.</p>

            <h2 id="servicio">1. Qué es CFlow</h2>
            <p>CFlow es una herramienta web para <strong>registrar y organizar tus finanzas personales</strong> en pesos dominicanos (DOP) y dólares (USD): cuentas, tarjetas, transacciones, presupuestos, metas, deudas y recordatorios. Es una herramienta de registro: <strong>no se conecta a tus bancos, no mueve dinero y no ofrece asesoría financiera, contable, fiscal ni legal</strong>.</p>

            <h2 id="cuenta">2. Tu cuenta</h2>
            <ul>
                <li>Debes dar datos verdaderos y mantenerlos al día. Eres mayor de edad o cuentas con autorización de quien ejerce tu tutela.</li>
                <li>Eres responsable de tu contraseña y de lo que ocurra con tu cuenta. Avísanos si sospechas un acceso no autorizado.</li>
                <li>Una persona, una cuenta. No cedas ni vendas tu cuenta.</li>
            </ul>

            <h2 id="uso">3. Uso aceptable</h2>
            <p>No puedes: intentar acceder a datos o cuentas de otras personas; interferir con el funcionamiento o la seguridad del servicio; usar robots o scripts para crear cuentas o sobrecargarlo; copiar o hacer ingeniería inversa de su código para fines ajenos a estos términos; ni usar CFlow para actividades ilegales. Podemos limitar o suspender cuentas que lo incumplan.</p>

            <h2 id="datos">4. Tus datos</h2>
            <p>Los datos financieros que introduces son tuyos. Nos autorizas a almacenarlos y procesarlos solo para prestarte el servicio, según nuestra <a href="/privacidad">Política de privacidad</a>.</p>

            <h2 id="exactitud">5. Exactitud de la información</h2>
            <p>Los saldos, totales, equivalentes en otra moneda y proyecciones se calculan con lo que tú registras (incluidas las tasas de cambio que indiques). Son referencias: verifica siempre con tus estados de cuenta oficiales antes de tomar decisiones.</p>

            <h2 id="disponibilidad">6. Disponibilidad y cambios del servicio</h2>
            <p>Hacemos lo posible por mantener CFlow disponible, pero se ofrece <strong>«tal cual»</strong>, sin garantía de funcionamiento ininterrumpido ni libre de errores. Podemos modificar, suspender o descontinuar funciones. Te recomendamos conservar tus propios respaldos de la información importante.</p>

            <h2 id="propiedad">7. Propiedad intelectual</h2>
            <p>El software, el diseño y la marca CFlow pertenecen a su titular. Estos términos no te transfieren ningún derecho sobre ellos, salvo el de usar el servicio mientras cumplas lo aquí dispuesto.</p>

            <h2 id="responsabilidad">8. Límite de responsabilidad</h2>
            <p>En la medida que permita la ley, CFlow y su titular no responden por pérdidas indirectas, lucro cesante, pérdida de datos ni por decisiones financieras tomadas a partir de la información del servicio. Nada de esto limita los derechos que la ley te reconoce como consumidor.</p>

            <h2 id="terminacion">9. Cierre de la cuenta</h2>
            <p>Podemos suspender el acceso de una cuenta, o eliminarla, si incumple estos términos o pone en riesgo el servicio.</p>
            <p>Puedes dejar de usar CFlow cuando quieras y eliminar tu cuenta tú mismo desde <em>Mi Perfil → Eliminar mi cuenta de CFlow</em>: se borran de inmediato y de forma definitiva tu usuario y todos tus datos, y no se puede deshacer. Si no puedes entrar, <?= lcfirst(public_contact_html()) ?> Podemos suspender o cerrar cuentas que incumplan estos términos o la ley.</p>

            <h2 id="modificaciones">10. Cambios en los términos</h2>
            <p>Podemos actualizar estos términos. Publicaremos la nueva versión con su fecha; si sigues usando CFlow después, la aceptas.</p>

            <h2 id="ley">11. Ley aplicable</h2>
            <p>Estos términos se rigen por las leyes de la República Dominicana. Cualquier controversia se someterá a los tribunales competentes de ese país.</p>

            <h2 id="contacto">12. Contacto</h2>
            <p><?= public_owner_html() ?>. <?= public_contact_html() ?></p>

            <p class="pub-note">Consulta también la <a href="/privacidad">Política de privacidad</a>.</p>
        </article>
<?php public_page_end();
