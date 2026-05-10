<?php
/*
Plugin Name: ToonChat
Description: Toontown-style chat with AI toons, rewards, shtickers, and WooCommerce jellybeans
Version: 1.9.9-final
Author: Sir Spiffy (cleaned & fixed by Grok)
*/

if (!defined('ABSPATH')) exit;

require_once plugin_dir_path(__FILE__) . 'admin-toonchat.php';

// ────────────────────────────────────────────────
// Session & Guest handling
// ────────────────────────────────────────────────

function toonchat_generate_session_id() {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    $session_id = 'guest_';
    for ($i = 0; $i < 20; $i++) $session_id .= $chars[rand(0, strlen($chars) - 1)];
    return $session_id;
}

function toonchat_start_session() {
    if (session_id() || headers_sent()) return;
    if (!ob_get_level()) ob_start();
    ini_set('session.use_strict_mode', 1);
    $session_id = $_COOKIE['toonchat_session'] ?? toonchat_generate_session_id();
    session_id($session_id);
    session_start(['cookie_lifetime' => 3600, 'gc_maxlifetime' => 3600]);
    if (!headers_sent()) {
        setcookie('toonchat_session', $session_id, time() + 3600, '/', '', is_ssl(), true);
    }
    if (!is_user_logged_in() && !isset($_SESSION['toonchat_guest_id'])) {
        $guest_id = $_COOKIE['toonchat_guest_id'] ?? 'Guest_' . rand(1000, 9999);
        $_SESSION['toonchat_guest_id'] = $guest_id;
        setcookie('toonchat_guest_id', $guest_id, time() + 3600, '/', '', is_ssl(), true);
    }
    if (ob_get_level()) ob_end_flush();
}
add_action('init', 'toonchat_start_session', -1000);

// ────────────────────────────────────────────────
// Shticker upload handler
// ────────────────────────────────────────────────

function toonchat_handle_shticker_upload($file, $shortcode) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $upload_dir = wp_upload_dir();
    $target_dir = $upload_dir['basedir'] . '/toonchat/shtickers/';
    wp_mkdir_p($target_dir);

    if ($file['error'] !== UPLOAD_ERR_OK) return false;

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext !== 'png') return false;

    $img = @imagecreatefrompng($file['tmp_name']);
    if (!$img) return false;

    $orig_w = imagesx($img);
    $orig_h = imagesy($img);

    $max_input = 375;
    $max_final = 128;

    $ratio = min($max_final / $orig_w, $max_final / $orig_h, 1);
    $new_w = round($orig_w * $ratio);
    $new_h = round($orig_h * $ratio);

    $resized = imagecreatetruecolor($new_w, $new_h);
    imagealphablending($resized, false);
    imagesavealpha($resized, true);
    $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
    imagefill($resized, 0, 0, $transparent);
    imagecopyresampled($resized, $img, 0, 0, 0, 0, $new_w, $new_h, $orig_w, $orig_h);
    imagedestroy($img);

    $clean = preg_replace('/[^a-z0-9]/i', '', $shortcode);
    $filename = $clean . '-' . time() . '.png';
    $destination = $target_dir . $filename;

    if (imagepng($resized, $destination)) {
        $url = $upload_dir['baseurl'] . '/toonchat/shtickers/' . $filename;
        imagedestroy($resized);
        return $url;
    }

    imagedestroy($resized);
    return false;
}

// ────────────────────────────────────────────────
// Admin save handler
// ────────────────────────────────────────────────

