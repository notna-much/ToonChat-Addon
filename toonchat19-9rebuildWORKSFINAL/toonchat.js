jQuery(document).ready(function($) {
    console.log('ToonChat: Initializing JavaScript v1.9.9');
// Track if user scrolled up
var userScrolledUp = false;
var currentRoom = 'main_room';
// Highlight the starting room button
$(document).ready(function() {
  setTimeout(function() {
    $('.toonchat-room-btn[data-room="' + currentRoom + '"]').addClass('active');
  }, 100);
});
// Make sure we start with active class on default room
setTimeout(() => {
    $(`.toonchat-room-btn[data-room="${currentRoom}"]`).addClass('active');
}, 300);

    // EARLY EXIT GUARD: Only run if we're actually on the chat page
    if ($('#toonchat-messages').length === 0) {
        console.log('ToonChat: No #toonchat-messages element found – skipping initialization (not on chat page)');
        return;  // Stop here – no polling, no shtickers, no errors
    }

    // ──────────────────────────────────────────────────────────────
    // Everything below this line ONLY runs on pages with the chat UI
    // ──────────────────────────────────────────────────────────────
// Detect if the user scrolls up in the chat window
$('#toonchat-messages').on('scroll', function() {
    var el = $(this)[0];

    // If user is not at bottom, mark as reading old messages
    userScrolledUp = el.scrollTop + el.clientHeight < el.scrollHeight - 20;

    if (!userScrolledUp) {
        $('#new-messages-banner').hide();
    }
});
    function loadMessages() {
        console.log('ToonChat: Loading messages');
        $.ajax({
            url: toonchat.ajax_url,
            type: 'POST',
            data: {
                action: 'toonchat_get_messages',
                room_id: currentRoom,
                guest_id: toonchat.guest_id
            },
            success: function(response) {
                console.log('ToonChat: AJAX load response received', response);
                if (response.success) {
                    $('#toonchat-messages').html(response.data.messages || '<p>No messages yet. Say hi!</p>');
                    $('#toonchat-users').html(response.data.users_html || '<p>No one here yet.</p>');
                    $('#toonchat-jellybean-count').text(response.data.jellybean_count || '0');
                    $('#toonchat-reward-log').html(response.data.reward_log || '<p>No recent rewards.</p>');
                    var messageBox = $('#toonchat-messages')[0];

if (!userScrolledUp) {
    messageBox.scrollTop = messageBox.scrollHeight;
} else {
    $('#new-messages-banner').show();
}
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
                    room_id: currentRoom,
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

// Allow Enter key to send message
$('#toonchat-input').on('keydown', function(e) {
    if (e.key === "Enter" && !e.shiftKey) {
        e.preventDefault();
        $('#toonchat-send').click(); // reuse existing send logic
    }
});

// ──────────────────────────────────────────────────────────────
// Room switching – robust for desktop click + mobile touch/tap
// ──────────────────────────────────────────────────────────────
$(document).off('click touchend', '.toonchat-room-btn')   // prevent duplicate bindings
  .on('click touchend', '.toonchat-room-btn', function(e) {
    e.preventDefault();
    e.stopPropagation();           // stops bubbling that kills mobile events

    var $btn = $(this);
    var newRoom = $btn.data('room');

    if (!newRoom) {
      console.warn('ToonChat: Room button missing data-room attribute');
      return;
    }

    if (newRoom === currentRoom) {
      console.log('Already in', newRoom);
      return;
    }

    console.log('Switching from', currentRoom, '→', newRoom);
    currentRoom = newRoom;

    // Visual active state
    $('.toonchat-room-btn').removeClass('active');
    $btn.addClass('active');

    // UI feedback
    $('#toonchat-messages').html('<p style="text-align:center; color:#666; padding:30px 10px;">Entering ' + newRoom.replace('_', ' ') + '...</p>');
    $('#toonchat-users').html('<p>Loading dockmates...</p>');

    // Immediately reload with new room
    loadMessages();

    // Reset scroll & new-messages banner
    var msgBox = $('#toonchat-messages')[0];
    msgBox.scrollTop = msgBox.scrollHeight;
    userScrolledUp = false;
    $('#new-messages-banner').hide();
});

// Click banner to jump to newest messages
$('#new-messages-banner').on('click', function() {
    var messageBox = $('#toonchat-messages')[0];
    messageBox.scrollTop = messageBox.scrollHeight;
    $(this).hide();
    userScrolledUp = false;
});
    console.log('ToonChat: Initializing shticker picker and messages');
    populateShtickerPicker();
    loadMessages();
    setInterval(loadMessages, 5000);

}); 