<?php
/**
 * Plugin Name: Bezares Chat Widget
 * Description: Muestra el icono de chat de chat.bezares.com y cuenta las visitas en analytics.bezares.com (sin cookies; compatible con Complianz). No guarda nada en la base de datos salvo sus ajustes.
 * Version: 1.2.1
 * Author: Bezares
 * Requires PHP: 7.0
 */

if (!defined('ABSPATH')) {
    exit;
}

const BZCW_DEFAULT_SERVER = 'https://chat.bezares.com';
const BZCW_DEFAULT_ANALYTICS = 'https://analytics.bezares.com';
const BZCW_VERSION = '1.2.1';

/**
 * Dominios a los que el plugin puede conectarse. Por defecto solo chat.bezares.com y analytics.bezares.com.
 * Para permitir otros (p. ej. servidores de pruebas), define en wp-config.php:
 *   define('BZCW_ALLOWED_HOSTS', 'chat.bezares.com,chat-pruebas.bezares.com');
 *   define('BZCW_ANALYTICS_HOSTS', 'analytics.bezares.com,analytics-pruebas.bezares.com');
 */
function bzcw_allowed_hosts($kind = 'chat')
{
    if ($kind === 'analytics') {
        $list = defined('BZCW_ANALYTICS_HOSTS') ? (string) BZCW_ANALYTICS_HOSTS : 'analytics.bezares.com';
    } else {
        $list = defined('BZCW_ALLOWED_HOSTS') ? (string) BZCW_ALLOWED_HOSTS : 'chat.bezares.com';
    }
    return array_filter(array_map('strtolower', array_map('trim', explode(',', $list))));
}

/** Devuelve la URL del servidor normalizada (https + dominio permitido) o '' si no es válida. */
function bzcw_valid_server($url, $kind = 'chat')
{
    $p = wp_parse_url(trim((string) $url));
    if (!$p || strtolower(isset($p['scheme']) ? $p['scheme'] : '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass'])
        || !in_array(strtolower($p['host']), bzcw_allowed_hosts($kind), true)) {
        return '';
    }
    return 'https://' . strtolower($p['host']) . (isset($p['port']) && (int) $p['port'] !== 443 ? ':' . (int) $p['port'] : '');
}

function bzcw_opts()
{
    $o = wp_parse_args(get_option('bzcw', array()), array(
        'server'    => BZCW_DEFAULT_SERVER,
        'position'  => 'bottom-right',
        'offset'    => 20,
        'devices'   => array('desktop', 'tablet', 'mobile'),
        'analytics' => 1,                      // contar las visitas en Bezares Analytics
        'stats'     => BZCW_DEFAULT_ANALYTICS, // servidor de Bezares Analytics
        'consent'   => 'auto',                 // auto: con Complianz, espera al consentimiento de estadísticas · always: siempre
        'staff'     => 0,                      // contar también a los usuarios que editan la web
    ));
    // Defensa adicional: aunque alguien escriba la opción directamente en la BD, solo se usan servidores permitidos.
    $o['server'] = bzcw_valid_server($o['server']) ?: BZCW_DEFAULT_SERVER;
    $o['stats'] = bzcw_valid_server($o['stats'], 'analytics') ?: BZCW_DEFAULT_ANALYTICS;
    return $o;
}

/** Complianz (plugin de consentimiento de cookies) activo. */
function bzcw_complianz()
{
    return defined('cmplz_version') || function_exists('cmplz_has_consent');
}

// Inserta el script del widget en el pie de página.
add_action('wp_footer', function () {
    $o = bzcw_opts();
    if (empty($o['devices']) || !bzcw_valid_server($o['server'])) {
        return;
    }
    printf(
        '<script src="%s/widget.js" data-position="%s" data-offset="%d" data-devices="%s" defer></script>' . "\n",
        esc_url(untrailingslashit($o['server'])),
        esc_attr($o['position']),
        (int) $o['offset'],
        esc_attr(implode(',', (array) $o['devices']))
    );
});

/* ------------------------------------------------------------ Bezares Analytics */

/** Si en esta página se cuentan las visitas. */
function bzcw_count_here($o)
{
    if (empty($o['analytics']) || is_admin() || is_preview() || is_feed() || is_robots() || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
        return false;
    }
    if (empty($o['staff']) && is_user_logged_in() && current_user_can('edit_posts')) {
        return false; // quien edita la web no cuenta (salvo que se marque lo contrario)
    }
    return (bool) apply_filters('bzcw_count_visit', true);
}

/**
 * El código de las visitas, en la cabecera para no perder las visitas cortas. Sin cookies ni nada guardado en el navegador.
 * Con Complianz (y «Esperar al consentimiento»), el script solo se carga cuando el visitante acepta las estadísticas, y deja
 * de contar en cuanto las rechaza o retira el permiso. Usa la API pública de Complianz: cmplz_has_consent() y los eventos
 * cmplz_fire_categories y cmplz_status_change.
 */
