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
            console.error('ToonChat: No shtickers available in toonchat.shtickers');
            $picker.append('<p>No shtickers available. Contact admin to reset shtickers.</p>');
            return;
        }
        $.each(shtickers, function(shortcode, value) {
            if (value && value.trim() !== '') {
                if (value.match(/\.png$/)) {
                    $picker.append('<button type="button" class="shticker-button" data-shortcode="' + shortcode + '" data-value="' + value + '"><img src="' + value + '" alt="' + shortcode + '" style="width: 32px; height: 32px;"></button>');
                } else if (value.match(/[\u{1F300}-\u{1F9FF}]/u)) {
                    $picker.append('<button type="button" class="shticker-button" data-shortcode="' + shortcode + '" data-value="' + value + '">' + value + '</button>');
                } else {
                    console.warn('ToonChat: Skipping invalid shticker', { shortcode: shortcode, value: value });
                }
            }
        });
        if ($picker.children().length === 0) {
            console.error('ToonChat: No valid shtickers found. Picker is empty.');
            $picker.append('<p>No valid shtickers available. Contact admin to reset shtickers.</p>');
        } else {
            console.log('ToonChat: Shticker picker populated with', $picker.children().length, 'shtickers');
        }
    }

    var shtickerButtonOpen = false;

    $('#toonchat-shticker-button').on('click', function(e) {
        e.preventDefault();
        console.log('ToonChat: Shticker button clicked, current state:', shtickerButtonOpen);
        shtickerButtonOpen = !shtickerButtonOpen;
        $('#toonchat-shticker-picker').toggle(shtickerButtonOpen);
        $(this).css('background-image', 'url(' + (shtickerButtonOpen ? toonchat.shtickerbook_open_url : toonchat.shtickerbook_url) + ')');
    });

    $(document).on('click', '.shticker-button', function(e) {
        e.preventDefault();
        var value = $(this).data('value');
        var shortcode = $(this).data('shortcode');
        if (!value || value.match(/^\/toonchat\/shtickers\//)) {
            console.error('ToonChat: Invalid value for shticker', { shortcode: shortcode, value: value });
            return;
        }
        console.log('ToonChat: Shticker selected, shortcode:', shortcode, 'value:', value);
        var $input = $('#toonchat-input');
        var currentText = $input.val();
        $input.val(currentText + ' ' + shortcode + ' ');
        $('#toonchat-shticker-picker').hide();
        shtickerButtonOpen = false;
        $('#toonchat-shticker-button').css('background-image', 'url(' + toonchat.shtickerbook_url + ')');
        $input.focus();
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('#toonchat-shticker-button, #toonchat-shticker-picker').length) {
            console.log('ToonChat: Closing shticker picker via outside click');
            $('#toonchat-shticker-picker').hide();
            shtickerButtonOpen = false;
            $('#toonchat-shticker-button').css('background-image', 'url(' + toonchat.shtickerbook_url + ')');
        }
    });

    $('#toonchat-send').on('click', function(e) {
        e.preventDefault();
        var message = $('#toonchat-input').val().trim();
        console.log('ToonChat: Send button clicked, message:', message);
        if (message !== '') {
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
                    console.log('ToonChat: Send message response', response);
                    if (response.success) {
                        $('#toonchat-input').val('');
                        loadMessages();
                    } else {
                        console.error('ToonChat: Send message error', response.data);
                        $('#toonchat-messages').append('<p>Error sending message: ' + (response.data || 'Unknown error') + '</p>');
                    }
                },
                error: function(xhr, status, error) {
                    console.error('ToonChat: Send message AJAX failed', status, error);
                    $('#toonchat-messages').append('<p>Failed to send message. Please try again.</p>');
                }
            });
        } else {
            console.log('ToonChat: Empty message not sent');
        }
    });

    $('#toonchat-input').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            console.log('ToonChat: Enter key pressed in input');
            $('#toonchat-send').click();
        }
    });

    console.log('ToonChat: Initializing shticker picker and messages');
    populateShtickerPicker();
    loadMessages();
    setInterval(loadMessages, 5000);
});