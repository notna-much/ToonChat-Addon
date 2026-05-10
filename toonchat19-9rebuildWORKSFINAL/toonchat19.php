<?php
/*
Plugin Name: ToonChat
Description: Toontown-style chat with AI toons, rewards, shtickers, and WooCommerce jellybeans
Version: 1.9.9-final-scroll-fix
Author: Sir Spiffy & DockCrew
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

function toonchat_get_rooms() {
    $default_rooms = [
        'main_room' => 'ToonChat',
        'dockside'  => 'Dockside',
        'harbor'    => 'Harbor',
        'wharfside' => 'Wharfside'
    ];

    $custom_rooms = get_option('toonchat_custom_rooms', []);
    return array_merge($default_rooms, $custom_rooms);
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

add_action('wp_ajax_toonchat_create_room', function() {
    if (!is_user_logged_in()) wp_send_json_error('Login required');

    $room_name = sanitize_text_field($_POST['room_name']);
    if (!$room_name) wp_send_json_error('Invalid name');

    $rooms = get_option('toonchat_custom_rooms', []);
    $slug = sanitize_title($room_name);

    $rooms[$slug] = $room_name;

    update_option('toonchat_custom_rooms', $rooms);

    wp_send_json_success();
});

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

// Admin save handler 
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

   // ──────────────────────────────────────────────────────────────
// UPDATED Toon save (now saves room) + fixed toon-speaking bug
// ──────────────────────────────────────────────────────────────
if (isset($_POST['toonchat_save_toons']) || !empty($_POST['toonchat_save_toon'])) {
    if (!check_admin_referer('toonchat_toon_nonce', 'toonchat_toon_nonce_field')) return;

    $new_toons = [];
    $names      = $_POST['toon_names'] ?? [];
    $rooms      = $_POST['toon_room'] ?? [];           // ← NEW
    $phrases_groups = $_POST['toon_phrases'] ?? [];

    foreach ($names as $index => $name_raw) {
        $name = trim(stripslashes(sanitize_text_field($name_raw)));
        if (!$name) continue;

        $room = isset($rooms[$index]) ? sanitize_text_field($rooms[$index]) : 'main_room';

        $phrases = [];
        if (isset($phrases_groups[$index]) && is_array($phrases_groups[$index])) {
            foreach ($phrases_groups[$index] as $p) {
                $p = trim(stripslashes(sanitize_text_field($p)));
                if ($p) $phrases[] = $p;
            }
        }
        if (empty($phrases)) continue;

        $new_toons[$name] = [
            'phrases' => $phrases,
            'room'    => $room
        ];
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
        'shtickers' => get_option('toonchat_shtickers', []),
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

   // ────────────────────────────────────────────────
// Set room-specific presence on every view/poll (so join = visible)
// ────────────────────────────────────────────────
$sender = is_user_logged_in() 
    ? (wp_get_current_user()->display_name ?: wp_get_current_user()->user_login) 
    : ($_SESSION['toonchat_guest_id'] ?? 'Guest (unknown)');

$room_presence_key = 'toonchat_presence_room_' . $room_id . '_' . $sender;
set_transient($room_presence_key, time(), 600);   // 10 minutes – generous but not forever

    global $wpdb;
    $table = $wpdb->prefix . 'toonchat_messages';

    $room_id = sanitize_text_field($_POST['room_id'] ?? 'main_room');

$wpdb->insert($table, [
    'guest_id'  => $sender,
    'message'   => $message,
    'timestamp' => current_time('mysql'),
    'room_id'   => $room_id
], ['%s', '%s', '%s', '%s']);
// Update room-specific presence
$presence_room_key = 'toonchat_presence_room_' . $room_id . '_' . $sender;
set_transient($presence_room_key, time(), 900);  // 15 minutes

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
                // ────────────────────────────────────────────────
                // Multiplier support for ToonChat reward log
                $multiplier = DEM_Multiplier::get_multiplier();
                $multi_text = ($multiplier > 1) ? " (with {$multiplier}x multiplier)" : '';

                // Optional: show final amount instead of base
                $display_amount = round($data['amount'] * $multiplier, 2);
                // If you prefer base amount → use $data['amount'] below instead

                if (is_user_logged_in() && function_exists('mycred_add')) {
                    mycred_add(
                        'toonchat_reward',
                        get_current_user_id(),
                        $data['amount'],           // ← mycred_add gets multiplied later via filter
                        $sender . ' collected %plural% by replying to [' . $data['phrase'] . '] in ToonChat',
                        '', '', 'mycred_jellybean'
                    );
                } else if (isset($_SESSION['toonchat_guest_id'])) {
                    $key = 'toonchat_guest_jellybeans_' . $_SESSION['toonchat_guest_id'];
                    $current = (int)get_option($key, 0);
                    update_option($key, $current + $display_amount); // guests get final amount
                }

                $log = get_transient('toonchat_reward_log') ?: [];
                $log_entry = current_time('H:i:s') . ' - ' . $sender . ' collected ' . $display_amount . ' jellybeans by replying to [' . $data['phrase'] . ']!' . $multi_text;
                $log[] = $log_entry;
                set_transient('toonchat_reward_log', array_slice($log, -10), 86400);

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

    // Set presence with new key format
    if (is_user_logged_in()) {
        $presence_key = 'toonchat_presence_u' . get_current_user_id();
        set_transient($presence_key, time(), 120);
    } else {
        $presence_key = 'toonchat_presence_g' . $current_sender;
        set_transient($presence_key, time(), 120);
    }

    global $wpdb;
    $table = $wpdb->prefix . 'toonchat_messages';

    $wpdb->query("DELETE FROM $table WHERE timestamp < DATE_SUB(NOW(), INTERVAL 24 HOUR)");

    $room_id = sanitize_text_field($_POST['room_id'] ?? 'main_room');

$messages = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM $table WHERE room_id = %s ORDER BY timestamp DESC LIMIT %d",
    $room_id,
    50
));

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

        $is_admin = false;

// Rough but effective check – improve later if needed
$possible_user = get_user_by('login', $sender);
if ($possible_user && user_can($possible_user->ID, 'edit_posts')) {
    $is_admin = true;
}

$sender_classes = ''; 
if ($is_admin) {
    $sender_classes = 'admin-sender';
}

$html .= '<p style="position:relative;">';
$html .= '<strong class="' . esc_attr($sender_classes) . '">' . esc_html($sender) . ':</strong> ' . $text;
        if (current_user_can('edit_posts')) {
            $html .= ' <button class="delete-msg-btn" data-id="' . esc_attr($msg->id) . '" title="Delete message" style="background:none;border:none;color:#ef4444;cursor:pointer;font-size:16px;margin-left:8px;position:absolute;right:10px;top:50%;transform:translateY(-50%);">×</button>';
        }
        $html .= '</p>';
    }

    if (empty($html)) $html = '<p>No messages yet. Be the first to say hi!</p>';

    // Random toon chat – FIXED (now room-specific + no more aborted AJAX)
$last_msg_time = $messages ? strtotime($messages[0]->timestamp) : 0;
$last_toon_time = get_transient('toonchat_last_toon_time') ?: 0;

if (time() - $last_msg_time > 300 && time() - $last_toon_time > 300) {
    $toons = get_option('toonchat_toons', []);
    if (!empty($toons)) {
        // Only consider toons that belong to the current room
        $room_toons = [];
        foreach ($toons as $tname => $tdata) {
            $troom = is_array($tdata) && isset($tdata['room']) ? $tdata['room'] : 'main_room';
            if ($troom === $room_id) {
                $room_toons[$tname] = $tdata;
            }
        }

        if (!empty($room_toons)) {
            $toon_keys = array_keys($room_toons);
            shuffle($toon_keys);
            $toon_name = $toon_keys[array_rand($toon_keys)];
            $toon_data = $room_toons[$toon_name];

            $phrases = is_array($toon_data) && isset($toon_data['phrases']) 
                ? $toon_data['phrases'] 
                : $toon_data;

            if (!empty($phrases)) {
                shuffle($phrases);
                $phrase = $phrases[0];

                $wpdb->insert($table, [
                    'guest_id'  => '[Toon] ' . $toon_name,
                    'message'   => $phrase,
                    'timestamp' => current_time('mysql'),
                    'room_id'   => $room_id          // ← was missing!
                ], ['%s', '%s', '%s', '%s']);

                set_transient('toonchat_last_toon_time', time(), 1200);
            }
        }
    }
}

    // Online users with new key format and color support
    $online_users = [];
    $results = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like('_transient_toonchat_presence_') . '%'));
    foreach ($results as $row) {
        $transient_key = str_replace('_transient_', '', $row->option_name);
        $time = (int)$row->option_value;
        if (time() - $time < 120) {
            if (strpos($transient_key, 'toonchat_presence_u') === 0) {
                $user_id = (int)substr($transient_key, strlen('toonchat_presence_u'));
                $user = get_user_by('id', $user_id);
                if ($user) {
                    $name = $user->display_name ?: $user->user_login;
                    $online_users[] = ['type' => 'user', 'name' => $name, 'user_id' => $user_id];
                }
            } elseif (strpos($transient_key, 'toonchat_presence_g') === 0) {
                $name = substr($transient_key, strlen('toonchat_presence_g'));
                $online_users[] = ['type' => 'guest', 'name' => $name];
            }
        }
    }
    $users_html = empty($online_users) ? '<p>No users online.</p>' : '';
    $online_users = array_unique($online_users, SORT_REGULAR);
    foreach ($online_users as $u) {
        $name = esc_html($u['name']);
        $class = '';
        $style = '';
        if ($u['type'] === 'user') {
            if (user_can($u['user_id'], 'edit_posts')) {
                $class = ' class="admin-name"';
            }
            $color_value = get_user_meta($u['user_id'], 'toonchat_name_color', true);
$style = '';

if ($color_value) {
    if ($color_value === 'rainbow') {
        // Static rainbow gradient
        $style = ' style="background: linear-gradient(to right, #ff0000, #ff7f00, #ffff00, #00ff00, #0000ff, #4b0082, #9400d3); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; color: transparent !important; font-weight: bold;"';
    } else {
        // Regular solid color
        $style = ' style="color: ' . esc_attr($color_value) . ' !important;"';
    }
}
        }
        $users_html .= '<p' . $class . $style . '>' . $name . '</p>';
    }

    // Jellybeans - real-time myCred sync
    $point_type = 'mycred_jellybean'; // CHANGE THIS TO YOUR EXACT POINT TYPE KEY IF EVER CHANGES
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

// ────────────────────────────────────────────────
// Build room-specific online users list (HTML)
// ────────────────────────────────────────────────
$online_users = [];

// A) People who sent messages in this room in last 15 min
$recent_senders = $wpdb->get_col($wpdb->prepare(
    "SELECT DISTINCT guest_id 
     FROM $table 
     WHERE room_id = %s 
     AND timestamp >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)",
    $room_id
));

foreach ($recent_senders as $sender) {
    $online_users[$sender] = true;
}

// B) Anyone with active presence in this specific room
$presence_prefix = '_transient_toonchat_presence_room_' . $room_id . '_';
$room_presence_keys = $wpdb->get_results($wpdb->prepare(
    "SELECT option_name 
     FROM $wpdb->options 
     WHERE option_name LIKE %s 
     AND option_value >= %d",
    $wpdb->esc_like($presence_prefix) . '%',
    time() - 900   // 15 minutes
));

foreach ($room_presence_keys as $row) {
    $sender = str_replace($presence_prefix, '', $row->option_name);
    $online_users[$sender] = true;
}

$users_html = '<p><strong>Online dockmates:</strong></p><ul style="margin:0; padding-left:20px;">';

if (empty($online_users)) {
    $users_html .= '<li>No one here yet...</li>';
} else {
    foreach (array_keys($online_users) as $u) {
        $display = esc_html($u);
        $class = '';

        if (strpos($u, '[Toon]') === 0) {
            $class = ' class="toon-name"';
            $display = str_replace('[Toon] ', '', $display);
        } else if (strpos($u, 'Guest_') !== 0) {  // rough logged-in check
            // Optional: add admin styling if needed
            if (user_can(get_user_by('login', $u), 'manage_options')) {
                $class = ' class="admin-name"';
            }
        }

        $users_html .= "<li$class>$display</li>";
    }
}
$users_html .= '</ul>';

    wp_send_json_success([
        'messages' => $html,
        'users_html' => $users_html,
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
  <?php $rooms = toonchat_get_rooms(); ?>
<div id="toonchat-room-bar" style="padding:8px; background:#1e40af; text-align:center;">
    <?php foreach ($rooms as $id => $name): ?>
        <button class="toonchat-room-btn" data-room="<?php echo esc_attr($id); ?>">
            <?php echo esc_html($name); ?>
        </button>
    <?php endforeach; ?>
</div>
  
<div id="toonchat-container">
    <div class="toonchat-layout">

        <!-- Online Toons (moves to top on mobile) -->
        <div class="toonchat-sidebar">
            <h3>Toons Online</h3>
            <div id="toonchat-users"></div>
        </div>

        <!-- Main Chat Area -->
        <div class="toonchat-main">
            <div id="toonchat-messages"></div>

            <!-- Input bar -->
<div class="toonchat-input-bar" style="position: relative;">
    <?php if ($is_authorized) { ?>
        <div class="admin-menu">
            <strong>Admin Menu</strong>
            <button id="toonchat-clear-chat">Clear Chat</button>
            <button id="toonchat-admin-link" onclick="window.location.href='<?php echo admin_url('admin.php?page=toonchat-settings'); ?>'">ToonChat Admin</button>
        </div>
    <?php } ?>

    <input id="toonchat-input" type="text" placeholder="Type your message..." maxlength="255">
    <button id="toonchat-shticker-button" type="button" title="Pick a shticker"></button>
    <div id="toonchat-shticker-picker" style="display: none;"></div>
    <button id="toonchat-send">Send</button>
</div>
        </div>
    </div>

    <!-- Bottom green section (already responsive) -->
    <div class="toonchat-footer">
        <p>Welcome, <?php echo esc_html(is_user_logged_in() ? wp_get_current_user()->display_name : $guest_id); ?></p>

        <div class="jellybean-jar">
            <img src="<?php echo esc_url(plugin_dir_url(__FILE__) . 'assets/jar.png'); ?>" alt="Jellybean Jar">
            <span id="toonchat-jellybean-count"><?php echo esc_html($jellybean_count); ?></span>
        </div>

        <?php if ($is_guest && $jellybean_count > 0) { ?>
            <p><a href="<?php echo esc_url(wc_get_page_permalink('myaccount')); ?>">Log in to claim your <?php echo esc_html($jellybean_count); ?> jellybeans!</a></p>
        <?php } else { ?>
            <a href="<?php echo esc_url($shop_url); ?>">Redeem Jellybeans</a>
        <?php } ?>

        <div id="toonchat-reward-log">
            <p><strong>Recent Jellybean Rewards:</strong></p>
            <br><ul id="toonchat-reward-log-list"></ul>
        </div>
    </div>
</div>

     <style>
    #toonchat-container {
        max-width: 960px;
        margin: 20px auto;
        border: 4px solid #fcd34d;
        border-radius: 12px;
        background: #2563eb;
        font-family: 'Comic Sans MS', cursive, sans-serif;
        overflow: hidden;
        color: #000;
    }

    .toonchat-layout {
        display: flex;
        flex-direction: row;
        height: 640px;
    }

    .toonchat-sidebar {
        width: 22%;
        min-width: 180px;
        background: #f3f4f6;
        padding: 16px;
        border-right: 1px solid #d1d5db;
        overflow-y: auto;
    }

    .toonchat-sidebar h3 {
        font-weight: bold;
        font-size: 1.25rem;
        margin-bottom: 4px;
        line-height: 1.2;
        text-align: center;
        color: #111827;
    }

    .toonchat-main {
        flex: 1;
        display: flex;
        flex-direction: column;
    }

    #toonchat-messages {
    flex: 1;
    padding: 16px;
    overflow-y: auto;
    background: white;
    color: black;
    position: relative; /* anchor for banner overlay */
}
    .toonchat-input-bar {
        padding: 12px 16px;
        border-top: 4px solid #fcd34d;
        background: #2563eb;
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }

    .admin-menu {
        min-width: 160px;
        background: #1e40af;
        color: white;
        padding: 8px;
        border-radius: 8px;
        text-align: center;
    }

    .admin-menu button {
        width: 100%;
        margin-bottom: 8px;
        padding: 10px;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-size: 1rem;
    }

    #toonchat-clear-chat { background: #ef4444; color: white; }
    #toonchat-admin-link  { background: #3b82f6; color: white; }

    #toonchat-input {
        flex: 1;
        padding: 12px;
        border: 2px solid #1f2937;
        border-radius: 8px;
        background: #fefcbf;
        color: black;
        font-size: 1.1rem;
        min-width: 200px;
    }

    #toonchat-shticker-button {
        width: 64px;
        height: 64px;
        background: url('<?php echo plugins_url('assets/shtickerbook.png', __FILE__); ?>') center/cover no-repeat;
        border: none;
        cursor: pointer;
    }
