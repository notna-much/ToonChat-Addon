<?php
if (!defined('ABSPATH')) exit;

function toonchat_rewards_page() {
    if (!current_user_can('manage_options')) wp_die(__('Unauthorized'));

    wp_enqueue_script('jquery-ui-sortable');

    $shtickers = get_option('toonchat_shtickers', [
        ':happy:' => '😊', ':smile:' => '😄', ':sad:' => '😢', ':heart:' => '❤️'
    ]);

    $toons = get_option('toonchat_toons', [
        'Flippy' => ['Let’s toss some pies!', 'Toontastic!']
    ]);

    $easter_eggs = get_option('toonchat_easter_eggs', [
        ['phrase' => 'gag me', 'jellybeans' => 5, 'toon' => 'Flippy']
    ]);

    if (isset($_GET['updated'])) {
        $msg = match ($_GET['updated']) {
            'shtickers' => 'Shtickers saved!',
            'toons'     => 'Toons saved!',
            'eggs'      => 'Easter Eggs saved!',
            default     => 'Saved!'
        };
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($msg) . '</p></div>';
    }
    if (isset($_GET['error']) && $_GET['error'] === 'toons') {
        echo '<div class="notice notice-error is-dismissible"><p>Error: at least one toon needs valid phrases.</p></div>';
    }
    ?>
    <div class="wrap" style="font-family: 'Comic Sans MS', sans-serif; max-width: 1100px;">
        <h1 style="color:#2c3e50;">ToonChat Settings</h1>

        <!-- Shticker Management -->
<div style="border:3px solid #f1c40f; background:#fff; padding:16px 20px; margin:25px 0; border-radius:8px;">
    <h2 style="margin-top:0;">Shticker Management</h2>
    <p style="color:#7f8c8d; font-style:italic; margin:8px 0 16px;">
        Upload PNG files (max 375×375 — auto-resized to ≤128×128 in chat).
    </p>

    <form method="post" enctype="multipart/form-data">
        <?php wp_nonce_field('toonchat_shticker_nonce', 'toonchat_shticker_nonce_field'); ?>

        <style>
            #shticker-grid {
                display: grid;
                grid-template-columns: repeat(3, 1fr);          /* default 3 columns */
                gap: 10px 14px;                                 /* row gap 10px, column gap 14px */
                margin-bottom: 14px;
            }
            .shticker-row {
                display: flex;
                align-items: center;
                gap: 4px;                                       /* tight internal spacing */
                padding: 6px 10px;
                background: #fdfdfd;
                border: 1px solid #e0e0e0;
                border-radius: 5px;
                min-height: 46px;
                box-sizing: border-box;
            }
            .shticker-row:hover {
                background: #f8fbff;
                border-color: #b3d4fc;
            }
            .shticker-handle {
                cursor: move;
                font-size: 20px;
                color: #aaa;
                width: 26px;
                text-align: center;
                flex: 0 0 auto;
            }
            .shticker-shortcode {
                              flex: 1.2;              /* was 1.1 for 2 rows */
                               min-width: 95px;        /* was 110px */
            }
            .shticker-shortcode input {
                width: 100%;
                font-family: monospace;
                font-size: 13px;
                padding: 4px 6px;
            }
            .shticker-preview {
                flex: 0.8;
                text-align: center;
                min-width: 45px;
            }
            .shticker-preview img,
            .shticker-preview .emoji {
                width: 32px;
                height: 32px;
                object-fit: contain;
                font-size: 28px;
                line-height: 1;
            }
            .shticker-file {
                flex: 0.9;
                position: relative;
                min-width: 90px;
                max-width: 115px;
            }
            .shticker-file input[type="file"] {
                position: absolute;
                inset: 0;
                opacity: 0;
                cursor: pointer;
                z-index: 2;
            }
            .shticker-file-label {
                display: block;
                background: #e9ecef;
                border: 1px solid #ced4da;
                border-radius: 4px;
                padding: 4px 6px;
                font-size: 11.5px;
                text-align: center;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
                cursor: pointer;
                pointer-events: none;
            }
            .shticker-remove {
                flex: 0 0 32px;
                text-align: center;
            }
            .shticker-remove button {
                background: #dc3545 !important;
                color: white !important;
                border: none !important;
                width: 26px;
                height: 26px;
                line-height: 24px;
                font-size: 16px;
                padding: 0;
                border-radius: 4px;
                cursor: pointer;
            }
            .ui-sortable-placeholder {
                background: #f0f4f8 !important;
                border: 2px dashed #a0c4ff !important;
                height: 46px !important;
                border-radius: 5px;
                visibility: visible !important;
            }
        </style>

        <div id="shticker-grid">
            <?php foreach ($shtickers as $code => $val): ?>
            <div class="shticker-row">
                <span class="shticker-handle dashicons dashicons-move"></span>
                <div class="shticker-shortcode">
                    <input type="text" name="shticker_shortcodes[]" value="<?= esc_attr($code) ?>"
                           required pattern="^:[a-zA-Z0-9]+:$">
                </div>
                <div class="shticker-preview">
                    <?php if (preg_match('/\.png$/i', $val)): ?>
                        <img src="<?= esc_url($val) ?>" alt="">
                        <input type="hidden" name="shticker_unicode[]" value="">
                    <?php else: ?>
                        <span class="emoji"><?= esc_html($val) ?></span>
                        <input type="hidden" name="shticker_unicode[]" value="<?= esc_attr($val) ?>">
                    <?php endif; ?>
                    <input type="hidden" name="shticker_current_values[]" value="<?= esc_attr($val) ?>">
                </div>
                <div class="shticker-file">
                    <input type="file" name="shticker_images[]" accept="image/png">
                    <div class="shticker-file-label">Choose / Replace</div>
                </div>
                <div class="shticker-remove">
                    <button type="button" class="remove-row">×</button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <p style="margin-top:12px;">
            <button type="button" id="add-shticker" class="button button-secondary">+ Add Shticker</button>
            <input type="submit" name="toonchat_save_shtickers" class="button button-primary" value="Save Shtickers">
        </p>
    </form>