function toonchat_admin_save_settings() {
    if (!current_user_can('manage_options')) return;

    $redirect = admin_url('admin.php?page=toonchat-settings');

    // Shtickers
    if (isset($_POST['toonchat_save_shtickers']) && check_admin_referer('toonchat_shticker_nonce', 'toonchat_shticker_nonce_field')) {
        $new_shtickers = [];
        $shortcodes = $_POST['shticker_shortcodes'] ?? [];
        $current_vals = $_POST['shticker_current_values'] ?? [];
        $files = $_FILES['shticker_images'] ?? [];
        $unicode_inputs = $_POST['shticker_unicode'] ?? [];

        foreach ($shortcodes as $i => $code) {
            $code = trim(sanitize_text_field($code));
            if (!preg_match('/^:[a-zA-Z0-9]+:$/', $code)) continue;

            $val = trim(sanitize_text_field($current_vals[$i] ?? ''));

            if (!$val && isset($unicode_inputs[$i])) {
                $val = trim(sanitize_text_field($unicode_inputs[$i]));
            }

            $has_upload = !empty($files['name'][$i]) && $files['error'][$i] === UPLOAD_ERR_OK;
            if ($has_upload) {
                $file = [
                    'name'     => $files['name'][$i],
                    'type'     => $files['type'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error'    => $files['error'][$i],
                    'size'     => $files['size'][$i],
                ];
                $uploaded = toonchat_handle_shticker_upload($file, $code);
                if ($uploaded) $val = $uploaded;
            }

            if ($val) $new_shtickers[$code] = $val;
        }

        if (!empty($new_shtickers)) {
            update_option('toonchat_shtickers', $new_shtickers);
            wp_cache_delete('toonchat_shtickers', 'options');
            wp_cache_delete('alloptions', 'options');
            wp_redirect(add_query_arg('updated', 'shtickers', $redirect));
            exit;
        }
    }

    // Toons
    if (isset($_POST['toonchat_save_toons']) || !empty($_POST['toonchat_save_toon'])) {
        if (!check_admin_referer('toonchat_toon_nonce', 'toonchat_toon_nonce_field')) return;

        $new_toons = [];
        $names = $_POST['toon_names'] ?? [];
        $phrases_groups = $_POST['toon_phrases'] ?? [];

        foreach ($names as $index => $name_raw) {
            $name = trim(stripslashes(sanitize_text_field($name_raw)));
            if (!$name) continue;

            $phrases = [];
            if (isset($phrases_groups[$index]) && is_array($phrases_groups[$index])) {
                foreach ($phrases_groups[$index] as $p) {
                    $p = trim(stripslashes(sanitize_text_field($p)));
                    if ($p) $phrases[] = $p;
                }
            }

            $new_toons[$name] = $phrases;
        }

        update_option('toonchat_toons', $new_toons);
        wp_cache_delete('toonchat_toons', 'options');
        wp_cache_delete('alloptions', 'options');
        wp_redirect(add_query_arg('updated', 'toons', $redirect));
        exit;
    }

    // Easter Eggs
    if (isset($_POST['toonchat_save_eggs']) && check_admin_referer('toonchat_egg_nonce', 'toonchat_egg_nonce_field')) {
        $new_eggs = [];
        $phrases = $_POST['egg_phrases'] ?? [];
        $jellybeans = $_POST['egg_jellybeans'] ?? [];
        $toons = $_POST['egg_toons'] ?? [];

        $count = max(count($phrases), count($jellybeans), count($toons));

        for ($i = 0; $i < $count; $i++) {
            $phrase = trim(sanitize_text_field($phrases[$i] ?? ''));
            $jb = intval($jellybeans[$i] ?? 0);
            $toon = trim(sanitize_text_field($toons[$i] ?? ''));

            if ($phrase && $jb > 0 && $toon) {
                $new_eggs[] = ['phrase' => $phrase, 'jellybeans' => $jb, 'toon' => $toon];
            }
        }

        update_option('toonchat_easter_eggs', $new_eggs);
        wp_cache_delete('toonchat_easter_eggs', 'options');
        wp_cache_delete('alloptions', 'options');
        wp_redirect(add_query_arg('updated', 'eggs', $redirect));
        exit;
    }
}
add_action('admin_init', 'toonchat_admin_save_settings');

// ────────────────────────────────────────────────
// Front-end enqueue
// ────────────────────────────────────────────────

function toonchat_enqueue_scripts() {
    if (is_admin()) return;

    wp_enqueue_style('google-fonts', 'https://fonts.googleapis.com/css2?family=Comic+Sans+MS&display=swap');
    wp_enqueue_script('jquery');

    $assets_url = plugins_url('assets', __FILE__);

    $shticker_closed  = file_exists(plugin_dir_path(__FILE__) . 'assets/shtickerbook.png') ? $assets_url . '/shtickerbook.png' : '';
    $shticker_open    = file_exists(plugin_dir_path(__FILE__) . 'assets/shtickerbookOPEN.png') ? $assets_url . '/shtickerbookOPEN.png' : '';

    $shtickers = get_option('toonchat_shtickers', []);
    $valid = [];
    foreach ($shtickers as $k => $v) {
        if (preg_match('/^:[a-zA-Z0-9]+:$/', $k) && $v) $valid[$k] = $v;
    }

    wp_enqueue_script('toonchat-js', plugins_url('toonchat.js', __FILE__), ['jquery'], '1.9.9', true);
    wp_localize_script('toonchat-js', 'toonchat', [
        'ajax_url'              => admin_url('admin-ajax.php'),
        'shtickerbook_url'      => $shticker_closed,
        'shtickerbook_open_url' => $shticker_open,
        'shtickers'             => $valid,
        'guest_id'              => isset($_SESSION['toonchat_guest_id']) ? $_SESSION['toonchat_guest_id'] : ''
    ]);
}
add_action('wp_enqueue_scripts', 'toonchat_enqueue_scripts');

// ────────────────────────────────────────────────
// AJAX Handlers
// ────────────────────────────────────────────────

add_action('wp_ajax_toonchat_get_messages', 'toonchat_get_messages_callback');
add_action('wp_ajax_nopriv_toonchat_get_messages', 'toonchat_get_messages_callback');

add_action('wp_ajax_toonchat_send_message', 'toonchat_send_message_callback');
add_action('wp_ajax_nopriv_toonchat_send_message', 'toonchat_send_message_callback');

function toonchat_send_message_callback() {
    if (ob_get_length()) ob_end_clean();

    $message = sanitize_text_field($_POST['message'] ?? '');
    $guest_id = sanitize_text_field($_POST['guest_id'] ?? 'anonymous');

    if (empty($message)) {
        wp_send_json_error('Empty message');
    }

    global $wpdb;
    $table = $wpdb->prefix . 'toonchat_messages';

    $wpdb->insert(
        $table,
        [
            'guest_id'  => $guest_id,
            'message'   => $message,
            'timestamp' => current_time('mysql')
        ],
        ['%s', '%s', '%s']
    );

    wp_send_json_success(['success' => true]);
}

function toonchat_get_messages_callback() {
    if (ob_get_length()) ob_end_clean();

    global $wpdb;
    $table = $wpdb->prefix . 'toonchat_messages';

    $messages = $wpdb->get_results(
        $wpdb->prepare("SELECT * FROM $table ORDER BY timestamp DESC LIMIT %d", 50)
    );

    $shtickers = get_option('toonchat_shtickers', []);

    $html = '';
    foreach (array_reverse($messages) as $msg) {
        $sender = esc_html($msg->guest_id);
        $text   = esc_html($msg->message);

        foreach ($shtickers as $shortcode => $value) {
            if (strpos($text, $shortcode) !== false) {
                $replacement = $value;
                if (preg_match('/\.png$/i', $value)) {
                    $replacement = '<img src="' . esc_url($value) . '" class="shticker" alt="' . esc_attr($shortcode) . '">';
                }
                $text = str_replace($shortcode, $replacement, $text);
            }
        }

        $html .= "<p><strong>$sender:</strong> $text</p>";
    }

    if (empty($html)) {
        $html = '<p>No messages yet. Be the first to say hi!</p>';
    }

    wp_send_json_success([
        'messages' => $html,
        'users' => '<p>Online: Guest • Admin</p>',
        'jellybean_count' => '100',
        'reward_log' => '<p>No recent rewards</p>'
    ]);
}

// ────────────────────────────────────────────────
// Front-end shortcode — restored original layout you like
// ────────────────────────────────────────────────

function toonchat_shortcode() {
    $shop_url = get_option('toonchat_shop_url', home_url('/shop/'));
    $is_guest = !is_user_logged_in();
    $guest_id = $is_guest ? ($_SESSION['toonchat_guest_id'] ?? (isset($_COOKIE['toonchat_guest_id']) ? sanitize_text_field($_COOKIE['toonchat_guest_id']) : 'Guest_' . rand(1000, 9999))) : '';
    if ($is_guest && !isset($_SESSION['toonchat_guest_id'])) {
        $_SESSION['toonchat_guest_id'] = $guest_id;
        if (!headers_sent()) setcookie('toonchat_guest_id', $guest_id, time() + 3600, '/', '', is_ssl(), true);
    }

    $jellybean_count = $is_guest ? (int)get_option('toonchat_guest_jellybeans_' . $guest_id, 0) : (is_user_logged_in() ? (int)get_user_meta(get_current_user_id(), 'toonchat_jellybeans', true) : 0);

    ob_start();
    ?>
    <div class="flex h-96 mx-auto border-4 border-yellow-400 rounded-lg bg-blue-600" style="font-family: 'Comic Sans MS', sans-serif; max-width: 960px;">
        <div class="w-1/4 bg-gray-100 p-4 overflow-y-auto text-gray-900 rounded-l-lg">
            <h3 class="font-bold text-lg">Toons Online</h3>
            <div id="toonchat-users"></div>
        </div>
        <div class="w-3/4 flex flex-col bg-blue-600 text-white">
            <div id="toonchat-messages" class="flex-1 p-4 overflow-y-auto"></div>
            <div class="p-4 border-t-4 border-yellow-400 bg-blue-600">
                <div class="flex items-center space-x-2 relative">
                    <input id="toonchat-input" type="text" class="flex-1 p-2 border-2 border-gray-800 rounded-lg bg-yellow-300 text-black placeholder-gray-500" placeholder="Type your message... (e.g., :happy: :smile:)" maxlength="255">
                    <button id="toonchat-shticker-button" type="button" title="Pick a shticker"></button>
                    <div id="toonchat-shticker-picker" class="grid grid-cols-4 gap-2"></div>
                    <button id="toonchat-send" class="bg-red-500 hover:bg-red-600 text-white p-2 rounded-full px-4">Send</button>
                </div>
            </div>
        </div>
    </div>
    <div class="mt-4 text-white bg-purple-600 p-4 rounded-lg flex flex-col" style="font-family: 'Comic Sans MS', sans-serif; max-width: 960px; margin-left: auto; margin-right: auto;">
        <p class="text-lg font-bold">Welcome, <?php echo esc_html(is_user_logged_in() ? wp_get_current_user()->display_name : $guest_id); ?></p>
        <div class="relative w-24 h-24 ml-auto mt-2">
            <img src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/jar.png'); ?>" alt="Jellybean Jar" class="w-full h-full object-contain">
            <span id="toonchat-jellybean-count" class="absolute top-1/2 left-1/2 transform -translate-x-1/2 -translate-y-1/2 text-yellow-400 font-bold text-lg whitespace-nowrap" style="text-shadow: 1px 1px 0 #000, -1px 1px 0 #000, 1px -1px 0 #000, -1px -1px 0 #000;">
                <?php echo esc_html($jellybean_count); ?>
            </span>
        </div>
        <?php if ($is_guest && $jellybean_count > 0) { ?>
            <p class="mt-2"><a href="<?php echo esc_url(wp_login_url(add_query_arg(['toonchat_guest_id' => $guest_id], $shop_url))); ?>" class="text-yellow-300 hover:underline">Log in to claim your <?php echo esc_html($jellybean_count); ?> jellybeans!</a></p>
        <?php } else { ?>
            <a href="<?php echo esc_url($shop_url); ?>" class="text-yellow-300 hover:underline mt-2 inline-block">Redeem Jellybeans</a>
        <?php } ?>
        <div id="toonchat-reward-log" class="mt-2 text-sm bg-green-400 text-black p-2 rounded-md">
            <p class="font-bold">Recent Jellybean Rewards:</p>
            <ul id="toonchat-reward-log-list"></ul>
        </div>
    </div>

    <style>
        .shticker {
            width: 32px !important;
            height: 32px !important;
            vertical-align: middle;
        }

        /* Ensure Toons Online users stack vertically */
        #toonchat-users {
            display: block !important;
        }
        #toonchat-users > * {
            display: block !important;
            margin: 6px 0 !important;
            padding: 4px 8px;
            background: #e8f5e9;
            border-radius: 6px;
            border: 1px solid #c8e6c9;
        }

        /* Prevent jellybean count stacking */
        #toonchat-jellybean-count {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 2.2em;
            font-weight: bold;
            color: #FFD700;
            text-shadow: 2px 2px 4px #000;
            white-space: nowrap;
            line-height: 1;
        }
    </style>
    <?php
    return ob_get_clean();
}
add_shortcode('toonchat', 'toonchat_shortcode');

// Admin menu
function toonchat_add_admin_menu() {
    add_menu_page(
        'ToonChat Settings',
        'ToonChat',
        'manage_options',
        'toonchat-settings',
        'toonchat_rewards_page',
        'dashicons-smiley',
        80
    );
}
add_action('admin_menu', 'toonchat_add_admin_menu');