/* ROOM BUTTONS – now mobile-friendly + active highlight */
.toonchat-room-btn {
    background: #1e40af;
    color: white;
    border: 3px solid #fcd34d;
    padding: 10px 18px;
    margin: 4px;
    font-size: 1.05rem;
    border-radius: 10px;
    cursor: pointer;
    font-weight: bold;
}
.toonchat-room-btn.active {
    background: #fcd34d;
    color: #1e40af;
    border-color: #1e40af;
}

/* Mobile – make sure they wrap and are easy to tap */
@media (max-width: 768px) {
    #toonchat-room-bar {
        padding: 12px !important;
        display: flex !important;
        flex-wrap: wrap !important;
        justify-content: center !important;
        gap: 6px !important;
    }
    .toonchat-room-btn {
        padding: 8px 14px;
        font-size: 1rem;
        min-width: 110px;
    }
}

   /* ────────────────────────────────────────────────
   SHTICKER PICKER – fixed grid for both desktop + mobile
───────────────────────────────────────────────── */
.toonchat-input-bar {
    position: relative;
}

#toonchat-shticker-picker {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    margin: 6px 12px 0 12px;
    display: none;                     /* start hidden everywhere */
    grid-template-columns: repeat(auto-fit, minmax(48px, 1fr));
    gap: 6px;
    background: white;
    padding: 8px;
    border: 4px solid #fcd34d;
    border-radius: 12px;
    box-shadow: 0 6px 16px rgba(0,0,0,0.35);
    z-index: 100;
    max-height: 320px;
    overflow-y: auto;
}