</div>

        <!-- Toon Management -->
        <div style="border:3px solid #f1c40f; background:#fff; padding:20px; margin:25px 0; border-radius:8px;">
            <h2>Toon Management</h2>
            <p style="color:#7f8c8d;">Phrases on separate lines. Save individual toons or all at once.</p>
            <form method="post" id="toons-form">
                <?php wp_nonce_field('toonchat_toon_nonce', 'toonchat_toon_nonce_field'); ?>
                <div id="toon-sections">
                    <?php 
$toon_index = 0; 
foreach ($toons as $name => $data): 
    $toon_index++; 
    $phrases = is_array($data) && isset($data['phrases']) ? $data['phrases'] : $data;
    $saved_room = is_array($data) && isset($data['room']) ? $data['room'] : 'main_room';
?>
<div class="toon-block" data-toon-index="<?= $toon_index ?>">
    <h3 style="margin-top:0;">
        <input type="text" name="toon_names[]" value="<?= esc_attr($name) ?>" required style="width:60%; font-size:1.2em;">

        <select name="toon_room[]" style="margin-top:6px;">
            <option value="main_room"   <?= selected($saved_room, 'main_room')   ?>>Main Room</option>
            <option value="dockside"    <?= selected($saved_room, 'dockside')    ?>>Dockside</option>
            <option value="harbor"      <?= selected($saved_room, 'harbor')      ?>>Harbor</option>
            <option value="wharfside"   <?= selected($saved_room, 'wharfside')   ?>>Wharfside</option>
        </select>

        <button type="button" class="button remove-toon" style="background:#e74c3c; color:white; float:right;">Remove Toon</button>
    </h3>
    <!-- rest of the phrase-list stays exactly the same -->

                        <div class="phrase-list" data-toon-index="<?= $toon_index ?>">
                            <?php foreach ($phrases as $phrase): ?>
                            <div class="phrase-row" style="margin:8px 0; display:flex; align-items:center; gap:10px;">
                                <input type="text" name="toon_phrases[<?= $toon_index ?>][]" value="<?= esc_attr($phrase) ?>" style="flex:1;">
                                <button type="button" class="button remove-phrase" style="background:#e67e22; color:white;">×</button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <p>
                            <button type="button" class="add-phrase" data-toon-index="<?= $toon_index ?>">+ Add Phrase</button>
                            <input type="submit" name="toonchat_save_toon[]" class="button button-primary" value="Save this toon" style="margin-left:10px;">
                        </p>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p style="margin-top:30px;">
                    <button type="button" id="add-toon" class="button button-secondary">+ Add New Toon</button>
                    <input type="submit" name="toonchat_save_toons" class="button button-primary" value="Save All Toons" style="margin-left:15px; font-size:1.1em; padding:8px 16px;">
                </p>
            </form>
        </div>

        <!-- Easter Eggs -->
        <div style="border:3px solid #f1c40f; background:#fff; padding:20px; margin:25px 0; border-radius:8px;">
            <h2>Easter Egg Management</h2>
            <form method="post">
                <?php wp_nonce_field('toonchat_egg_nonce', 'toonchat_egg_nonce_field'); ?>
                <table class="widefat striped">
                    <thead><tr><th>Phrase</th><th>Jellybeans</th><th>Toon</th><th></th></tr></thead>
                    <tbody id="egg-rows">
                        <?php foreach ($easter_eggs as $egg): ?>
                        <tr>
                            <td><input type="text" name="egg_phrases[]" value="<?= esc_attr($egg['phrase'] ?? '') ?>" required></td>
                            <td><input type="number" name="egg_jellybeans[]" value="<?= esc_attr($egg['jellybeans'] ?? 5) ?>" min="1" required style="width:80px;"></td>
                            <td><input type="text" name="egg_toons[]" value="<?= esc_attr($egg['toon'] ?? 'Flippy') ?>" required></td>
                            <td><button type="button" class="button remove-row" style="background:#e74c3c; color:white;">×</button></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p>
                    <button type="button" id="add-egg" class="button button-secondary">+ Add Easter Egg</button>
                    <input type="submit" name="toonchat_save_eggs" class="button button-primary" value="Save Easter Eggs" style="margin-left:10px;">
                </p>
            </form>
        </div>

        <script>
        jQuery(function($){
            let shtickerIndex = <?= count($shtickers) ?>;
            let toonCounter = <?= count($toons) ?>;

            $('#shticker-grid').sortable({
    items: '.shticker-row',
    handle: '.shticker-handle',
    placeholder: 'ui-sortable-placeholder',
    forcePlaceholderSize: true
});

            // Add shticker
$('#add-shticker').click(function(){
    shtickerIndex++;
    $('#shticker-grid').append(
        '<div class="shticker-row">' +
            '<span class="shticker-handle dashicons dashicons-move"></span>' +
            '<div class="shticker-shortcode"><input type="text" name="shticker_shortcodes[]" required pattern="^:[a-zA-Z0-9]+:$"></div>' +
            '<div class="shticker-preview">' +
                '<input type="text" name="shticker_unicode[]" placeholder="emoji" style="width:60px; text-align:center;">' +
                '<input type="hidden" name="shticker_current_values[]" value="">' +
            '</div>' +
            '<div class="shticker-file">' +
                '<input type="file" name="shticker_images[]" accept="image/png">' +
                '<div class="shticker-file-label">Choose / Replace</div>' +
            '</div>' +
            '<div class="shticker-remove"><button type="button" class="remove-row">×</button></div>' +
        '</div>'
    );
});
            // Add new toon
            $('#add-toon').click(function(){
                toonCounter++;
                $('#toon-sections').append(
                    '<div class="toon-block" data-toon-index="' + toonCounter + '">' +
                        '<h3 style="margin-top:0;">' +
                            '<input type="text" name="toon_names[]" required style="width:60%; font-size:1.2em;">' +
'<select name="toon_room[]" style="margin-top:6px;">' +
    '<option value="main_room">Main Room</option>' +
    '<option value="dockside">Dockside</option>' +
    '<option value="harbor">Harbor</option>' +
    '<option value="wharfside">Wharfside</option>' +
'</select>' +
                            '<button type="button" class="button remove-toon" style="background:#e74c3c; color:white; float:right;">Remove Toon</button>' +
                        '</h3>' +
                        '<div class="phrase-list" data-toon-index="' + toonCounter + '"></div>' +
                        '<p>' +
                            '<button type="button" class="add-phrase" data-toon-index="' + toonCounter + '">+ Add Phrase</button>' +
                            '<input type="submit" name="toonchat_save_toon[]" class="button button-primary" value="Save this toon" style="margin-left:10px;">' +
                        '</p>' +
                    '</div>'
                );
            });

            // Add phrase
            $(document).on('click', '.add-phrase', function(){
                let index = $(this).data('toon-index');
                $(this).closest('.toon-block').find('.phrase-list').append(
                    '<div class="phrase-row" style="margin:8px 0; display:flex; align-items:center; gap:10px;">' +
                        '<input type="text" name="toon_phrases[' + index + '][]" style="flex:1;">' +
                        '<button type="button" class="button remove-phrase" style="background:#e67e22; color:white;">×</button>' +
                    '</div>'
                );
            });

            // FIXED: Add Easter Egg — correct HTML and append
            $('#add-egg').click(function(){
                $('#egg-rows').append(
                    '<tr>' +
                        '<td><input type="text" name="egg_phrases[]" required></td>' +
                        '<td><input type="number" name="egg_jellybeans[]" min="1" required style="width:80px;"></td>' +
                        '<td><input type="text" name="egg_toons[]" required></td>' +
                        '<td><button type="button" class="button remove-row" style="background:#e74c3c; color:white;">×</button></td>' +
                    '</tr>'
                );
            });

            // Remove row (shtickers, eggs, toons)
            $(document).on('click', '.remove-row, .remove-toon', function(){
                let container = $(this).closest('#shticker-rows, tbody, .toon-block');
                let items = container.hasClass('shticker-grid') ? '.shticker-item' : 'tr';
                if (container.find(items).length > 1 || container.hasClass('toon-block')) {
                    $(this).closest('.shticker-item, tr, .toon-block').remove();
                } else {
                    alert('Must keep at least one.');
                }
            });

            // Remove phrase – per toon count
            $(document).on('click', '.remove-phrase', function(){
                let phraseList = $(this).closest('.phrase-list');
                let phraseCount = phraseList.find('.phrase-row').length;

                if (phraseCount > 1) {
                    $(this).closest('.phrase-row').remove();
                } else {
                    alert('Must keep at least one phrase per toon.');
                }
            });

            // Sync emoji text to hidden fallback + live preview
            $(document).on('input', 'input[name^="shticker_unicode"]', function(){
                let val = $(this).val().trim();
                let fallbackInput = $(this).siblings('.emoji-fallback');
                if (fallbackInput.length) {
                    fallbackInput.val(val);
                }
            });

            // Live preview for shticker uploads
            $(document).on('change', '.shticker-upload', function(e){
                let file = e.target.files[0];
                let previewCell = $(this).closest('.shticker-item').find('.preview-cell');
                if (!file) return;
                if (!file.type.startsWith('image/png')) {
                    alert('Only PNG allowed.');
                    $(this).val('');
                    return;
                }
                let reader = new FileReader();
                reader.onload = function(ev){
                    previewCell.html('<img src="' + ev.target.result + '" width="32" height="32" alt="" style="vertical-align:middle;">' +
                                     '<input type="hidden" name="shticker_unicode[]" value="">' +
                                     '<input type="hidden" name="shticker_current_values[]" value="" class="emoji-fallback">');
                };
                reader.readAsDataURL(file);
            });

            // Re-index toons before submit (already working, keeping for safety)
            $('#toons-form').on('submit', function(){
                $('#toon-sections .toon-block').each(function(i){
                    let block = $(this);
                    block.attr('data-toon-index', i);
                    block.find('input[name="toon_names[]"]').attr('name', 'toon_names[' + i + ']');
                    block.find('input[name^="toon_phrases"]').each(function(){
                        let oldName = $(this).attr('name');
                        let newName = oldName.replace(/\[\d+\]\[\]$/, '[' + i + '][]');
                        $(this).attr('name', newName);
                    });
                    block.find('.add-phrase').attr('data-toon-index', i);
                    block.find('input[type="submit"][name^="toonchat_save_toon"]').attr('name', 'toonchat_save_toon[' + i + ']');
                });
            });
        });
// Re-index toon_room[] on submit (was missing)
$('#toons-form').on('submit', function(){
    $('#toon-sections .toon-block').each(function(i){
        let block = $(this);
        block.attr('data-toon-index', i);
        block.find('input[name="toon_names[]"]').attr('name', 'toon_names[' + i + ']');
        block.find('select[name^="toon_room"]').attr('name', 'toon_room[' + i + ']');   // ← NEW LINE
        // ... rest of your existing re-index code stays the same
    });
});
        </script>
    </div>
    <?php
}