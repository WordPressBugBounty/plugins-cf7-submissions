let cf7s_modal = ( show = true ) => {
	if(show) {
		jQuery('#cf7-submissions-modal').show();
	}
	else {
		jQuery('#cf7-submissions-modal').hide();
	}
}

// Shows the outcome of sending a reply next to the button: green when sent, red when not.
let cf7s_reply_message = ( text, sent ) => {
	jQuery('#cf7s-contact-msg')
		.text(text)
		.toggleClass('cf7s-msg-ok', !!sent)
		.toggleClass('cf7s-msg-error', !sent);
}

jQuery(function($){

	$('.chosen').chosen();
	
	$('.cf7s-delete').click(function(e){
		if(!confirm(CF7S.confirm)) {
			e.preventDefault();
		}
	});
	
	$('#cf7s-list-form').submit(function(e){
		var action = $('#bulk-action-selector-top').val();
		if( action == '-1' ) action = $('#bulk-action-selector-bottom').val();
		if( action == 'delete' && !confirm(CF7S.confirm_all)) {
			e.preventDefault();
		}
	});

	// The row checkbox sits in a <th> on older WordPress and in a <td> on newer, so match both.
	$('#wpcf7-contact-form-list-table table.widefat tbody .check-column > input[type=checkbox]').each(function() {
		var input = $(this);
		var count = CF7S.submissions[ input.val() ];

		if ( typeof count !== 'undefined' ) {
			input.closest('tr').find('.column-submissions').html(count);
		}
	});

	$('#cf7s-contact-form').submit(function(e){
		e.preventDefault();

		let $form = $(this);
		cf7s_modal();

		$.ajax({
			url: CF7S.ajaxurl,
			data: $form.serialize(),
			type: 'POST',
			dataType: 'JSON',
			success: function(resp) {
				cf7s_modal(false);

				var data = resp && resp.data;

				// Not the reply we expect (for example a bare "0"): say so instead of staying silent.
				if (!data || typeof data.message === 'undefined') {
					cf7s_reply_message(CF7S.unexpected, false);
					return;
				}

				var sent = data.status === 1;
				cf7s_reply_message(data.message, sent);

				// On the lead screen, show the reply on the timeline.
				if (sent && $form.data('reload')) {
					setTimeout(function () { window.location.reload(); }, 800);
				}
			},
			error: function(xhr, status) {
				cf7s_modal(false);

				var data = xhr.responseJSON && xhr.responseJSON.data;
				var text = data && data.message ? data.message : ('parsererror' === status ? CF7S.unexpected : (xhr.statusText || CF7S.unexpected));

				// The raw reply is what tells a developer what went wrong (a PHP notice, a fatal error).
				if (window.console && xhr.responseText) {
					window.console.error('CF7 Submissions, reply failed:', xhr.status, xhr.responseText.slice(0, 500));
				}

				cf7s_reply_message(text, false);
			}
		});
	});
})