/* Desktop grid should be visible when toggled */
#toonchat-shticker-picker[style*="display: grid"],
#toonchat-shticker-picker[style*="display: block"] {
    display: grid !important;
}

#toonchat-shticker-picker button {
    padding: 3px;
    background: none;
    border: none;
    cursor: pointer;
    display: flex;               
    align-items: center;
    justify-content: center;
    width: 54px;
    height: 54px;
    box-sizing: border-box;
}

#toonchat-shticker-picker img {
    width: 46px !important;
    height: 46px !important;
    margin: 0 !important;
    padding: 0 !important;
    object-fit: contain;
    display: block;
}

  #toonchat-reward-log {
        margin-top: 12px;
        font-size: 0.875rem;
        background: #22c55e;
        color: black;
        padding: 12px;
        border-radius: 8px;
        text-align: left;
    }

/* ────────────────────────────────────────
   MOBILE – centered popup + force visibility
───────────────────────────────────────── */
    #toonchat-shticker-picker {
        position: fixed !important;
        top: 70% !important;   /* centers vertically – adjust 40%–75% if needed */
        left: 50% !important;
        transform: translate(-50%, -50%) !important;
        width: 90vw !important;
        max-width: 300px !important;
        max-height: 40vh !important;
        min-height: 140px !important;       /* prevents tiny empty box */
        margin: 0 !important;
        padding: 6px !important;
        gap: 5px !important;
        z-index: 9999 !important;           /* on top of everything */
        box-shadow: 0 10px 30px rgba(0,0,0,0.5) !important;
    }

    #toonchat-shticker-picker button {
        width: 32px;
        height: 32px;
    }

    #toonchat-shticker-picker img {
        width: 48px !important;
        height: 48px !important;
    }

    #toonchat-send {
        background: #dc2626;
        color: white;
        padding: 12px 24px;
        border-radius: 9999px;
        font-weight: bold;
        font-size: 1.1rem;
        cursor: pointer;
        white-space: nowrap;
    }

