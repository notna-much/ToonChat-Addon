<?php
/*
Plugin Name: ToonChat
Description: Toontown-style chat with AI toons, rewards, shtickers, and WooCommerce jellybeans
Version: 1.9.9-final-scroll-fix
Author: Sir Spiffy (cleaned & fixed by Grok)
*/

if (!defined('ABSPATH')) exit;

require_once plugin_dir_path(__FILE__) . 'admin-toonchat.php';

// Session & Guest handling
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

// Shticker upload handler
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

// Admin save handler (unchanged - copy from previous version if needed)
function toonchat_admin_save_settings() {
    if (!current_user_can('manage_options')) return;

    $redirect = admin_url('admin.php?page=toonchat-settings');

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

// Enqueue
function toonchat_enqueue_scripts() {
    if (is_admin()) return;

    wp_enqueue_style('google-fonts', 'https://fonts.googleapis.com/css2?family=Comic+Sans+MS:wght@400;700&display=swap', [], null);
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
        'guest_id'              => isset($_SESSION['toonchat_guest_id']) ? $_SESSION['toonchat_guest_id'] : '',
        'delete_nonce'          => wp_create_nonce('toonchat_delete_msg')
    ]);
}
add_action('wp_enqueue_scripts', 'toonchat_enqueue_scripts');

// AJAX Handlers
add_action('wp_ajax_toonchat_get_messages', 'toonchat_get_messages_callback');
add_action('wp_ajax_nopriv_toonchat_get_messages', 'toonchat_get_messages_callback');

add_action('wp_ajax_toonchat_send_message', 'toonchat_send_message_callback');
add_action('wp_ajax_nopriv_toonchat_send_message', 'toonchat_send_message_callback');

add_action('wp_ajax_toonchat_clear_chat', 'toonchat_clear_chat_callback');

add_action('wp_ajax_toonchat_delete_message', 'toonchat_delete_message_callback');

function toonchat_send_message_callback() {
    if (ob_get_length()) ob_end_clean();

    $message = sanitize_text_field($_POST['message'] ?? '');
    if (empty($message)) wp_send_json_error('Empty message');

    $sender = is_user_logged_in() ? (wp_get_current_user()->display_name ?: wp_get_current_user()->user_login) : sanitize_text_field($_POST['guest_id'] ?? 'Guest_' . rand(1000, 9999));

    set_transient('toonchat_presence_' . $sender, time(), 120);

    global $wpdb;
    $table = $wpdb->prefix . 'toonchat_messages';

    $wpdb->insert($table, [
        'guest_id'  => $sender,
        'message'   => $message,
        'timestamp' => current_time('mysql')
    ], ['%s', '%s', '%s']);

    // Easter egg reply check
    $reply_message = trim($message);
    if (!empty($reply_message)) {
        $pending_keys = $wpdb->get_results("SELECT option_name FROM $wpdb->options WHERE option_name LIKE '_transient_toonchat_pending_%'");
        foreach ($pending_keys as $key_row) {
            $transient_key = str_replace('_transient_', '', $key_row->option_name);
            $data = get_transient($transient_key);

            if ($data && $data['expires'] > time()) {
                $user_hash = md5($sender);
                $phrase_hash = md5($data['phrase']);
                $claim_key = 'toonchat_claimed_' . $user_hash . '_' . $phrase_hash;
                if (get_transient($claim_key)) {
                    continue;
                }

                if (preg_match('/\b' . preg_quote($data['phrase'], '/') . '\b/i', $reply_message)) {
                    if (is_user_logged_in() && function_exists('mycred_add')) {
                        mycred_add(
                            'toonchat_reward',
                            get_current_user_id(),
                            $data['amount'],
                            $sender . ' collected %plural% by replying to [' . $data['phrase'] . '] in ToonChat',
                            '', '', 'mycred_jellybean' // use your exact point type key
                        );
                    } else if (isset($_SESSION['toonchat_guest_id'])) {
                        $key = 'toonchat_guest_jellybeans_' . $_SESSION['toonchat_guest_id'];
                        $current = (int)get_option($key, 0);
                        update_option($key, $current + $data['amount']);
                    }

                    $log = get_transient('toonchat_reward_log') ?: [];
                    $log_entry = date('H:i:s') . ' - ' . $sender . ' collected ' . $data['amount'] . ' jellybeans by replying to [' . $data['phrase'] . ']!';
                    $log[] = $log_entry;
                    set_transient('toonchat_reward_log', array_slice($log, -5), 86400);

                    set_transient($claim_key, true, 1800);

                    delete_transient($transient_key);
                    break;
                }
            }
        }
    }

    wp_send_json_success(['success' => true]);
}

