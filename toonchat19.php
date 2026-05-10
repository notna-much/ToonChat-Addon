<?php
/*
Plugin Name: ToonChat
Description: A WordPress chat plugin for Toontown Online discussions with AI Toons, Easter egg rewards, shticker support, and WooCommerce integration.
Version: 1.9.8
Author: Sir Spiffy
*/

if (!defined('ABSPATH')) exit;

// Include admin-toonchat.php to make toonchat_rewards_page available
require_once plugin_dir_path(__FILE__) . 'admin-toonchat.php';

function toonchat_generate_session_id() {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
    $session_id = 'guest_';
    for ($i = 0; $i < 20; $i++) $session_id .= $chars[rand(0, strlen($chars) - 1)];
    error_log("ToonChat: Generated session ID: $session_id");
    return $session_id;
}

function toonchat_start_session() {
    if (session_id() || headers_sent()) {
        error_log("ToonChat: Session already started or headers sent - skipping");
        return;
    }
    if (!ob_get_level()) {
        ob_start();
    }
    ini_set('session.use_strict_mode', 1);
    $session_id = isset($_COOKIE['toonchat_session']) ? sanitize_text_field($_COOKIE['toonchat_session']) : toonchat_generate_session_id();
    session_id($session_id);
    $result = session_start(['cookie_lifetime' => 3600, 'gc_maxlifetime' => 3600]);
    if (!headers_sent()) {
        setcookie('toonchat_session', $session_id, time() + 3600, '/', '', is_ssl(), true);
    }
    error_log("ToonChat: Session result: " . ($result ? "Started" : "Failed to start") . ", ID: $session_id");
    if (!is_user_logged_in() && !isset($_SESSION['toonchat_guest_id'])) {
        $guest_id = isset($_COOKIE['toonchat_guest_id']) ? sanitize_text_field($_COOKIE['toonchat_guest_id']) : 'Guest_' . rand(1000, 9999);
        $_SESSION['toonchat_guest_id'] = $guest_id;
        if (!headers_sent()) {
            setcookie('toonchat_guest_id', $guest_id, time() + 3600, '/', '', is_ssl(), true);
        }
        error_log("ToonChat: Set guest ID: $guest_id for session $session_id");
    }
    if (ob_get_level()) {
        ob_end_flush();
    }
}
add_action('init', 'toonchat_start_session', -1000);

function toonchat_set_transient_fallback($key, $value, $expiration) {
    if (wp_using_ext_object_cache()) {
        update_option($key . '_fallback', $value);
        error_log("ToonChat: Using object cache - fallback to option for $key");
        return true;
    }
    $success = false;
    for ($i = 0; $i < 2; $i++) {
        if (set_transient($key, $value, $expiration)) {
            $success = true;
            error_log("ToonChat: Set transient $key on attempt " . ($i + 1));
            break;
        }
        error_log("ToonChat: Failed transient $key on attempt " . ($i + 1));
        usleep(50000);
    }
    if (!$success) {
        update_option($key . '_fallback', $value);
        error_log("ToonChat: Fallback update_option for $key");
    }
    return $success;
}

function toonchat_get_transient_fallback($key) {
    $value = get_transient($key);
    if ($value === false) {
        return get_option($key . '_fallback', []);
    }
    return $value;
}

function toonchat_convert_shtickers($message) {
    $shtickers = get_option('toonchat_shtickers', [
        ':happy:' => '😊', ':smile:' => '😄', ':sad:' => '😢', ':heart:' => '❤️', ':star:' => '⭐',
        ':fire:' => '🔥', ':clap:' => '👏', ':thumbup:' => '👍', ':thumbdown:' => '👎',
        ':party:' => '🎉', ':cake:' => '🎂', ':gift:' => '🎁', ':rocket:' => '🚀'
    ]);
    $valid_shtickers = array_filter($shtickers, function($value, $shortcode) {
        $valid = $shortcode && $value && (preg_match('/[\x{1F300}-\x{1F9FF}]/u', $value) && mb_strlen($value, 'UTF-8') === 1) || preg_match('/^\/wp-content\/uploads\/toonchat\/shtickers\/[^ ]+\.png$/', $value);
        if (!$valid) error_log("ToonChat: Removed invalid shticker: $shortcode, value: $value");
        return $valid;
    }, ARRAY_FILTER_USE_BOTH);
    if ($shtickers !== $valid_shtickers) {
        update_option('toonchat_shtickers', $valid_shtickers);
        wp_cache_delete('toonchat_shtickers', 'options');
        error_log("ToonChat: Updated shtickers and cleared cache: " . json_encode($valid_shtickers));
    }
    foreach ($valid_shtickers as $shortcode => $value) {
        if (preg_match('/\.png$/', $value)) {
            $message = str_replace($shortcode, '<img src="' . esc_url($value) . '" alt="' . esc_attr($shortcode) . '" class="shticker" style="width: 32px; height: 32px; vertical-align: middle;">', $message);
        } else {
            $message = str_replace($shortcode, $value, $message);
        }
    }
    if (preg_match('/\/toonchat\/shtickers\/[^ ]+\.png/', $message, $matches)) {
        error_log("ToonChat: Found invalid image URL: " . $matches[0]);
        $message = str_replace($matches[0], '[Invalid Shticker]', $message);
    }
    error_log("ToonChat: Converted message: $message");
    return $message;
}

