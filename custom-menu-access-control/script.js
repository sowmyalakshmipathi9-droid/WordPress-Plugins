jQuery(function($){

    // Reset Form
    $('#cmac-reset-form').on('click', function(){
        $('#cmac-rule-id').val('');
        $('#cmac-role').val('');
        $('#cmac-users').val([]);
        $('#cmac-post-type').val('');
        $('#cmac-items').empty();
    });

    // Edit Rule
    $(document).on('click', '.cmac-edit', function () {
        let id = $(this).data('id');

        $.post((typeof cmacItemPerms !== 'undefined' && cmacItemPerms.ajax) ? cmacItemPerms.ajax : ajaxurl, {
            action: 'cmac_get_rule',
            nonce: cmacItemPerms ? cmacItemPerms.nonce : '',
            id: id
        }, function(res){

            $('#cmac-rule-id').val(res.id);
            $('#cmac-role').val(res.role);

            $('#cmac-users').val(res.users.split(','));

            $('#cmac-post-type').val(res.post_type);

            let items = res.items.split(',');
            $('#cmac-items').html(items.map(i => `<div>${i}</div>`));

        }, 'json');
    });

    // Delete Rule
    $(document).on('click', '.cmac-remove', function(){
        if (!confirm('Delete this rule?')) return;
        let id = $(this).data('id');

        $.post((typeof cmacItemPerms !== 'undefined' && cmacItemPerms.ajax) ? cmacItemPerms.ajax : ajaxurl, {
            action: 'cmac_delete_rule',
            nonce: cmacItemPerms ? cmacItemPerms.nonce : '',
            id: id
        }, function(){
            $(`.cmac-rule-row[data-id="${id}"]`).remove();
        });
    });

    // Save Rule
    $('#cmac-save-rule').on('click', function(){

        let data = {
            id: $('#cmac-rule-id').val(),
            role: $('#cmac-role').val(),
            users: $('#cmac-users').val(),
            post_type: $('#cmac-post-type').val(),
            items: $('#cmac-items div').map((i, el) => $(el).text()).get()
        };

        $.post((typeof cmacItemPerms !== 'undefined' && cmacItemPerms.ajax) ? cmacItemPerms.ajax : ajaxurl, {
            action: 'cmac_save_rule',
            nonce: cmacItemPerms ? cmacItemPerms.nonce : '',
            data: data
        }, function(res){
            alert('Rule saved. Reload page to see updates.');
        });
    });
});
