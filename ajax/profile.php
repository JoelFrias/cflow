<?php
// ajax/profile.php - Maneja operaciones del perfil del usuario: obtener datos, actualizar perfil, cambiar contraseña y eliminar la cuenta.

require_once __DIR__ . '/../lib/ajax.php';
[$pdo, $user_id, $action] = ajax_boot(['user_deletion', 'account_email']);

try {

    switch ($action) {

        // ============================================================
        // OBTENER DATOS DEL USUARIO
        // ============================================================
        case 'get_profile':
            $stmt = $pdo->prepare("
                SELECT name, username, email, created_at
                FROM users
                WHERE id = ?
                LIMIT 1
            ");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) throw new ApiException('Usuario no encontrado.');

            json_ok('', ['user' => $user]);

        // ============================================================
        // ACTUALIZAR PERFIL
        // ============================================================
        case 'update_profile':
            $name     = trim($_POST['name']     ?? '');
            $username = trim($_POST['username'] ?? '');
            $email    = trim($_POST['email']    ?? '');

            // Validaciones
            if ($name === '' || $username === '' || $email === '') {
                throw new ApiException('Todos los campos son requeridos.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new ApiException('El formato del email no es válido.');
            }
            if (!preg_match('/^[a-zA-Z0-9_.\-]{3,20}$/', $username)) {
                throw new ApiException('El nombre de usuario solo puede contener letras, números, puntos, guiones y guiones bajos (3-20 caracteres).');
            }
            if (mb_strlen($email) > 150) {
                throw new ApiException('El email es demasiado largo.');
            }
            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
                throw new ApiException('El nombre debe tener entre 2 y 100 caracteres.');
            }

            $pdo->beginTransaction();

            // Verificar que el usuario existe y bloquear la fila
            $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$user_id]);
            $oldEmail = $stmt->fetchColumn();
            if ($oldEmail === false) throw new ApiException('Usuario no encontrado.');

            // Username duplicado
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1");
            $stmt->execute([$username, $user_id]);
            if ($stmt->fetch()) throw new ApiException('El nombre de usuario ya está en uso.');

            // Email duplicado
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $stmt->execute([$email, $user_id]);
            if ($stmt->fetch()) throw new ApiException('El email ya está en uso.');

            $pdo->prepare("
                UPDATE users SET name = ?, username = ?, email = ? WHERE id = ?
            ")->execute([$name, $username, $email, $user_id]);

            // Un correo nuevo está sin confirmar
            $emailChanged = strcasecmp((string) $oldEmail, $email) !== 0 && !user_is_test($pdo, $user_id);
            if ($emailChanged && account_email_schema($pdo)) {
                $pdo->prepare('UPDATE users SET email_verified_at = NULL WHERE id = ?')->execute([$user_id]);
            }

            $pdo->commit();

            // Actualizar sesión solo tras confirmar el commit
            $_SESSION['user_name']     = $name;
            $_SESSION['user_username'] = $username;
            $_SESSION['user_email']    = $email;

            // Con correo nuevo hay que confirmarlo para seguir: se le envía ya el enlace
            $mustConfirm = $emailChanged && account_email_available($pdo);
            if ($mustConfirm) account_request_verification($pdo, $user_id, $email);

            json_ok($mustConfirm ? 'Perfil actualizado. Ahora confirma tu correo nuevo.' : 'Perfil actualizado correctamente.',
                ['user' => compact('name', 'username', 'email'), 'confirm_email' => $mustConfirm]);

        // ============================================================
        // CAMBIAR CONTRASEÑA
        // ============================================================
        case 'change_password':
            $current_password = $_POST['current_password'] ?? '';
            $new_password     = $_POST['new_password']     ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            if ($current_password === '' || $new_password === '' || $confirm_password === '') {
                throw new ApiException('Todos los campos son requeridos.');
            }
            if ($new_password !== $confirm_password) {
                throw new ApiException('Las contraseñas nuevas no coinciden.');
            }
            if ($err = password_policy_error($new_password)) {
                throw new ApiException($err);
            }
            if ($current_password === $new_password) {
                throw new ApiException('La nueva contraseña no puede ser igual a la actual.');
            }

            $pwBucket = 'chpw:user:' . $user_id;
            if ($wait = rl_blocked($pdo, $pwBucket, 5, 900)) {
                throw new ApiException("Demasiados intentos. Espera {$wait} segundos.");
            }

            $pdo->beginTransaction();

            // Obtener hash actual con bloqueo de fila
            $stmt = $pdo->prepare("
                SELECT password FROM users WHERE id = ? LIMIT 1 FOR UPDATE
            ");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) throw new ApiException('Usuario no encontrado.');

            // Verificar contraseña actual — mensaje genérico para no dar pistas
            if (!password_verify($current_password, $user['password'])) {
                $pdo->rollBack();
                rl_hit($pdo, $pwBucket);
                throw new ApiException('Contraseña actual incorrecta.');
            }

            $new_hash = password_hash($new_password, PASSWORD_BCRYPT, ['cost' => 12]);

            $pdo->prepare("
                UPDATE users SET password = ?, password_changed_at = NOW() WHERE id = ?
            ")->execute([$new_hash, $user_id]);

            $stamp = $pdo->prepare("SELECT password_changed_at FROM users WHERE id = ?");
            $stamp->execute([$user_id]);
            $_SESSION['pw_changed_at'] = $stamp->fetchColumn();   // esta sesión sigue válida; las demás no

            $pdo->commit();

            // Regenerar ID de sesión como buena práctica tras cambio de credenciales
            session_regenerate_id(true);
            remember_password_changed($pdo, $user_id);

            json_ok('Contraseña actualizada correctamente.');

        // ============================================================
        // ELIMINAR MI CUENTA DE CFLOW (borra a la persona y todos sus datos; no confundir con delete_account de accounts.php,
        // que elimina una cuenta bancaria). Pide contraseña y la palabra ELIMINAR; ver lib/user_deletion.php.
        // ============================================================
        case 'delete_my_account':
            user_delete($pdo, $user_id, (string) ($_POST['current_password'] ?? ''), (string) ($_POST['confirm_text'] ?? ''));
            remember_forget($pdo);
            if (!empty($_SESSION['impersonator'])) admin_impersonation_end();   // era una cuenta de prueba: de vuelta al panel
            else session_end();                      // esta sesión ya no tiene usuario; las demás caen solas (security.php)
            json_ok('Tu cuenta y todos tus datos fueron eliminados.', ['redirect' => './']);

        // ============================================================
        // ACCIÓN NO RECONOCIDA
        // ============================================================
        default:
            ajax_unknown_action();
    }

} catch (Throwable $e) {
    api_handle_exception($pdo, $e, 'profile');
}