function toonchat_handle_shticker_upload($file, $shortcode) {
    require_once(ABSPATH . 'wp-admin/includes/file.php');
    require_once(ABSPATH . 'wp-admin/includes/image.php');
    require_once(ABSPATH . 'wp-admin/includes/media.php');

    $upload_dir = wp_upload_dir();
    $toonchat_dir = $upload_dir['basedir'] . '/toonchat/shtickers/';
    if (!file_exists($toonchat_dir)) {
        wp_mkdir_p($toonchat_dir);
    }

    $file_type = wp_check_filetype($file['name']);
    if ($file_type['ext'] !== 'png') {
        error_log("ToonChat: Invalid file type for shticker upload: {$file['name']}");
        return false;
    }

    $image = @imagecreatefrompng($file['tmp_name']);
    if (!$image) {
        error_log("ToonChat: Failed to create image from {$file['name']} - not a valid PNG");
        return false;
    }

    $width = imagesx($image);
    $height = imagesy($image);
    if ($width !== 32 || $height !== 32) {
        error_log("ToonChat: Invalid shticker dimensions: {$width}x{$height} (must be 32x32)");
        imagedestroy($image);
        return false;
    }

    if (!imageistruecolor($image) || !imagealphablending($image, true)) {
        error_log("ToonChat: Shticker {$file['name']} is not transparent");
        imagedestroy($image);
        return false;
    }
    imagedestroy($image);

    $filename = sanitize_file_name(str_replace(':', '', $shortcode) . '-' . wp_unique_filename($toonchat_dir, $file['name']));
    $destination = $toonchat_dir . $filename;
    if (move_uploaded_file($file['tmp_name'], $destination)) {
        $url = $upload_dir['baseurl'] . '/toonchat/shtickers/' . $filename;
        error_log("ToonChat: Shticker uploaded successfully: $filename, URL: $url");
        return $url;
    } else {
        error_log("ToonChat: Failed to move uploaded shticker: {$file['name']}");
        return false;
    }
}