add_action('wp_head', function () {
    $o = bzcw_opts();
    if (!bzcw_count_here($o)) {
        return;
    }
    $src = untrailingslashit($o['stats']) . '/visitas.js';
    if ($o['consent'] === 'always' || !bzcw_complianz()) {
        printf('<script src="%s" defer data-bzcw="analytics" data-v="%s"></script>' . "\n", esc_url($src), esc_attr(BZCW_VERSION));
        return;
    }
    echo '<script data-bzcw="analytics-consent" data-v="' . esc_attr(BZCW_VERSION) . '">' . bzcw_consent_loader($src) . "</script>\n";
}, 5);

/** El cargador que espera al consentimiento de estadísticas de Complianz. $src: la URL ya validada (va codificada en JSON). */
function bzcw_consent_loader($src)
{
    return '(function(){var u=' . wp_json_encode(esc_url_raw($src)) . ',d=0;'
        . 'function go(){if(d)return;d=1;var s=document.createElement("script");s.src=u;s.defer=true;s.setAttribute("data-bzcw","analytics");document.head.appendChild(s);}'
        . 'function no(){if(window.bzaStop)window.bzaStop();}'
        . 'function has(){try{return typeof cmplz_has_consent==="function"&&cmplz_has_consent("statistics");}catch(e){return false;}}'
        . 'document.addEventListener("cmplz_fire_categories",function(e){var c=e.detail&&e.detail.categories||[];if(c.indexOf("statistics")>-1)go();});'
        . 'document.addEventListener("cmplz_status_change",function(e){var x=e.detail||{};if(x.category==="statistics"){if(x.value==="allow")go();else no();}});'
        . 'document.addEventListener("cmplz_revoke",no);'
        . 'if(has())go();else document.addEventListener("DOMContentLoaded",function(){if(has())go();});})();';
}

// Que Complianz no bloquee el cargador: la espera al consentimiento ya la hace él mismo.
add_filter('cmplz_whitelisted_script_tags', function ($tags) {
    $tags = (array) $tags;
    $tags[] = 'data-bzcw="analytics-consent"';
    return $tags;
});

/* ------------------------------------------------------------ Ajustes → Bezares Chat */

add_action('admin_menu', function () {
    add_options_page('Bezares Chat', 'Bezares Chat', 'manage_options', 'bzcw', 'bzcw_page');
});

add_action('admin_init', function () {
    register_setting('bzcw', 'bzcw', array('sanitize_callback' => function ($in) {
        $pos = array('bottom-right', 'bottom-left', 'top-right', 'top-left');
        $server = bzcw_valid_server(isset($in['server']) ? $in['server'] : '');
        if (!$server) {
            add_settings_error('bzcw', 'bzcw_server', 'Servidor no permitido: debe ser https:// y uno de estos dominios: ' . implode(', ', bzcw_allowed_hosts()) . '. Se mantiene ' . BZCW_DEFAULT_SERVER . '.');
            $server = BZCW_DEFAULT_SERVER;
        }
        $stats = bzcw_valid_server(isset($in['stats']) ? $in['stats'] : '', 'analytics');
        if (!$stats) {
            add_settings_error('bzcw', 'bzcw_stats', 'Servidor de analítica no permitido: debe ser https:// y uno de estos dominios: ' . implode(', ', bzcw_allowed_hosts('analytics')) . '. Se mantiene ' . BZCW_DEFAULT_ANALYTICS . '.');
            $stats = BZCW_DEFAULT_ANALYTICS;
        }
        return array(
            'server'    => $server,
            'position'  => isset($in['position']) && in_array($in['position'], $pos, true) ? $in['position'] : 'bottom-right',
            'offset'    => max(0, min(200, (int) (isset($in['offset']) ? $in['offset'] : 20))),
            'devices'   => array_values(array_intersect(array('desktop', 'tablet', 'mobile'), (array) (isset($in['devices']) ? $in['devices'] : array()))),
            'analytics' => empty($in['analytics']) ? 0 : 1,
            'stats'     => $stats,
            'consent'   => isset($in['consent']) && $in['consent'] === 'always' ? 'always' : 'auto',
            'staff'     => empty($in['staff']) ? 0 : 1,
        );
    }));
});

