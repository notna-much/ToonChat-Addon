<?php
if (!defined('ABSPATH')) exit;

// Extend nonce life globally for all ToonChat admin actions
add_filter('nonce_life', function() { return 48 * HOUR_IN_SECONDS; });

function toonchat_rewards_page() {
    if (!current_user_can('manage_options')) wp_die('Unauthorized');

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

    // Display success or error messages
    if (isset($_GET['settings-updated']) && $_GET['settings-updated'] === 'true') {
        echo '<div class="notice notice-success"><p>Settings saved successfully!</p></div>';
    } elseif (isset($_GET['error']) && $_GET['error'] === 'toons') {
        echo '<div class="notice notice-error"><p>Error saving toons. Ensure at least one toon has valid phrases.</p></div>';
    }
    ?>
    <style>
        body { font-family: 'Comic Sans MS', cursive, sans-serif; }
        .toonchat-section { border: 3px solid #FFD700; background: #F0F8FF; margin-bottom: 20px; border-radius: 10px; overflow: hidden; }
        .toonchat-header { background: linear-gradient(135deg, #9370DB, #DDA0DD); color: white; padding: 15px; text-align: center; font-size: 24px; font-weight: bold; }
        .toonchat-subheader { background: #FFFFE0; padding: 10px; border-bottom: 2px solid #9370DB; cursor: pointer; display: flex; justify-content: space-between; align-items: center; font-size: 18px; font-weight: bold; color: #4B0082; }
        .toonchat-content { padding: 15px; display: none; } /* Hidden by default */
        .toonchat-content.active { display: block; }
        .expand-icon { font-size: 20px; transition: transform 0.3s; }
        .expand-icon.rotated { transform: rotate(180deg); }
        .toonchat-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .toonchat-table th, .toonchat-table td { border: 1px solid #DDD; padding: 8px; text-align: left; }
        .toonchat-table th { background: #FFFFE0; }
        .toonchat-form { margin-bottom: 10px; }
        .toonchat-submit { background: #FF4500; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-size: 16px; }
        .toonchat-submit:hover { background: #FF6347; }
        .jellybean-gift { background: linear-gradient(135deg, #98FB98, #90EE90); border: 3px solid #32CD32; }
        .jellybean-gift select, .jellybean-gift input { padding: 5px; margin: 5px; border: 1px solid #32CD32; border-radius: 3px; }
    </style>
    <div class="wrap">
        <div class="toonchat-header">
            <h1>ToonChat Rewards Dashboard</h1>
            <p style="margin: 0; font-size: 14px;">Manage your Toontown chat with a sprinkle of jellybean magic! ✨</p>
        </div>

        <!-- Shticker Management -->
        <div class="toonchat-section">
            <div class="toonchat-subheader" onclick="toggleSection('shticker-content', this)">
                <span>Shticker Management</span>
                <span class="expand-icon">▼</span>
            </div>
            <div id="shticker-content" class="toonchat-content">
                <form method="post" enctype="multipart/form-data" class="toonchat-form">
                    <?php wp_nonce_field('toonchat_shticker_nonce', 'toonchat_shticker_nonce'); ?>
                    <table class="toonchat-table">
                        <thead><tr><th>Shortcode</th><th>Emoji or Image</th><th>Image Upload</th><th>Action</th></tr></thead>
                        <tbody id="shticker-table">
                            <?php foreach ($shtickers as $shortcode => $value): ?>
                                <tr>
                                    <td><input type="text" name="shticker_shortcodes[]" value="<?php echo esc_attr($shortcode); ?>" pattern="^:[a-zA-Z0-9]+:$" required style="width: 100%;"></td>
                                    <td>
                                        <input type="text" name="shticker_unicode[]" value="<?php echo esc_attr($value); ?>" <?php echo preg_match('/\.png$/', $value) ? 'readonly' : ''; ?> style="width: 100%;">
                                        <?php if (preg_match('/\.png$/', $value)): ?>
                                            <img src="<?php echo esc_url($value); ?>" alt="<?php echo esc_attr($shortcode); ?>" style="width: 32px; height: 32px; vertical-align: middle;">
                                        <?php endif; ?>
                                    </td>
                                    <td><input type="file" name="shticker_images[]" accept="image/png" style="width: 100%;"></td>
                                    <td><button type="button" class="button remove-shticker" style="background: #FF4500; color: white; border: none; padding: 5px;">Remove</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><button type="button" id="add-shticker" class="button" style="background: #9370DB; color: white;">Add Shticker</button></p>
                    <p>
                        <input type="submit" name="toonchat_save_shtickers" class="toonchat-submit" value="Save Shtickers">
                        <input type="submit" name="toonchat_reset_shtickers" class="button button-secondary" value="Reset to Default">
                    </p>
                </form>
            </div>
        </div>

        <!-- Toon Management -->
        <div class="toonchat-section">
            <div class="toonchat-subheader" onclick="toggleSection('toon-content', this)">
                <span>Toon Management</span>
                <span class="expand-icon">▼</span>
            </div>
            <div id="toon-content" class="toonchat-content">
                <form method="post" class="toonchat-form">
                    <?php wp_nonce_field('toonchat_toon_nonce', 'toonchat_toon_nonce'); ?>
                    <table class="toonchat-table">
                        <thead><tr><th>Toon Name</th><th>Phrases (comma-separated)</th><th>Action</th></tr></thead>
                        <tbody id="toon-table">
                            <?php foreach ($toons as $name => $phrases): ?>
                                <tr>
                                    <td><input type="text" name="toon_names[]" value="<?php echo esc_attr($name); ?>" required style="width: 100%;"></td>
                                    <td><input type="text" name="toon_phrases[]" value="<?php echo esc_attr(implode(',', $phrases)); ?>" required style="width: 100%;"></td>
                                    <td><button type="button" class="button remove-toon" style="background: #FF4500; color: white; border: none; padding: 5px;">Remove</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><button type="button" id="add-toon" class="button" style="background: #9370DB; color: white;">Add Toon</button></p>
                    <p><input type="submit" name="toonchat_save_toons" class="toonchat-submit" value="Save Toons"></p>
                </form>
            </div>
        </div>

        <!-- Easter Egg Management -->
        <div class="toonchat-section">
            <div class="toonchat-subheader" onclick="toggleSection('egg-content', this)">
                <span>Easter Egg Management</span>
                <span class="expand-icon">▼</span>
            </div>
            <div id="egg-content" class="toonchat-content">
                <form method="post" class="toonchat-form">
                    <?php wp_nonce_field('toonchat_egg_nonce', 'toonchat_egg_nonce'); ?>
                    <table class="toonchat-table">
                        <thead><tr><th>Phrase</th><th>Jellybeans</th><th>Toon</th><th>Action</th></tr></thead>
                        <tbody id="egg-table">
                            <?php foreach ($easter_eggs as $egg): ?>
                                <tr>
                                    <td><input type="text" name="egg_phrases[]" value="<?php echo esc_attr($egg['phrase']); ?>" required style="width: 100%;"></td>
                                    <td><input type="number" name="egg_jellybeans[]" value="<?php echo esc_attr($egg['jellybeans']); ?>" min="1" required style="width: 100%;"></td>
                                    <td><input type="text" name="egg_toons[]" value="<?php echo esc_attr($egg['toon']); ?>" required style="width: 100%;"></td>
                                    <td><button type="button" class="button remove-egg" style="background: #FF4500; color: white; border: none; padding: 5px;">Remove</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><button type="button" id="add-egg" class="button" style="background: #9370DB; color: white;">Add Easter Egg</button></p>
                    <p><input type="submit" name="toonchat_save_eggs" class="toonchat-submit" value="Save Easter Eggs"></p>
                </form>
            </div>
        </div>

        <!-- Fandom Data Management -->
        <div class="toonchat-section">
            <div class="toonchat-subheader" onclick="toggleSection('fandom-content', this)">
                <span>Fandom Data Management</span>
                <span class="expand-icon">▼</span>
            </div>
            <div id="fandom-content" class="toonchat-content">
                <form method="post" class="toonchat-form">
                    <?php wp_nonce_field('toonchat_fandom_nonce', 'toonchat_fandom_nonce'); ?>
                    <table class="toonchat-table">
                        <thead><tr><th>Keyword</th><th>Description</th><th>Toon</th><th>Action</th></tr></thead>
                        <tbody id="fandom-table">
                            <?php foreach ($fandom_data as $data): ?>
                                <tr>
                                    <td><input type="text" name="fandom_keywords[]" value="<?php echo esc_attr($data['keyword']); ?>" required style="width: 100%;"></td>
                                    <td><input type="text" name="fandom_descs[]" value="<?php echo esc_attr($data['desc']); ?>" required style="width: 100%;"></td>
                                    <td><input type="text" name="fandom_toons[]" value="<?php echo esc_attr($data['toon']); ?>" required style="width: 100%;"></td>
                                    <td><button type="button" class="button remove-fandom" style="background: #FF4500; color: white; border: none; padding: 5px;">Remove</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p><button type="button" id="add-fandom" class="button" style="background: #9370DB; color: white;">Add Fandom Data</button></p>
                    <p><input type="submit" name="toonchat_save_fandom" class="toonchat-submit" value="Save Fandom Data"></p>
                </form>
            </div>
        </div>

        <!-- Gift/Take Jellybeans -->
        <div class="toonchat-section jellybean-gift">
            <div class="toonchat-subheader" onclick="toggleSection('gift-content', this)">
                <span>Gift/Take Jellybeans</span>
                <span class="expand-icon">▼</span>
            </div>
            <div id="gift-content" class="toonchat-content">
                <form method="post" class="toonchat-form">
                    <?php wp_nonce_field('toonchat_gift_nonce', 'toonchat_gift_nonce'); ?>
                    <p>
                        <label for="gift_user">Select User:</label><br>
                        <select id="gift_user" name="gift_user" style="width: 200px;">
                            <option value="">All Users</option>
                            <?php
                            $users = get_users(['number' => 50]);
                            foreach ($users as $user) {
                                echo '<option value="' . esc_attr($user->ID) . '">' . esc_html($user->display_name) . ' (' . esc_html($user->user_login) . ')</option>';
                            }
                            ?>
                        </select>
                    </p>
                    <p>
                        <label for="gift_amount">Amount (positive to gift, negative to take, -1000 to 1000):</label><br>
                        <input type="number" id="gift_amount" name="gift_amount" min="-1000" max="1000" placeholder="e.g., 10 or -5" required style="width: 200px;">
                    </p>
                    <p><input type="submit" name="toonchat_gift_jellybeans" class="toonchat-submit" value="Submit"></p>
                </form>
            </div>
        </div>

        <script>
            function toggleSection(contentId, header) {
                var content = document.getElementById(contentId);
                var icon = header.querySelector('.expand-icon');
                content.classList.toggle('active');
                icon.classList.toggle('rotated');
            }
            // Show first section by default
            document.addEventListener('DOMContentLoaded', function() {
                document.getElementById('shticker-content').classList.add('active');
                document.querySelector('.toonchat-subheader').querySelector('.expand-icon').classList.add('rotated');
            });
            jQuery(document).ready(function($) {
                $('#add-shticker').on('click', function() {
                    $('#shticker-table').append(
                        '<tr>' +
                            '<td><input type="text" name="shticker_shortcodes[]" pattern="^:[a-zA-Z0-9]+:$" required style="width: 100%;"></td>' +
                            '<td><input type="text" name="shticker_unicode[]" style="width: 100%;"></td>' +
                            '<td><input type="file" name="shticker_images[]" accept="image/png" style="width: 100%;"></td>' +
                            '<td><button type="button" class="button remove-shticker" style="background: #FF4500; color: white; border: none; padding: 5px;">Remove</button></td>' +
                        '</tr>'
                    );
                });
                $('#add-toon').on('click', function() {
                    $('#toon-table').append(
                        '<tr>' +
                            '<td><input type="text" name="toon_names[]" required style="width: 100%;"></td>' +
                            '<td><input type="text" name="toon_phrases[]" required style="width: 100%;"></td>' +
                            '<td><button type="button" class="button remove-toon" style="background: #FF4500; color: white; border: none; padding: 5px;">Remove</button></td>' +
                        '</tr>'
                    );
                });
                $('#add-egg').on('click', function() {
                    $('#egg-table').append(
                        '<tr>' +
                            '<td><input type="text" name="egg_phrases[]" required style="width: 100%;"></td>' +
                            '<td><input type="number" name="egg_jellybeans[]" min="1" required style="width: 100%;"></td>' +
                            '<td><input type="text" name="egg_toons[]" required style="width: 100%;"></td>' +
                            '<td><button type="button" class="button remove-egg" style="background: #FF4500; color: white; border: none; padding: 5px;">Remove</button></td>' +
                        '</tr>'
                    );
                });
                $('#add-fandom').on('click', function() {
                    $('#fandom-table').append(
                        '<tr>' +
                            '<td><input type="text" name="fandom_keywords[]" required style="width: 100%;"></td>' +
                            '<td><input type="text" name="fandom_descs[]" required style="width: 100%;"></td>' +
                            '<td><input type="text" name="fandom_toons[]" required style="width: 100%;"></td>' +
                            '<td><button type="button" class="button remove-fandom" style="background: #FF4500; color: white; border: none; padding: 5px;">Remove</button></td>' +
                        '</tr>'
                    );
                });
                $(document).on('click', '.remove-shticker, .remove-toon, .remove-egg, .remove-fandom', function() {
                    var tableId = $(this).closest('table').attr('id');
                    if ($('#' + tableId + ' tr').length > 1) {
                        $(this).closest('tr').remove();
                    } else {
                        alert('At least one item must remain.');
                    }
                });
                $(document).on('change', 'input[type="file"]', function() {
                    var file = this.files[0];
                    if (file && file.type !== 'image/png') {
                        alert('Please select a PNG file.');
                        $(this).val('');
                    }
                });
            });
        </script>
    </div>
    <?php
}
?>