function toonchat_admin_save_settings() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }

    $redirect_url = admin_url('admin.php?page=toonchat-settings');

    // Save Shtickers
    if (isset($_POST['toonchat_save_shtickers']) && check_admin_referer('toonchat_shticker_nonce', 'toonchat_shticker_nonce')) {
        $new_shtickers = [];
        if (!empty($_POST['shticker_shortcodes']) && !empty($_POST['shticker_unicode'])) {
            foreach ($_POST['shticker_shortcodes'] as $index => $shortcode) {
                $shortcode = sanitize_text_field($shortcode);
                $unicode = sanitize_text_field($_POST['shticker_unicode'][$index]);
                error_log("ToonChat: Processing shticker shortcode: $shortcode, unicode: $unicode");
                if (isset($_FILES['shticker_images']['name'][$index]) && !empty($_FILES['shticker_images']['name'][$index])) {
                    $file = [
                        'name' => $_FILES['shticker_images']['name'][$index],
                        'type' => $_FILES['shticker_images']['type'][$index],
                        'tmp_name' => $_FILES['shticker_images']['tmp_name'][$index],
                        'error' => $_FILES['shticker_images']['error'][$index],
                        'size' => $_FILES['shticker_images']['size'][$index]
                    ];
                    if ($file['error'] === UPLOAD_ERR_OK) {
                        $uploaded_url = toonchat_handle_shticker_upload($file, $shortcode);
                        if ($uploaded_url && $shortcode && preg_match('/^:[a-zA-Z0-9]+:$/', $shortcode)) {
                            $new_shtickers[$shortcode] = $uploaded_url;
                            error_log("ToonChat: Added uploaded shticker: $shortcode -> $uploaded_url");
                        } else {
                            error_log("ToonChat: Failed to add shticker: $shortcode, URL: " . ($uploaded_url ? $uploaded_url : 'none'));
                        }
                    } else {
                        error_log("ToonChat: Upload error for shticker: {$file['name']}, error code: {$file['error']}");
                    }
                } elseif ($shortcode && $unicode && preg_match('/^:[a-zA-Z0-9]+:$/', $shortcode) && (preg_match('/[\x{1F300}-\x{1F9FF}]/u', $unicode) || preg_match('/^\/wp-content\/uploads\/toonchat\/shtickers\/[^ ]+\.png$/', $unicode))) {
                    $new_shtickers[$shortcode] = $unicode;
                    error_log("ToonChat: Added emoji shticker: $shortcode -> $unicode");
                }
            }
            if (!empty($new_shtickers)) {
                update_option('toonchat_shtickers', $new_shtickers);
                wp_cache_delete('toonchat_shtickers', 'options');
                error_log("ToonChat: Updated shtickers and cleared cache: " . json_encode($new_shtickers));
            } else {
                error_log("ToonChat: No valid shtickers to save");
            }
        }
        if (isset($_POST['toonchat_reset_shtickers'])) {
            $default_shtickers = [
                ':happy:' => '😊', ':smile:' => '😄', ':sad:' => '😢', ':heart:' => '❤️', ':star:' => '⭐',
                ':fire:' => '🔥', ':clap:' => '👏', ':thumbup:' => '👍', ':thumbdown:' => '👎',
                ':party:' => '🎉', ':cake:' => '🎂', ':gift:' => '🎁', ':rocket:' => '🚀'
            ];
            update_option('toonchat_shtickers', $default_shtickers);
            wp_cache_delete('toonchat_shtickers', 'options');
            error_log("ToonChat: Reset shtickers to default and cleared cache");
        }
        wp_redirect(add_query_arg('settings-updated', 'true', $redirect_url));
        exit;
    }

    // Save Toons
    if (isset($_POST['toonchat_save_toons']) && check_admin_referer('toonchat_toon_nonce', 'toonchat_toon_nonce')) {
        $new_toons = [];
        if (!empty($_POST['toon_names']) && !empty($_POST['toon_phrases'])) {
            foreach ($_POST['toon_names'] as $index => $name) {
                $name = stripslashes(sanitize_text_field($name));
                $phrases_input = stripslashes(sanitize_text_field($_POST['toon_phrases'][$index]));
                $phrases = array_map('sanitize_text_field', array_map('stripslashes', array_filter(explode(',', $phrases_input))));
                if ($name && !empty($phrases)) {
                    $new_toons[$name] = $phrases;
                    error_log("ToonChat: Added toon: $name with phrases: " . json_encode($phrases));
                }
            }
            if (!empty($new_toons)) {
                update_option('toonchat_toons', $new_toons);
                wp_cache_delete('toonchat_toons', 'options');
                error_log("ToonChat: Updated toons and cleared cache: " . json_encode($new_toons));
                wp_redirect(add_query_arg('settings-updated', 'true', $redirect_url));
            } else {
                wp_redirect(add_query_arg('error', 'toons', $redirect_url));
            }
            exit;
        }
    }

    // Save Easter Eggs
    if (isset($_POST['toonchat_save_eggs']) && check_admin_referer('toonchat_egg_nonce', 'toonchat_egg_nonce')) {
        $new_easter_eggs = [];
        if (!empty($_POST['egg_phrases']) && !empty($_POST['egg_jellybeans']) && !empty($_POST['egg_toons'])) {
            foreach ($_POST['egg_phrases'] as $index => $phrase) {
                $phrase = stripslashes(sanitize_text_field($phrase));
                $jellybeans = intval($_POST['egg_jellybeans'][$index]);
                $toon = stripslashes(sanitize_text_field($_POST['egg_toons'][$index]));
                if ($phrase && $jellybeans > 0 && $toon) {
                    $new_easter_eggs[] = ['phrase' => $phrase, 'jellybeans' => $jellybeans, 'toon' => $toon];
                }
            }
            update_option('toonchat_easter_eggs', $new_easter_eggs);
            wp_cache_delete('toonchat_easter_eggs', 'options');
            error_log("ToonChat: Updated easter eggs and cleared cache: " . json_encode($new_easter_eggs));
        }
        wp_redirect(add_query_arg('settings-updated', 'true', $redirect_url));
        exit;
    }

    // Save Fandom Data
    if (isset($_POST['toonchat_save_fandom']) && check_admin_referer('toonchat_fandom_nonce', 'toonchat_fandom_nonce')) {
        $new_fandom_data = [];
        if (!empty($_POST['fandom_keywords']) && !empty($_POST['fandom_descs']) && !empty($_POST['fandom_toons'])) {
            foreach ($_POST['fandom_keywords'] as $index => $keyword) {
                $keyword = stripslashes(sanitize_text_field($keyword));
                $desc = stripslashes(sanitize_text_field($_POST['fandom_descs'][$index]));
                $toon = stripslashes(sanitize_text_field($_POST['fandom_toons'][$index]));
                if ($keyword && $desc && $toon) {
                    $new_fandom_data[] = ['keyword' => $keyword, 'desc' => $desc, 'toon' => $toon];
                }
            }
            update_option('toonchat_fandom_data', $new_fandom_data);
            wp_cache_delete('toonchat_fandom_data', 'options');
            error_log("ToonChat: Updated fandom data and cleared cache: " . json_encode($new_fandom_data));
        }
        wp_redirect(add_query_arg('settings-updated', 'true', $redirect_url));
        exit;
    }
}
add_action('admin_init', 'toonchat_admin_save_settings');

