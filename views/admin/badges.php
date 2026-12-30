<?php /* Etiquetas de estado junto a un usuario. Recibe $u (fila de users). */ ?>
<?php if ($u['status'] !== 'active'): ?> <em class="adm-badge adm-badge-bad">Suspendida</em><?php endif; ?>
<?php if (!$u['email_verified_at']): ?> <em class="adm-badge adm-badge-warn">Sin confirmar</em><?php endif; ?>
<?php if ($u['is_test']): ?> <em class="adm-badge">Prueba</em><?php endif; ?>
