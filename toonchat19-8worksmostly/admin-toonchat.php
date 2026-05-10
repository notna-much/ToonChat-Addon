<?php
if (!defined('ABSPATH')) exit;

function toonchat_rewards_page() {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');
    add_filter('nonce_life', function() { return 48 * HOUR_IN_SECONDS; });
    $shtickers = get_option('toonchat_shtickers', [
        ':happy:' => '😊', ':smile:' => '😄', ':sad:' => '😢', ':heart:' => '❤️', ':star:' => '⭐',
        ':fire:' => '🔥', ':clap:' => '👏', ':thumbup:' => '👍', ':thumbdown:' => '👎',
        ':party:' => '🎉', ':cake:' => '🎂', ':gift:' => '🎁', ':rocket:' => '🚀'
    ]);
    $toons = get_option('toonchat_toons', [
        'Flippy' => ['Let’s toss some pies at those Cogs!', 'Anyone up for a ToonTask?', 'Toontastic day, isn’t it?'],
        'Slappy' => ['Quack! Let’s make Toontown silly again!', 'Seen any good gags lately?', 'Jellybeans, anyone?']
    ]);
    $easter_eggs = get_option('toonchat_easter_eggs', [
        ['phrase' => 'gag me', 'jellybeans' => 5, 'toon' => 'Flippy'],
        ['phrase' => 'toon up', 'jellybeans' => 5, 'toon' => 'Slappy'],
        ['phrase' => 'cog buster', 'jellybeans' => 10, 'toon' => 'Flippy'],
        ['phrase' => 'silly meter', 'jellybeans' => 10, 'toon' => 'Slappy'],
        ['phrase' => 'toon resistance', 'jellybeans' => 15, 'toon' => 'Flippy'],
        ['phrase' => 'sellbot shutdown', 'jellybeans' => 20, 'toon' => 'Slappy']
    ]);
    $fandom_data = get_option('toonchat_fandom_data', [
        ['keyword' => 'toontown', 'desc' => 'Toontown Online was a 2003 MMORPG by Disney.', 'toon' => 'Flippy'],
        ['keyword' => 'cogs', 'desc' => 'Cogs are robot antagonists in Toontown.', 'toon' => 'Slappy']
    ]);

    if (isset($_POST['toonchat_save_settings']) && check_admin_referer('toonchat_settings_nonce', 'toonchat_settings_nonce')) {
        // Save Shtickers
        $new_shtickers = [];
        if (!empty($_POST['shticker_shortcodes']) && !empty($_POST['shticker_unicode'])) {
            foreach ($_POST['shticker_shortcodes'] as $index => $shortcode) {
                $shortcode = sanitize_text_field($shortcode);
                $unicode = sanitize_text_field($_POST['shticker_unicode'][$index]);
                if ($shortcode && $unicode && preg_match('/^:[a-zA-Z0-9]+:$/', $shortcode) && preg_match('/[\x{1F300}-\x{1F9FF}]/u', $unicode) && mb_strlen($unicode, 'UTF-8') === 1) {
                    $new_shtickers[$shortcode] = $unicode;
                }
            }
            update_option('toonchat_shtickers', $new_shtickers);
            error_log("ToonChat: Updated shtickers: " . json_encode($new_shtickers));
        }

        // Save Toons
        $new_toons = [];
        if (!empty($_POST['toon_names']) && !empty($_POST['toon_phrases'])) {
            foreach ($_POST['toon_names'] as $index => $name) {
                $name = sanitize_text_field($name);
                $phrases = array_map('sanitize_text_field', array_filter(explode(',', $_POST['toon_phrases'][$index])));
                if ($name && $phrases) {
                    $new_toons[$name] = $phrases;
                }
            }
            update_option('toonchat_toons', $new_toons);
            error_log("ToonChat: Updated toons: " . json_encode($new_toons));
        }

        // Save Easter Eggs
        $new_easter_eggs = [];
        if (!empty($_POST['egg_phrases']) && !empty($_POST['egg_jellybeans']) && !empty($_POST['egg_toons'])) {
            foreach ($_POST['egg_phrases'] as $index => $phrase) {
                $phrase = sanitize_text_field($phrase);
                $jellybeans = intval($_POST['egg_jellybeans'][$index]);
                $toon = sanitize_text_field($_POST['egg_toons'][$index]);
                if ($phrase && $jellybeans > 0 && $toon) {
                    $new_easter_eggs[] = ['phrase' => $phrase, 'jellybeans' => $jellybeans, 'toon' => $toon];
                }
            }
            update_option('toonchat_easter_eggs', $new_easter_eggs);
            error_log("ToonChat: Updated easter eggs: " . json_encode($new_easter_eggs));
        }

        // Save Fandom Data
        $new_fandom_data = [];
        if (!empty($_POST['fandom_keywords']) && !empty($_POST['fandom_descs']) && !empty($_POST['fandom_toons'])) {
            foreach ($_POST['fandom_keywords'] as $index => $keyword) {
                $keyword = sanitize_text_field($keyword);
                $desc = sanitize_text_field($_POST['fandom_descs'][$index]);
                $toon = sanitize_text_field($_POST['fandom_toons'][$index]);
                if ($keyword && $desc && $toon) {
                    $new_fandom_data[] = ['keyword' => $keyword, 'desc' => $desc, 'toon' => $toon];
                }
            }
            update_option('toonchat_fandom_data', $new_fandom_data);
            error_log("ToonChat: Updated fandom data: " . json_encode($new_fandom_data));
        }

        echo '<div class="updated"><p>Settings saved successfully.</p></div>';
        $shtickers = get_option('toonchat_shtickers', $shtickers);
        $toons = get_option('toonchat_toons', $toons);
        $easter_eggs = get_option('toonchat_easter_eggs', $easter_eggs);
        $fandom_data = get_option('toonchat_fandom_data', $fandom_data);
    }
    ?>
    <div class="wrap max-w-4xl mx-auto" style="font-family: 'Comic Sans MS', sans-serif;">
        <h1 class="text-3xl font-bold mb-4">ToonChat Rewards</h1>
        <form method="post" class="space-y-6">
            <?php wp_nonce_field('toonchat_settings_nonce', 'toonchat_settings_nonce'); ?>
            <!-- Shticker Management -->
            <div class="bg-white p-4 rounded-lg shadow border-2 border-yellow-400">
                <div class="flex justify-between items-center cursor-pointer" onclick="jQuery(this).next().slideToggle(); jQuery(this).find('span').toggleClass('rotate-180');">
                    <h2 class="text-xl font-bold">Shticker Management</h2>
                    <span class="text-2xl">▼</span>
                </div>
                <div class="mt-4">
                    <table class="wp-list-table widefat fixed striped">
                        <thead><tr><th>Shortcode</th><th>Emoji</th><th>Action</th></tr></thead>
                        <tbody id="shticker-table">
                            <?php foreach ($shtickers as $shortcode => $unicode): ?>
                                <tr>
                                    <td><input type="text" name="shticker_shortcodes[]" value="<?php echo esc_attr($shortcode); ?>" pattern="^:[a-zA-Z0-9]+:$" required class="w-full p-1 border"></td>
                                    <td><input type="text" name="shticker_unicode[]" value="<?php echo esc_attr($unicode); ?>" maxlength="4" required class="w-full p-1 border"></td>
                                    <td><button type="button" class="button remove-shticker">Remove</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="mt-2"><button type="button" id="add-shticker" class="button">Add Shticker</button></p>
                </div>
            </div>
            <!-- Toon Management -->
            <div class="bg-white p-4 rounded-lg shadow border-2 border-yellow-400">
                <div class="flex justify-between items-center cursor-pointer" onclick="jQuery(this).next().slideToggle(); jQuery(this).find('span').toggleClass('rotate-180');">
                    <h2 class="text-xl font-bold">Toon Management</h2>
                    <span class="text-2xl">▼</span>
                </div>
                <div class="mt-4">
                    <table class="wp-list-table widefat fixed striped">
                        <thead><tr><th>Toon Name</th><th>Phrases (comma-separated)</th><th>Action</th></tr></thead>
                        <tbody id="toon-table">
                            <?php foreach ($toons as $name => $phrases): ?>
                                <tr>
                                    <td><input type="text" name="toon_names[]" value="<?php echo esc_attr($name); ?>" required class="w-full p-1 border"></td>
                                    <td><input type="text" name="toon_phrases[]" value="<?php echo esc_attr(implode(',', $phrases)); ?>" required class="w-full p-1 border"></td>
                                    <td><button type="button" class="button remove-toon">Remove</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="mt-2"><button type="button" id="add-toon" class="button">Add Toon</button></p>
                </div>
            </div>
            <!-- Easter Egg Management -->
            <div class="bg-white p-4 rounded-lg shadow border-2 border-yellow-400">
                <div class="flex justify-between items-center cursor-pointer" onclick="jQuery(this).next().slideToggle(); jQuery(this).find('span').toggleClass('rotate-180');">
                    <h2 class="text-xl font-bold">Easter Egg Management</h2>
                    <span class="text-2xl">▼</span>
                </div>
                <div class="mt-4">
                    <table class="wp-list-table widefat fixed striped">
                        <thead><tr><th>Phrase</th><th>Jellybeans</th><th>Toon</th><th>Action</th></tr></thead>
                        <tbody id="egg-table">
                            <?php foreach ($easter_eggs as $egg): ?>
                                <tr>
                                    <td><input type="text" name="egg_phrases[]" value="<?php echo esc_attr($egg['phrase']); ?>" required class="w-full p-1 border"></td>
                                    <td><input type="number" name="egg_jellybeans[]" value="<?php echo esc_attr($egg['jellybeans']); ?>" min="1" required class="w-full p-1 border"></td>
                                    <td><input type="text" name="egg_toons[]" value="<?php echo esc_attr($egg['toon']); ?>" required class="w-full p-1 border"></td>
                                    <td><button type="button" class="button remove-egg">Remove</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="mt-2"><button type="button" id="add-egg" class="button">Add Easter Egg</button></p>
                </div>
            </div>
            <!-- Fandom Data Management -->
            <div class="bg-white p-4 rounded-lg shadow border-2 border-yellow-400">
                <div class="flex justify-between items-center cursor-pointer" onclick="jQuery(this).next().slideToggle(); jQuery(this).find('span').toggleClass('rotate-180');">
                    <h2 class="text-xl font-bold">Fandom Data Management</h2>
                    <span class="text-2xl">▼</span>
                </div>
                <div class="mt-4">
                    <table class="wp-list-table widefat fixed striped">
                        <thead><tr><th>Keyword</th><th>Description</th><th>Toon</th><th>Action</th></tr></thead>
                        <tbody id="fandom-table">
                            <?php foreach ($fandom_data as $data): ?>
                                <tr>
                                    <td><input type="text" name="fandom_keywords[]" value="<?php echo esc_attr($data['keyword']); ?>" required class="w-full p-1 border"></td>
                                    <td><input type="text" name="fandom_descs[]" value="<?php echo esc_attr($data['desc']); ?>" required class="w-full p-1 border"></td>
                                    <td><input type="text" name="fandom_toons[]" value="<?php echo esc_attr($data['toon']); ?>" required class="w-full p-1 border"></td>
                                    <td><button type="button" class="button remove-fandom">Remove</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="mt-2"><button type="button" id="add-fandom" class="button">Add Fandom Data</button></p>
                </div>
            </div>
            <p>
                <input type="submit" name="toonchat_save_settings" class="button button-primary" value="Save Settings">
                <input type="submit" name="toonchat_reset_shtickers" class="button button-secondary" value="Reset to Default">
            </p>
        </form>
        <script>
            jQuery(document).ready(function($) {
                $('#add-shticker').on('click', function() {
                    $('#shticker-table').append(
                        '<tr>' +
                            '<td><input type="text" name="shticker_shortcodes[]" pattern="^:[a-zA-Z0-9]+:$" required class="w-full p-1 border"></td>' +
                            '<td><input type="text" name="shticker_unicode[]" maxlength="4" required class="w-full p-1 border"></td>' +
                            '<td><button type="button" class="button remove-shticker">Remove</button></td>' +
                        '</tr>'
                    );
                });
                $('#add-toon').on('click', function() {
                    $('#toon-table').append(
                        '<tr>' +
                            '<td><input type="text" name="toon_names[]" required class="w-full p-1 border"></td>' +
                            '<td><input type="text" name="toon_phrases[]" required class="w-full p-1 border"></td>' +
                            '<td><button type="button" class="button remove-toon">Remove</button></td>' +
                        '</tr>'
                    );
                });
                $('#add-egg').on('click', function() {
                    $('#egg-table').append(
                        '<tr>' +
                            '<td><input type="text" name="egg_phrases[]" required class="w-full p-1 border"></td>' +
                            '<td><input type="number" name="egg_jellybeans[]" min="1" required class="w-full p-1 border"></td>' +
                            '<td><input type="text" name="egg_toons[]" required class="w-full p-1 border"></td>' +
                            '<td><button type="button" class="button remove-egg">Remove</button></td>' +
                        '</tr>'
                    );
                });
                $('#add-fandom').on('click', function() {
                    $('#fandom-table').append(
                        '<tr>' +
                            '<td><input type="text" name="fandom_keywords[]" required class="w-full p-1 border"></td>' +
                            '<td><input type="text" name="fandom_descs[]" required class="w-full p-1 border"></td>' +
                            '<td><input type="text" name="fandom_toons[]" required class="w-full p-1 border"></td>' +
                            '<td><button type="button" class="button remove-fandom">Remove</button></td>' +
                        '</tr>'
                    );
                });
                $(document).on('click', '.remove-shticker', function() {
                    if ($('#shticker-table tr').length > 1) {
                        $(this).closest('tr').remove();
                    } else {
                        alert('At least one shticker must remain.');
                    }
                });
                $(document).on('click', '.remove-toon', function() {
                    if ($('#toon-table tr').length > 1) {
                        $(this).closest('tr').remove();
                    } else {
                        alert('At least one toon must remain.');
                    }
                });
                $(document).on('click', '.remove-egg', function() {
                    if ($('#egg-table tr').length > 1) {
                        $(this).closest('tr').remove();
                    } else {
                        alert('At least one easter egg must remain.');
                    }
                });
                $(document).on('click', '.remove-fandom', function() {
                    if ($('#fandom-table tr').length > 1) {
                        $(this).closest('tr').remove();
                    } else {
                        alert('At least one fandom data entry must remain.');
                    }
                });
            });
        </script>
    </div>
    <?php
}
?>