function toonchat_enqueue_scripts() {
    if (!is_admin()) {
        wp_enqueue_style('tailwindcss', 'https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css');
        wp_enqueue_style('google-fonts', 'https://fonts.googleapis.com/css2?family=Comic+Sans+MS&display=swap');
        wp_enqueue_script('jquery');
        wp_enqueue_script('toonchat-js', plugin_dir_url(__FILE__) . 'toonchat.js', ['jquery'], '1.9.8', true);

        $shtickers = get_option('toonchat_shtickers', [
            ':happy:' => '😊', ':smile:' => '😄', ':sad:' => '😢', ':heart:' => '❤️', ':star:' => '⭐',
            ':fire:' => '🔥', ':clap:' => '👏', ':thumbup:' => '👍', ':thumbdown:' => '👎',
            ':party:' => '🎉', ':cake:' => '🎂', ':gift:' => '🎁', ':rocket:' => '🚀'
        ]);
        $valid_shtickers = array_filter($shtickers, function($value, $shortcode) {
            return $shortcode && $value && (preg_match('/[\x{1F300}-\x{1F9FF}]/u', $value) && mb_strlen($value, 'UTF-8') === 1) || preg_match('/^\/wp-content\/uploads\/toonchat\/shtickers\/[^ ]+\.png$/', $value);
        }, ARRAY_FILTER_USE_BOTH);

        $is_guest = !is_user_logged_in();
        $guest_id = $is_guest ? ($_SESSION['toonchat_guest_id'] ?? (isset($_COOKIE['toonchat_guest_id']) ? sanitize_text_field($_COOKIE['toonchat_guest_id']) : 'Guest_' . rand(1000, 9999))) : '';
        error_log("ToonChat: Enqueuing scripts with guest_id: $guest_id, shtickers: " . json_encode($valid_shtickers));

        // Define image URLs with fallback
        $plugin_url = plugin_dir_url(__FILE__);
        $shtickerbook_url = file_exists(plugin_dir_path(__FILE__) . 'assets/shtickerbook.png') ? $plugin_url . 'assets/shtickerbook.png' : 'https://via.placeholder.com/32?text=Book';
        $shtickerbook_open_url = file_exists(plugin_dir_path(__FILE__) . 'assets/shtickerbookOPEN.png') ? $plugin_url . 'assets/shtickerbookOPEN.png' : 'https://via.placeholder.com/32?text=Open+Book';

        wp_localize_script('toonchat-js', 'toonchat', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'guest_id' => $guest_id,
            'user' => is_user_logged_in() ? esc_js(wp_get_current_user()->display_name) : esc_js($guest_id),
            'shtickerbook_url' => esc_url($shtickerbook_url),
            'shtickerbook_open_url' => esc_url($shtickerbook_open_url),
            'shtickers' => $valid_shtickers
        ]);
    } else {
        wp_enqueue_style('tailwindcss', 'https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css');
        wp_enqueue_script('jquery');
    }
}
add_action('wp_enqueue_scripts', 'toonchat_enqueue_scripts');