function toonchat_clear_chat_callback() {
    if (!current_user_can('manage_options')) wp_send_json_error('Permission denied');

    check_ajax_referer('toonchat_clear_chat_nonce', 'nonce');

    global $wpdb;
    $table = $wpdb->prefix . 'toonchat_messages';
    $wpdb->query("TRUNCATE TABLE $table");

    wp_send_json_success(['success' => true]);
}

function toonchat_delete_message_callback() {
    if (!current_user_can('edit_posts')) {
        wp_send_json_error('Permission denied');
    }

    check_ajax_referer('toonchat_delete_msg', 'nonce');

    $message_id = intval($_POST['message_id'] ?? 0);
    if (!$message_id) {
        wp_send_json_error('Invalid message ID');
    }

    global $wpdb;
    $table = $wpdb->prefix . 'toonchat_messages';
    $deleted = $wpdb->delete($table, ['id' => $message_id], ['%d']);

    if ($deleted) {
        wp_send_json_success();
    } else {
        wp_send_json_error('Message not found');
    }
}

function toonchat_get_messages_callback() {
    if (ob_get_length()) ob_end_clean();

    $current_sender = is_user_logged_in() ? (wp_get_current_user()->display_name ?: wp_get_current_user()->user_login) : ($_SESSION['toonchat_guest_id'] ?? 'Guest (unknown)');
    set_transient('toonchat_presence_' . $current_sender, time(), 120);

    global $wpdb;
    $table = $wpdb->prefix . 'toonchat_messages';

    $wpdb->query("DELETE FROM $table WHERE timestamp < DATE_SUB(NOW(), INTERVAL 24 HOUR)");

    $messages = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table ORDER BY timestamp DESC LIMIT %d", 50));

    $shtickers = get_option('toonchat_shtickers', []);

    $html = '';
    $current_time = time();
    foreach (array_reverse($messages) as $msg) {
        $sender = esc_html($msg->guest_id);
        $text   = esc_html(stripslashes($msg->message)); // remove any legacy backslashes

        if (stripos(trim($sender), '[Toon]') === 0) {
            $msg_time = strtotime($msg->timestamp);
            $easter_eggs = get_option('toonchat_easter_eggs', []);
            foreach ($easter_eggs as $egg) {
                $phrase = trim($egg['phrase'], " \t\n\r\0\x0B!?.");
                if (preg_match('/\b' . preg_quote($phrase, '/') . '\b/i', $text)) {
                    $replacement = '<strong style="color:#9333ea;">[' . esc_html($egg['phrase']) . ']</strong>';
                    $text = preg_replace('/\b' . preg_quote($phrase, '/') . '\b/i', $replacement, $text);
                    set_transient('toonchat_pending_' . md5($egg['phrase']), [
                        'amount' => $egg['jellybeans'],
                        'expires' => $current_time + 300,
                        'phrase' => $egg['phrase']
                    ], 300);
                    break;
                }
            }
        }

        foreach ($shtickers as $shortcode => $value) {
            if (strpos($text, $shortcode) !== false) {
                $replacement = preg_match('/\.png$/i', $value) ? '<img src="' . esc_url($value) . '" class="shticker" alt="' . esc_attr($shortcode) . '">' : $value;
                $text = str_replace($shortcode, $replacement, $text);
            }
        }

        $html .= '<p style="position:relative;">';
        $html .= '<strong>' . $sender . ':</strong> ' . $text;
        if (current_user_can('edit_posts')) {
            $html .= ' <button class="delete-msg-btn" data-id="' . esc_attr($msg->id) . '" title="Delete message" style="background:none;border:none;color:#ef4444;cursor:pointer;font-size:16px;margin-left:8px;position:absolute;right:10px;top:50%;transform:translateY(-50%);">×</button>';
        }
        $html .= '</p>';
    }

    if (empty($html)) $html = '<p>No messages yet. Be the first to say hi!</p>';

    // Random toon chat
    $last_msg_time = $messages ? strtotime($messages[0]->timestamp) : 0;
    $last_toon_time = get_transient('toonchat_last_toon_time') ?: 0;
    if (time() - $last_msg_time > 900 && time() - $last_toon_time > 900) {
        $toons = get_option('toonchat_toons', []);
        if (!empty($toons)) {
            $toon_keys = array_keys($toons);
            shuffle($toon_keys);
            $toon_name = $toon_keys[array_rand($toon_keys)];
            $phrases = $toons[$toon_name];
            if (!empty($phrases)) {
                shuffle($phrases);
                $phrase = $phrases[0];
                $wpdb->insert($table, [
                    'guest_id'  => '[Toon] ' . $toon_name,
                    'message'   => $phrase,
                    'timestamp' => current_time('mysql')
                ], ['%s', '%s', '%s']);
                set_transient('toonchat_last_toon_time', time(), 1200);
            }
        }
    }

    // Online users
    $online_users = [];
    $results = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like('_transient_toonchat_presence_') . '%'));
    foreach ($results as $row) {
        $key = str_replace('_transient_toonchat_presence_', '', $row->option_name);
        $time = (int)$row->option_value;
        if (time() - $time < 120) $online_users[] = $key;
    }
    $users_html = empty($online_users) ? '<p>No users online.</p>' : '';
    $online_users = array_unique($online_users);
    foreach ($online_users as $user) $users_html .= '<p>' . esc_html($user) . '</p>';

    // Jellybeans - real-time myCred sync
    $point_type = 'mycred_jellybean'; // CHANGE THIS TO YOUR EXACT POINT TYPE KEY IF DIFFERENT
    if (is_user_logged_in() && function_exists('mycred_get_users_balance')) {
        $jellybean_count = mycred_get_users_balance(get_current_user_id(), $point_type);
    } else if (isset($_SESSION['toonchat_guest_id'])) {
        $jellybean_count = (int)get_option('toonchat_guest_jellybeans_' . $_SESSION['toonchat_guest_id'], 0);
    } else {
        $jellybean_count = 0;
    }

    // Reward log
    $reward_log = get_transient('toonchat_reward_log') ?: [];
    $reward_html = empty($reward_log) ? '<p>No recent rewards</p>' : '<ul style="margin:0;padding-left:20px;list-style-position:inside;">' . implode('', array_map(fn($e) => '<li>' . esc_html($e) . '</li>', $reward_log)) . '</ul>';

    wp_send_json_success([
        'messages' => $html,
        'users' => $users_html,
        'jellybean_count' => $jellybean_count,
        'reward_log' => $reward_html
    ]);
}