.admin-menu {
    min-width: 160px;
    flex-shrink: 0;
}
    .toonchat-footer {
        background: #7c3aed;
        color: white;
        padding: 16px;
        text-align: center;
    }

    .jellybean-jar {
        position: relative;
        width: 96px;
        height: 96px;
        margin: 8px auto;
    }

    .jellybean-jar img {
        width: 100%;
        height: 100%;
        object-fit: contain;
    }

    #toonchat-jellybean-count {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        font-size: 2.2em;
        font-weight: bold;
        color: #fcd34d;
        text-shadow: 2px 2px 4px #000;
    }

  
    /* ────────────────────────────────────────
       MOBILE LAYOUT ─ stack sidebar on top
    ──────────────────────────────────────── */
    @media (max-width: 768px) {
        .toonchat-layout {
            flex-direction: column;
            height: auto;
            min-height: 500px;
        }

        .toonchat-sidebar {
            width: 100%;
            min-width: auto;
            border-right: none;
            border-bottom: 1px solid #d1d5db;
            max-height: 220px;          /* ← prevents sidebar from eating whole screen */
            overflow-y: auto;
        }

        .toonchat-main {
            flex: none;
        }

        #toonchat-messages {
            min-height: 350px;          /* give chat decent height on phones */
            max-height: 55vh;           /* but don't let it go crazy */
            overflow-y: auto;
        }

        .toonchat-input-bar {
            flex-wrap: wrap;
            gap: 8px;
            padding: 10px;
        }

        #toonchat-input {
            font-size: 1.1rem;
            padding: 10px;
        }

        #toonchat-shticker-button {
            width: 60px;
            height: 60px;
        }

        #toonchat-send {
            padding: 10px 20px;
            font-size: 1rem;
        }
   }

 /* Admin names in sidebar – dark green */

           #toonchat-users .admin-name {
           color: #166534 !important;
         }

        /* Admin sender names in main chat – dark green */
        #toonchat-messages .admin-sender strong {
        color: #166534 !important;
        }

        /* Safety: make sure normal message text is always black */
         #toonchat-messages p {
         color: #000000;
    }

        /* Optional – but good to have: default sender names black */
        #toonchat-messages strong {
        color: #000000;
}
            #toonchat-users {
            font-weight: bold;
            color: #000000;          /* default = black for everyone */

        }
            #toonchat-users p {
            margin: 3px 0 !important;
            line-height: 1.3 !important;
        }

    /* Keep your existing message/shticker/delete styles here */
    .shticker { width: 32px !important; height: 32px !important; vertical-align: middle !important; }
    #toonchat-messages p { margin: 2px 0; padding: 6px 12px; background: #f9f9f9; border-radius: 8px; position: relative; color: #000 !important; }
    .delete-msg-btn { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); color: #ef4444; font-size: 16px; cursor: pointer; }
    /* ... keep your admin color, rainbow, etc. rules ... */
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