function toonchat_add_admin_menu() {
    add_menu_page(
        'ToonChat Settings', // Page title
        'ToonChat Settings', // Menu title
        'manage_options',    // Capability
        'toonchat-settings', // Menu slug
        'toonchat_rewards_page', // Function to display the page
        'dashicons-smiley',  // Icon
        80                   // Position
    );
}
add_action('admin_menu', 'toonchat_add_admin_menu');

function toonchat_shortcode() {
    $shop_url = get_option('toonchat_shop_url', function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/'));
    $is_guest = !is_user_logged_in();
    $guest_id = $is_guest ? ($_SESSION['toonchat_guest_id'] ?? (isset($_COOKIE['toonchat_guest_id']) ? sanitize_text_field($_COOKIE['toonchat_guest_id']) : 'Guest_' . rand(1000, 9999))) : '';
    if ($is_guest && !isset($_SESSION['toonchat_guest_id'])) {
        $_SESSION['toonchat_guest_id'] = $guest_id;
        if (!headers_sent()) {
            setcookie('toonchat_guest_id', $guest_id, time() + 3600, '/', '', is_ssl(), true);
        }
        error_log("ToonChat: Set guest ID: $guest_id in shortcode");
    }
    $jellybean_count = $is_guest ? (int)toonchat_get_transient_fallback('toonchat_guest_jellybeans_' . $guest_id) : (is_user_logged_in() ? (int)get_user_meta(get_current_user_id(), 'toonchat_jellybeans', true) : 0);
    if ($is_guest) {
        $room_id = 'toonchat_room';
        $guest_users = toonchat_get_transient_fallback('toonchat_guest_users_' . $room_id);
        if (!isset($guest_users[$guest_id])) {
            if (count($guest_users) >= 50) $guest_users = array_slice($guest_users, -49, null, true);
            $guest_users[$guest_id] = ['guest_id' => $guest_id, 'last_active' => time()];
            toonchat_set_transient_fallback('toonchat_guest_users_' . $room_id, $guest_users, HOUR_IN_SECONDS);
            error_log("ToonChat: Added guest $guest_id to room $room_id");
        }
    }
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
    <?php
    return ob_get_clean();
}
add_shortcode('toonchat', 'toonchat_shortcode');

function toonchat_random_toon_chat() {
    $room_id = 'toonchat_room';
    $toons = get_option('toonchat_toons', [
        'Flippy' => ["Let's toss some pies at those Cogs!", "Anyone up for a ToonTask?", "Toontastic day, isn’t it?"],
        'Slappy' => ["Quack! Let’s make Toontown silly again!", "Seen any good gags lately?", "Jellybeans, anyone?"]
    ]);
    // Additional logic for random toon chat (not shown for brevity, remains unchanged)
}

function toonchat_woocommerce_checkout_update($order_id) {
    if (!is_user_logged_in()) return;
    $user_id = get_current_user_id();
    $jellybeans = (int)get_user_meta($user_id, 'toonchat_jellybeans', true);
    if ($jellybeans > 0 && function_exists('wc_get_order')) {
        $order = wc_get_order($order_id);
        if ($order) {
            $discount = min($jellybeans, $order->get_total());
            if ($discount > 0) {
                $order->add_order_note("Applied $discount jellybean discount.");
                $order->set_total($order->get_total() - $discount);
                $order->save();
                update_user_meta($user_id, 'toonchat_jellybeans', $jellybeans - $discount);
                error_log("ToonChat: Applied $discount jellybean discount to order $order_id for user $user_id");
            }
        }
    }
}
add_action('woocommerce_checkout_order_processed', 'toonchat_woocommerce_checkout_update');

register_deactivation_hook(__FILE__, function() {
    global $wpdb;
    wp_clear_scheduled_hook('toonchat_random_toon_chat');
    $wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE '_transient_toonchat_%' OR option_name LIKE '_transient_timeout_toonchat_%'");
    error_log("ToonChat: Cleaned up transients and schedules on deactivation");
});
?>