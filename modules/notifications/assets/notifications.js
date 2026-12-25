jQuery(function ($) {
    var $select = $('select', '#pp_post_notify_users_box');

    $select.pp_select2(
        {
            placeholder: '',
            width: '95%',
            tags: true,
            allowClear: true
        }
    );

    // Give select2's focusable controls the name of the select's <label>:
    // select2 does not copy it from the label in every version.
    $select.each(function () {
        var $original = $(this),
            labelId = $('label[for="' + $original.attr('id') + '"]').attr('id');

        if (!labelId) {
            return;
        }

        $original.next('.pp_select2-container')
            .find('.pp_select2-selection, .pp_select2-search__field')
            .attr('aria-labelledby', labelId);
    });
});