// Click on purple easter egg phrase → insert into chat input
messagesContainer.addEventListener('click', function(e) {
    // Check if we clicked inside a purple strong tag
    let target = e.target.closest('strong[style*="color:#9333ea"]');
    if (!target) return;

    const phrase = target.textContent.trim();           // e.g. [super secret code]
    const cleanPhrase = phrase.replace(/^\[|\]$/g, ''); // remove [ ] if you want just the words

    const input = document.getElementById('toonchat-input');
    if (!input) return;

    // Insert at cursor or append
    if (document.activeElement === input) {
        // Insert at cursor position
        const start = input.selectionStart;
        const end = input.selectionEnd;
        input.value = input.value.substring(0, start) +
                      cleanPhrase + " " +
                      input.value.substring(end);
        input.selectionStart = input.selectionEnd = start + cleanPhrase.length + 1;
    } else {
        // Just append if input not focused
        input.value = (input.value + " " + cleanPhrase).trimStart();
    }

    input.focus(); // bring focus to input
});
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

// ────────────────────────────────────────────────
// SHORTCODE: [online_toons] – with toon heads, admin green, sorted, exclusions
// ────────────────────────────────────────────────
add_shortcode('online_toons', 'ddock_online_toons_shortcode');

function ddock_online_toons_shortcode($atts) {
    $atts = shortcode_atts([
        'show_most_ever' => 'yes',
        'show_colors'    => 'yes',
        'max_height'     => '300px',
        'title'          => 'Toons Online Now',
        'exclude'        => 'dmadmin',          // comma-separated usernames to hide
        'default_toon'   => '',                       // optional: full URL to fallback toon head PNG
    ], $atts, 'online_toons');

    // Prepare exclusions
    $exclude_list = array_map('trim', explode(',', strtolower($atts['exclude'])));

    // ── Gather online users ──
    global $wpdb;
    $registered = [];
    $guests     = [];

    // 1. Presence transients (last ~3 min)
    $presence_keys = $wpdb->get_results(
        "SELECT option_name, option_value 
         FROM $wpdb->options 
         WHERE option_name LIKE '_transient_toonchat_presence_%' 
           AND option_value + 0 > " . (time() - 180)
    );

    foreach ($presence_keys as $row) {
        $key = str_replace('_transient_', '', $row->option_name);

        if (strpos($key, 'toonchat_presence_u') === 0) {
            $uid = (int) substr($key, 21);
            $user = get_user_by('id', $uid);
            if ($user) {
                $name = $user->display_name ?: $user->user_login;
                $lower_name = strtolower($name);
                if (in_array($lower_name, $exclude_list)) continue;

                $registered[$name] = [
                    'name'     => $name,
                    'user_id'  => $uid,
                    'is_guest' => false,
                    'is_admin' => user_can($uid, 'edit_posts'),
                ];
            }
        } elseif (strpos($key, 'toonchat_presence_g') === 0) {
            $gname = substr($key, 22);
            $lower_gname = strtolower($gname);
            if (in_array($lower_gname, $exclude_list)) continue;
            if (strpos($gname, 'Guest_') === 0) {
                $guests[$gname] = [
                    'name'     => $gname,
                    'is_guest' => true,
                    'is_admin' => false,
                ];
            }
        }
    }

    // 2. Recent message senders as fallback
    $recent_senders = $wpdb->get_col(
        "SELECT DISTINCT guest_id 
         FROM {$wpdb->prefix}toonchat_messages 
         WHERE timestamp > DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
    );

    foreach ($recent_senders as $sender) {
        $lower_sender = strtolower($sender);
        if (in_array($lower_sender, $exclude_list)) continue;

        if (strpos($sender, 'Guest_') === 0) {
            if (!isset($guests[$sender])) {
                $guests[$sender] = ['name' => $sender, 'is_guest' => true, 'is_admin' => false];
            }
        } else {
            $user = get_user_by('login', $sender);
            if ($user && !isset($registered[$user->display_name ?: $user->user_login])) {
                $name = $user->display_name ?: $user->user_login;
                $registered[$name] = [
                    'name'     => $name,
                    'user_id'  => $user->ID,
                    'is_guest' => false,
                    'is_admin' => user_can($user->ID, 'edit_posts'),
                ];
            }
        }
    }

    // Sort: registered alphabetical → guests alphabetical
    ksort($registered);
    ksort($guests);
    $online = array_merge($registered, $guests);

    $count = count($online);

    // Most ever
    $most_ever = (int) get_option('ddock_most_online_ever', $count);
    if ($count > $most_ever) {
        update_option('ddock_most_online_ever', $count);
        $most_ever = $count;
    }

    // ── HTML output ──
    $out  = '<div class="online-toons-box" style="font-family: \'Comic Sans MS\', cursive, sans-serif; background: #fffbeb; border: 4px solid #fcd34d; border-radius: 12px; padding: 14px 18px; box-shadow: 0 4px 14px rgba(0,0,0,0.15); max-width: 320px; margin: 1.5rem auto;">';

    $out .= '<h3 style="margin:0 0 12px; text-align:center; color:#1e40af; font-size:1.45rem; text-shadow:1px 1px 0 #fcd34d;">' 
         . esc_html($atts['title']) . ' <span style="color:#dc2626; font-weight:bold;">' . $count . '</span></h3>';

    $out .= '<div style="max-height:' . esc_attr($atts['max_height']) . '; overflow-y:auto; padding-right:8px; scrollbar-width:thin; scrollbar-color:#fcd34d #fef9c4;">';
    $out .= '<ul style="margin:0; padding:0; list-style:none; font-size:1.08rem; line-height:1.45;">';

    if (empty($online)) {
        $out .= '<li style="color:#6b7280; font-style:italic; text-align:center; padding:8px 0;">No toons in the dock right now…</li>';
    } else {
        foreach ($online as $u) {
            $name     = esc_html($u['name']);
            $avatar   = '';
            $color_style = '';
            $extra_class = '';

           // Avatar / toon head
if (!$u['is_guest'] && $u['user_id']) {
    // Try user avatar first
    $avatar_url = get_avatar_url($u['user_id'], [
        'size'    => 48,
        'default' => '404'   // ← Critical: Ask Gravatar to return 404 if no real avatar exists
    ]);

    if ($avatar_url) {
        // Test if it's actually a real image (optional but reliable)
        $headers = @get_headers($avatar_url);
        if ($headers && strpos($headers[0], '200') !== false) {
            $avatar = '<img src="' . esc_url($avatar_url) . '" alt="' . esc_attr($name) . '" style="width:28px; height:28px; border-radius:50%; vertical-align:middle; margin-right:8px; border:2px solid #fcd34d; object-fit:cover;">';
        } else {
            $avatar_url = false; // fallback below
        }
    }

    // If no real avatar (or 404 from Gravatar), use your custom toon head
    if (!$avatar_url || !$avatar) {
        $default = $atts['default_toon'] ?: plugin_dir_url(__FILE__) . 'assets/default-toon-head.png';
        if ($default && file_exists(str_replace(plugin_dir_url(__FILE__), plugin_dir_path(__FILE__), $default))) {
            $avatar = '<img src="' . esc_url($default) . '" alt="Toon" style="width:28px; height:28px; border-radius:50%; vertical-align:middle; margin-right:8px; border:2px solid #fcd34d;">';
        } else {
            $avatar = '• '; // ultimate fallback
        }
    }
} else {
    // Guests always get the default toon head (no Gravatar attempt)
    $default = $atts['default_toon'] ?: plugin_dir_url(__FILE__) . 'assets/default-toon-head.png';
    if ($default && file_exists(str_replace(plugin_dir_url(__FILE__), plugin_dir_path(__FILE__), $default))) {
        $avatar = '<img src="' . esc_url($default) . '" alt="Toon" style="width:28px; height:28px; border-radius:50%; vertical-align:middle; margin-right:8px; border:2px solid #fcd34d;">';
    } else {
        $avatar = '• ';
    }
}

            // Name color logic
            if ($atts['show_colors'] === 'yes') {
                if ($u['is_admin']) {
                    $color_style = 'color:#166534 !important; font-weight:bold;'; // matches your chat's admin green
                    $extra_class = 'admin-name';
                } elseif (!$u['is_guest']) {
                    $color_val = get_user_meta($u['user_id'], 'toonchat_name_color', true);
                    if ($color_val) {
                        if ($color_val === 'rainbow') {
                            $color_style = 'background: linear-gradient(to right, #ff0000, #ff7f00, #ffff00, #00ff00, #0000ff, #4b0082, #9400d3); -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text; color:transparent !important; font-weight:bold;';
                        } else {
                            $color_style = 'color:' . esc_attr($color_val) . ' !important; font-weight:bold;';
                        }
                    }
                } else {
                    // Guests = dark gray
                    $color_style = 'color:#444444;';
                }
            }

            $out .= '<li class="' . $extra_class . '" style="padding:4px 0; ' . $color_style . '">';
            $out .= $avatar . $name;
            $out .= '</li>';
        }
    }

    $out .= '</ul></div>';

    if (strtolower($atts['show_most_ever']) === 'yes') {
        $out .= '<div style="margin-top:12px; text-align:center; font-size:0.95rem; color:#1e40af; font-weight:bold;">';
        $out .= 'Most ever splashing at once: <span style="color:#dc2626;">' . $most_ever . '</span>';
        $out .= '</div>';
    }

    $out .= '</div>';

    return $out;
}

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
function toonchat_enqueue_google_fonts() {
    // Only on pages where the shortcode is used (optional but cleaner)
    // global $post;
    // if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'toonchat' ) ) return;

    wp_enqueue_style(
        'toonchat-comic-sans',
        'https://fonts.googleapis.com/css2?family=Comic+Sans+MS:wght@400;700&display=swap',
        [],
        null
    );

    // Optional: add preconnects (very small benefit, but correct)
    add_action('wp_head', function() {
        echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
        echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    }, 5);
}
add_action('wp_enqueue_scripts', 'toonchat_enqueue_google_fonts');

// New: Handle name color on WooCommerce order completion
function toonchat_handle_order_completed($order_id) {
    $order = wc_get_order($order_id);
    if (!$order) return;

    $user_id = $order->get_user_id();
    if (!$user_id) return; // Only for logged-in users

    $items = $order->get_items();
    foreach ($items as $item) {
        $product_id = $item->get_product_id();

        $color = '';
        if ($product_id == 1988) {          
            $color = '#0000FF';
        } elseif ($product_id == 2009) {    
            $color = '#FF0000';
        } elseif ($product_id == 2040) {     
            delete_user_meta($user_id, 'toonchat_name_color');
            continue;
        } elseif ($product_id == 2032) {    
            update_user_meta($user_id, 'toonchat_name_color', 'rainbow');
            continue;  // We handle rainbow specially below
        }

        // Normal solid colors
        if ($color) {
            update_user_meta($user_id, 'toonchat_name_color', $color);
        }
    }
}
add_action('woocommerce_order_status_completed', 'toonchat_handle_order_completed');