function bzcw_page()
{
    $o = bzcw_opts();
    $pos = array('bottom-right' => 'Inferior derecha', 'bottom-left' => 'Inferior izquierda', 'top-right' => 'Superior derecha', 'top-left' => 'Superior izquierda');
    $dev = array('desktop' => 'Ordenadores (sobremesa y portátiles)', 'tablet' => 'Tablets', 'mobile' => 'Móviles');
    $cmplz = bzcw_complianz();
    ?>
    <div class="wrap">
        <h1>Bezares Chat</h1>
        <p>Mensajes, horario, WhatsApp, usuarios y estadísticas se gestionan en <a href="<?php echo esc_url(untrailingslashit($o['server']) . '/admin/'); ?>" target="_blank" rel="noopener"><?php echo esc_html($o['server']); ?>/admin</a>.</p>
        <form method="post" action="options.php">
            <?php settings_errors('bzcw'); settings_fields('bzcw'); ?>
            <h2>Chat</h2>
            <table class="form-table" role="presentation">
                <tr><th scope="row">Servidor de chat</th><td><input type="url" class="regular-text" name="bzcw[server]" pattern="https://.*" required value="<?php echo esc_attr($o['server']); ?>"><p class="description">Solo <code>https://</code> y dominios permitidos: <?php echo esc_html(implode(', ', bzcw_allowed_hosts())); ?></p></td></tr>
                <tr><th scope="row">Esquina del icono</th><td><select name="bzcw[position]">
                    <?php foreach ($pos as $k => $l) : ?>
                        <option value="<?php echo esc_attr($k); ?>" <?php selected($o['position'], $k); ?>><?php echo esc_html($l); ?></option>
                    <?php endforeach; ?>
                </select></td></tr>
                <tr><th scope="row">Separación del borde (px)</th><td><input type="number" min="0" max="200" class="small-text" name="bzcw[offset]" value="<?php echo (int) $o['offset']; ?>"></td></tr>
                <tr><th scope="row">Mostrar en</th><td>
                    <?php foreach ($dev as $k => $l) : ?>
                        <label style="display:block"><input type="checkbox" name="bzcw[devices][]" value="<?php echo esc_attr($k); ?>" <?php checked(in_array($k, (array) $o['devices'], true)); ?>> <?php echo esc_html($l); ?></label>
                    <?php endforeach; ?>
                    <p class="description">El navegador no distingue un portátil de un sobremesa: ambos son "Ordenadores".</p>
                </td></tr>
            </table>
            <h2>Visitas (Bezares Analytics)</h2>
            <p>Cuenta las visitas de la web en <a href="<?php echo esc_url($o['stats']); ?>" target="_blank" rel="noopener"><?php echo esc_html($o['stats']); ?></a>: de dónde llegan, qué páginas ven y cuántas abren el chat o envían un formulario. No usa cookies ni guarda nada en el navegador, y no cuenta a quien tiene activado «No rastrear».</p>
            <table class="form-table" role="presentation">
                <tr><th scope="row">Contar las visitas</th><td><label><input type="checkbox" name="bzcw[analytics]" value="1" <?php checked(!empty($o['analytics'])); ?>> Contar las visitas en Bezares Analytics</label>
                    <p class="description">La web ha de estar autorizada en Bezares Analytics → Configuración.</p></td></tr>
                <tr><th scope="row">Servidor de analítica</th><td><input type="url" class="regular-text" name="bzcw[stats]" pattern="https://.*" required value="<?php echo esc_attr($o['stats']); ?>"><p class="description">Solo <code>https://</code> y dominios permitidos: <?php echo esc_html(implode(', ', bzcw_allowed_hosts('analytics'))); ?></p></td></tr>
                <tr><th scope="row">Consentimiento</th><td>
                    <label style="display:block"><input type="radio" name="bzcw[consent]" value="auto" <?php checked($o['consent'], 'auto'); ?>> Esperar al consentimiento de <b>estadísticas</b> de Complianz (recomendado)</label>
                    <label style="display:block"><input type="radio" name="bzcw[consent]" value="always" <?php checked($o['consent'], 'always'); ?>> Contar siempre (no usa cookies ni datos personales)</label>
                    <p class="description"><?php echo $cmplz
                        ? '✓ Complianz está activo. Con la primera opción solo se cuenta a quien acepta las estadísticas en el aviso de cookies, y se deja de contar si las rechaza o retira el permiso. Añade en Complianz un servicio de estadísticas llamado «Bezares Analytics» (sin cookies) para que salga en la política de cookies.'
                        : 'Complianz no está activo: se cuenta siempre. Si lo instalas, con la primera opción el código esperará al consentimiento de estadísticas.'; ?></p>
                </td></tr>
                <tr><th scope="row">Equipo</th><td><label><input type="checkbox" name="bzcw[staff]" value="1" <?php checked(!empty($o['staff'])); ?>> Contar también las visitas de los usuarios que editan la web</label>
                    <p class="description">Por defecto no se cuentan, para que las cifras sean solo de clientes.</p></td></tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

register_uninstall_hook(__FILE__, 'bzcw_uninstall');
function bzcw_uninstall()
{
    delete_option('bzcw');
}
