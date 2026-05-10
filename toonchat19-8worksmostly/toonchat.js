jQuery(document).ready(function($) {
    console.log('ToonChat: Initializing JavaScript v1.9.9');

    function loadMessages() {
        console.log('ToonChat: Loading messages');
        $.ajax({
            url: toonchat.ajax_url,
            type: 'POST',
            data: {
                action: 'toonchat_get_messages',
                room_id: 'toonchat_room',
                guest_id: toonchat.guest_id
            },
            success: function(response) {
                console.log('ToonChat: AJAX load response received', response);
                if (response.success) {
                    $('#toonchat-messages').html(response.data.messages || '<p>No messages yet. Say hi!</p>');
                    $('#toonchat-users').html(response.data.users || '<p>No users online.</p>');
                    $('#toonchat-jellybean-count').text(response.data.jellybean_count || '0');
                    $('#toonchat-reward-log').html(response.data.reward_log || '<p>No recent rewards.</p>');
                    $('#toonchat-messages').scrollTop($('#toonchat-messages')[0].scrollHeight);
                } else {
                    console.error('ToonChat: Load error', response.data);
                    $('#toonchat-messages').html('<p>Error loading messages. Please try again.</p>');
                }
            },
            error: function(xhr, status, error) {
                console.error('ToonChat: Load AJAX failed', status, error);
                $('#toonchat-messages').html('<p>Connection error. Please check your network.</p>');
            }
        });
    }

    function populateShtickerPicker() {
        console.log('ToonChat: Populating shticker picker');
        var shtickers = toonchat.shtickers;
        var $picker = $('#toonchat-shticker-picker');
        $picker.empty();

        if (!shtickers || Object.keys(shtickers).length === 0) {
            console.warn('ToonChat: No shtickers available');
            $picker.append('<p>No shtickers available yet.</p>');
            return;
        }

        $.each(shtickers, function(shortcode, value) {
            if (value && value.trim() !== '') {
                if (value.match(/\.png$/i)) {
                    $picker.append(
                        '<button type="button" class="shticker-button" data-shortcode="' + shortcode + '">' +
                        '<img src="' + value + '" alt="' + shortcode + '" style="width:32px;height:32px;">' +
                        '</button>'
                    );
                } else {
                    $picker.append(
                        '<button type="button" class="shticker-button" data-shortcode="' + shortcode + '">' +
                        value +
                        '</button>'
                    );
                }
            }
        });

        console.log('ToonChat: Shticker picker populated with ' + $picker.children().length + ' items');
    }

    var shtickerPickerOpen = false;

    $('#toonchat-shticker-button').on('click', function(e) {
        e.preventDefault();
        shtickerPickerOpen = !shtickerPickerOpen;
        $('#toonchat-shticker-picker').toggle(shtickerPickerOpen);
        $(this).css('background-image', 'url(' + (shtickerPickerOpen ? toonchat.shtickerbook_open_url : toonchat.shtickerbook_url) + ')');
    });

    $(document).on('click', '.shticker-button', function(e) {
        e.preventDefault();
        var shortcode = $(this).data('shortcode');
        var $input = $('#toonchat-input');
        var current = $input.val().trim();
        $input.val(current ? current + ' ' + shortcode : shortcode);
        $('#toonchat-shticker-picker').hide();
        shtickerPickerOpen = false;
        $('#toonchat-shticker-button').css('background-image', 'url(' + toonchat.shtickerbook_url + ')');
        $input.focus();
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('#toonchat-shticker-button, #toonchat-shticker-picker').length) {
            $('#toonchat-shticker-picker').hide();
            shtickerPickerOpen = false;
            $('#toonchat-shticker-button').css('background-image', 'url(' + toonchat.shtickerbook_url + ')');
        }
    });

    // Send message with optimistic UI
    $('#toonchat-send').on('click', function(e) {
        e.preventDefault();
        var message = $('#toonchat-input').val().trim();
        if (message === '') return;

        // Show message immediately (optimistic)
        $('#toonchat-messages').append(
            '<div style="margin:8px 0; padding:10px; background:#e3f2fd; border-radius:12px; max-width:80%; align-self:flex-end; word-wrap:break-word;">' +
            '<strong>You:</strong> ' + message +
            '</div>'
        );
        $('#toonchat-messages').scrollTop($('#toonchat-messages')[0].scrollHeight);

        $.ajax({
            url: toonchat.ajax_url,
            type: 'POST',
            data: {
                action: 'toonchat_send_message',
                message: message,
                room_id: 'toonchat_room',
                guest_id: toonchat.guest_id
            },
            success: function(response) {
                console.log('ToonChat: Send response', response);
                if (response.success) {
                    $('#toonchat-input').val('');
                    // Optional success note
                    $('#toonchat-messages').append(
                        '<div style="color:#4caf50; font-size:0.85em; text-align:right; margin:4px 0;">(Sent successfully)</div>'
                    );
                    loadMessages(); // Refresh full chat
                } else {
                    $('#toonchat-messages').append(
                        '<div style="color:#f44336; font-size:0.9em;">Error: ' + (response.data || 'Unknown') + '</div>'
                    );
                }
            },
            error: function(xhr, status, error) {
                console.error('ToonChat: Send failed', status, error);
                $('#toonchat-messages').append(
                    '<div style="color:#f44336;">Failed to send. Check connection.</div>'
                );
            }
        });
    });

    // Enter key to send
    $('#toonchat-input').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            $('#toonchat-send').click();
        }
    });

    // Initialize
    console.log('ToonChat: Starting up');
    populateShtickerPicker();
    loadMessages();
    setInterval(loadMessages, 8000); // Refresh every 8 seconds
});