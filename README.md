# Bezares Chat: plugin de WordPress

Plugin **mínimo** (un solo archivo PHP) que muestra el icono flotante del chat de [Bezares Chat](https://github.com/igorneumann/Bezares-chat) en la web y cuenta las visitas en [Bezares Analytics](https://github.com/igorneumann/bezares-analytics).

- No crea tablas ni guarda mensajes en WordPress: solo guarda una opción con sus ajustes.
- Solo añade una línea `<script>` al pie de página (el chat) y otra en la cabecera (las visitas). Todo lo demás llega desde `chat.bezares.com` y `analytics.bezares.com`.

## Instalación

1. Descarga este repositorio como ZIP (*Code → Download ZIP*).
2. En WordPress: *Plugins → Añadir nuevo → Subir plugin*, elige el ZIP y actívalo.
3. Ve a *Ajustes → Bezares Chat* y configura:
   - **Servidor de chat**: `https://chat.bezares.com`;
   - **Esquina del icono**: inferior derecha (por defecto), inferior izquierda, superior derecha o superior izquierda;
   - **Separación del borde** en píxeles;
   - **Mostrar en**: ordenadores (sobremesa y portátiles), tablets o móviles. El navegador no distingue un portátil de un sobremesa.
   - **Contar las visitas** en Bezares Analytics (marcado por defecto). La web ha de estar autorizada en `analytics.bezares.com` → Configuración;
   - **Consentimiento**: con Complianz, por defecto el código espera a que el visitante acepte las **estadísticas** y deja de contar si las rechaza o retira el permiso. También se puede contar siempre (no usa cookies ni datos personales);
   - **Equipo**: las visitas de quien edita la web no cuentan, salvo que se marque.
4. Desactiva Crisp.

## Visitas y Complianz

El código de las visitas (`visitas.js`) no usa cookies ni guarda nada en el navegador, y no cuenta a quien tiene «No rastrear». Con [Complianz](https://wordpress.org/plugins/complianz-gdpr/) activo y «Esperar al consentimiento» (por defecto), el plugin inserta un cargador que usa la API pública de Complianz (`cmplz_has_consent('statistics')` y los eventos `cmplz_fire_categories` y `cmplz_status_change`): carga el código solo tras aceptar las estadísticas y llama a `bzaStop()` si se rechazan. El cargador va en la lista blanca de Complianz (`cmplz_whitelisted_script_tags`) para que no lo bloquee dos veces.

En el asistente de Complianz, añade un servicio de estadísticas llamado «Bezares Analytics», sin cookies, para que salga en la política de cookies.

La etiqueta lleva la versión del plugin (`data-v`), que muestra **Instalar → Comprobar la instalación** en Bezares Analytics.

Para no contar en alguna página: `add_filter('bzcw_count_visit', '__return_false');`. Otro servidor de analítica (pruebas): `define('BZCW_ANALYTICS_HOSTS', 'analytics.bezares.com,analytics-pruebas.bezares.com');` en `wp-config.php`.

Mensajes, horario, WhatsApp, usuarios y estadísticas se configuran en `https://chat.bezares.com/admin`.

## Requisitos

WordPress 5.0+ y PHP 7.0+.
