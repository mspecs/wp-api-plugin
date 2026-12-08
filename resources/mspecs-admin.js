jQuery(function($){
    $(document).on('click', '.mspecs-actions-wrapper button', function(e){
        var $button = $(this);
        var action = $button.attr('data-action');

        // Generating a secret replaces it in Mspecs straight away
        if(action !== 'generate_webhook_secret' || confirm('Please confirm that you would like to:\n\n' + $button.text().trim() + '\n')){
            $button.addClass('loading');

            var nonce = $button.attr('data-nonce');

            $.post(mspecs_admin.ajax_url, {
                action: 'mspecs_admin_action',
                actionId: action,
                nonce: nonce,
            })
            .done(function(res){
                // TODO: Handle success
            })
            .fail(function(){
                // TODO: Handle failure
            })
            .always(function(){
                $button.removeClass('loading');

                // Show the new secret, or the error notice
                if(action === 'generate_webhook_secret') location.reload();
            });
        }
    });
    
    $('.hide_on_load').parent().parent().toggleClass('hide');
    $('#api_auth_toggle').click(function(e) {
        $('.basic_auth').parent().parent().toggleClass('hide');
        $('.token_auth').parent().parent().toggleClass('hide');
    });
});