// Shortcode with fixed scroll + banner
function toonchat_shortcode() {
    $shop_url = get_option('toonchat_shop_url', home_url('/shop/'));
    $is_guest = !is_user_logged_in();
    $guest_id = $is_guest ? ($_SESSION['toonchat_guest_id'] ?? (isset($_COOKIE['toonchat_guest_id']) ? sanitize_text_field($_COOKIE['toonchat_guest_id']) : 'Guest_' . rand(1000, 9999))) : '';
    if ($is_guest && !isset($_SESSION['toonchat_guest_id'])) {
        $_SESSION['toonchat_guest_id'] = $guest_id;
        if (!headers_sent()) setcookie('toonchat_guest_id', $guest_id, time() + 3600, '/', '', is_ssl(), true);
    }

    $point_type = 'mycred_jellybean'; // CHANGE THIS TO YOUR EXACT POINT TYPE KEY IF DIFFERENT
    if (is_user_logged_in() && function_exists('mycred_get_users_balance')) {
        $jellybean_count = mycred_get_users_balance(get_current_user_id(), $point_type);
    } else {
        $jellybean_count = $is_guest ? (int)get_option('toonchat_guest_jellybeans_' . $guest_id, 0) : 0;
    }
    $is_authorized = current_user_can('edit_posts');

    ob_start();
    ?>
    <div id="toonchat-container" style="max-width: 960px; margin: 20px auto; border: 4px solid #fcd34d; border-radius: 12px; background: #2563eb; font-family: 'Comic Sans MS', cursive; box-sizing: border-box;">
        <div style="display: flex; height: 640px; box-sizing: border-box; align-items: stretch;">
            <!-- Toons Online Sidebar -->
            <div style="width: 22%; min-width: 180px; background: #f3f4f6; padding: 16px; box-sizing: border-box; border-right: 1px solid #d1d5db; overflow-y: auto;">
                <h3 style="font-weight: bold; font-size: 1.25rem; margin-bottom: 12px; text-align: center; color: #111827;">Toons Online</h3>
                <div id="toonchat-users" style="font-weight: bold; color: #166534;"></div>
            </div>

            <!-- Main Chat Column -->
            <div style="width: 78%; display: flex; flex-direction: column; box-sizing: border-box;">
                <div id="toonchat-messages" style="flex: 1; padding: 16px; overflow-y: auto; background: white; color: black; box-sizing: border-box; margin-bottom: 0; position: relative;"></div>

                <!-- Input Bar with Admin Menu on left -->
                <div style="padding: 12px 16px; border-top: 4px solid #fcd34d; background: #2563eb; box-sizing: border-box; display: flex; align-items: center; gap: 12px; position: relative;">
                    <?php if ($is_authorized) { ?>
                        <div style="min-width: 160px; background: #1e40af; color: white; padding: 8px; border-radius: 8px; box-sizing: border-box; text-align: center;">
                            <strong style="display: block; margin-bottom: 8px;">Admin Menu</strong>
                            <button id="toonchat-clear-chat" style="width: 100%; background: #ef4444; color: white; padding: 10px; border: none; border-radius: 6px; cursor: pointer; margin-bottom: 8px; font-size: 1rem;">Clear Chat</button>
                            <button id="toonchat-admin-link" style="width: 100%; background: #3b82f6; color: white; padding: 10px; border: none; border-radius: 6px; cursor: pointer; font-size: 1rem;" onclick="window.location.href='<?php echo admin_url('admin.php?page=toonchat-settings'); ?>'">ToonChat Admin</button>
                        </div>
                    <?php } ?>

                    <input id="toonchat-input" type="text" placeholder="Type your message... (e.g., :happy: :smile:)" maxlength="255"
                           style="flex: 1; padding: 12px; border: 2px solid #1f2937; border-radius: 8px; background: #fefcbf; color: black !important; font-size: 1.1rem; box-sizing: border-box;">
                    <button id="toonchat-shticker-button" type="button" title="Pick a shticker" style="width: 64px; height: 64px; background: url('<?php echo plugins_url('assets/shtickerbook.png', __FILE__); ?>') center/cover no-repeat; border: none; cursor: pointer; box-sizing: border-box;"></button>
                    <div id="toonchat-shticker-picker" style="position: absolute; top: 100%; left: 0; right: 0; margin-top: 4px; display: none; grid; grid-template-columns: repeat(4, 1fr); gap: 4px; background: white; padding: 4px; border: 4px solid #fcd34d; border-radius: 12px; z-index: 10; box-shadow: 0 4px 12px rgba(0,0,0,0.3);"></div>
                    <button id="toonchat-send" style="background: #dc2626; color: white; padding: 12px 24px; border-radius: 9999px; font-weight: bold; font-size: 1.1rem; cursor: pointer; box-sizing: border-box;">Send</button>
                </div>
            </div>
        </div>

        <!-- Welcome & Jellybeans -->
        <div style="width: 100%; margin-top: 0; color: white; background: #7c3aed; padding: 16px; border-radius: 0 0 12px 12px; text-align: center; box-sizing: border-box;">
            <p style="font-size: 1.25rem; font-weight: bold; margin-bottom: 8px;">Welcome, <?php echo esc_html(is_user_logged_in() ? wp_get_current_user()->display_name : $guest_id); ?></p>

            <div style="position: relative; width: 96px; height: 96px; margin: 8px auto;">
                <img src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/jar.png'); ?>" alt="Jellybean Jar" style="width: 100%; height: 100%; object-fit: contain;">
                <span id="toonchat-jellybean-count" style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); font-size: 2.2em; font-weight: bold; color: #fcd34d; text-shadow: 2px 2px 4px #000; white-space: nowrap;">
                    <?php echo esc_html($jellybean_count); ?>
                </span>
            </div>

            <?php if ($is_guest && $jellybean_count > 0) { ?>
                <p style="margin-top: 8px;">
                    <a href="<?php echo esc_url(wp_login_url(add_query_arg(['toonchat_guest_id' => $guest_id], $shop_url))); ?>" style="color: #fcd34d; text-decoration: underline;">Log in to claim your <?php echo esc_html($jellybean_count); ?> jellybeans!</a>
                </p>
            <?php } else { ?>
                <a href="<?php echo esc_url($shop_url); ?>" style="color: #fcd34d; text-decoration: underline; margin-top: 8px; display: inline-block;">Redeem Jellybeans</a>
            <?php } ?>

            <div id="toonchat-reward-log" style="margin-top: 12px; font-size: 0.875rem; background: #22c55e; color: black; padding: 12px; border-radius: 8px; text-align: left;">
                <p style="font-weight: bold; margin: 0 0 8px 0;">Recent Jellybean Rewards:</p>
                <ul id="toonchat-reward-log-list" style="margin: 0; padding-left: 20px; list-style-position: inside;">
                    <?php if (!empty($reward_log)): ?>
                        <?php foreach ($reward_log as $entry): ?>
                            <li><?php echo esc_html($entry); ?></li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li>No recent rewards</li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Comic+Sans+MS:wght@400;700&display=swap" rel="stylesheet">

    <style>
        .shticker {
            width: 32px !important;
            height: 32px !important;
            vertical-align: middle !important;
        }

        #toonchat-input, #toonchat-input:focus, #toonchat-input:active {
            color: black !important;
            background: #fefcbf !important;
            -webkit-text-fill-color: black !important;
        }

        #toonchat-sidebar {
            width: 22% !important;
            min-width: 180px !important;
            background: #f3f4f6 !important;
            padding: 16px !important;
            overflow-y: auto !important;
            box-sizing: border-box !important;
            border-right: 1px solid #d1d5db !important;
            height: 100% !important;
            margin: 0 !important;
        }

        #toonchat-messages {
            flex: 1 1 auto !important;
            overflow-y: auto !important;
            padding: 16px !important;
            background: white !important;
            color: black !important;
            box-sizing: border-box !important;
            margin: 0 !important;
            position: relative;
        }

        #toonchat-messages p {
            margin: 6px 0 !important;
            padding: 10px 14px !important;
            line-height: 1.4 !important;
            background: #f9f9f9 !important;
            border-radius: 8px !important;
            position: relative;
        }

        .delete-msg-btn {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #ef4444;
            font-size: 16px;
            cursor: pointer;
            opacity: 0.7;
        }

        .delete-msg-btn:hover {
            opacity: 1;
        }

        #toonchat-reward-log ul {
            margin: 0 !important;
            padding-left: 20px !important;
            list-style-position: inside !important;
        }

        #toonchat-reward-log li {
            margin-bottom: 4px !important;
        }

        @media (max-width: 768px) {
            #toonchat-sidebar {
                width: 100% !important;
                height: auto !important;
                max-height: 250px !important;
                border-right: none !important;
                border-bottom: 1px solid #d1d5db !important;
            }
            #toonchat-messages, #toonchat-messages + div {
                width: 100% !important;
            }
            #toonchat-messages {
                min-height: 350px !important;
            }
            #toonchat-input {
                font-size: 1.2rem !important;
                padding: 12px !important;
            }
            #toonchat-shticker-button {
                width: 70px !important;
                height: 70px !important;
                background-size: 90% !important;
            }
            #toonchat-send {
                padding: 12px 28px !important;
                font-size: 1.2rem !important;
            }
        }
    </style>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const messagesContainer = document.getElementById('toonchat-messages');
        let lastScrollPosition = localStorage.getItem('toonchat_scroll') || messagesContainer.scrollHeight;
        let isAtBottom = true;
        let banner = null;

        // Restore scroll position on load
        messagesContainer.scrollTop = parseInt(lastScrollPosition);

        // Create new messages banner
        function createBanner() {
            if (banner) return;
            banner = document.createElement('div');
            banner.id = 'new-messages-banner';
            banner.style.cssText = 'position: absolute; bottom: 10px; left: 50%; transform: translateX(-50%); background: #6b7280; color: white; padding: 8px 16px; border-radius: 8px; cursor: pointer; font-size: 14px; z-index: 10; display: none;';
            banner.textContent = 'New messages ↓ Click to scroll down';
            banner.onclick = () => {
                messagesContainer.scrollTo({ top: messagesContainer.scrollHeight, behavior: 'smooth' });
                banner.style.display = 'none';
                localStorage.setItem('toonchat_scroll', messagesContainer.scrollHeight);
            };
            messagesContainer.parentNode.appendChild(banner);
        }

        // Check if user is at bottom
        function checkScroll() {
            isAtBottom = messagesContainer.scrollHeight - messagesContainer.scrollTop <= messagesContainer.clientHeight + 50;
            if (isAtBottom && banner) {
                banner.style.display = 'none';
            }
            localStorage.setItem('toonchat_scroll', messagesContainer.scrollTop);
        }

        messagesContainer.addEventListener('scroll', checkScroll);

        // Mutation observer for new messages
        const observer = new MutationObserver(() => {
            if (isAtBottom) {
                messagesContainer.scrollTop = messagesContainer.scrollHeight;
                localStorage.setItem('toonchat_scroll', messagesContainer.scrollHeight);
            } else {
                createBanner();
                banner.style.display = 'block';
            }
        });

        observer.observe(messagesContainer, { childList: true, subtree: true });

        // Delete message
        messagesContainer.addEventListener('click', function(e) {
            if (e.target.classList.contains('delete-msg-btn')) {
                if (confirm('Delete this message permanently?')) {
                    const msgId = e.target.getAttribute('data-id');
                    fetch(toonchat.ajax_url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'action=toonchat_delete_message&message_id=' + msgId + '&nonce=' + toonchat.delete_nonce
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            e.target.closest('p').remove();
                        } else {
                            alert('Failed to delete: ' + (data.data || 'Unknown error'));
                        }
                    })
                    .catch(err => alert('Error: ' + err));
                }
            }
        });

        // Clear Chat button
        const clearBtn = document.getElementById('toonchat-clear-chat');
        if (clearBtn) {
            clearBtn.addEventListener('click', function() {
                if (confirm('Are you sure you want to CLEAR ALL chat messages? This cannot be undone.')) {
                    fetch(toonchat.ajax_url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'action=toonchat_clear_chat&nonce=' + '<?php echo wp_create_nonce('toonchat_clear_chat_nonce'); ?>'
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Chat cleared!');
                            location.reload();
                        } else {
                            alert('Failed to clear chat: ' + (data.data || 'Unknown error'));
                        }
                    })
                    .catch(err => alert('Error: ' + err));
                }
            });
        }
    });
    </script>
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