jQuery(function ($) {
    $('#wdg-select').on('click', function () {
        var frame = wp.media({
            title: '选择照片',
            button: { text: '使用照片' },
            multiple: false,
            library: { type: 'image' }
        });
        frame.on('select', function () {
            var attachment = frame.state().get('selection').first().toJSON();
            $('#wdg_attachment').val(attachment.id);
            $('#wdg-file').text(attachment.filename);
            if (!$('#title').val()) {
                $('#title').val(attachment.title || attachment.filename.replace(/\.[^.]+$/, ''));
            }
        });
        frame.open();
    });

    $('#wdg-bulk-select').on('click', function () {
        var frame = wp.media({
            title: '选择或上传照片',
            button: { text: '使用所选照片' },
            multiple: true,
            library: { type: 'image' }
        });
        frame.on('select', function () {
            var ids = [];
            frame.state().get('selection').each(function (attachment) {
                ids.push(attachment.id);
            });
            $('#wdg_bulk_ids').val(ids.join(','));
            $('#wdg-bulk-count').text(ids.length + ' 张照片');
        });
        frame.open();
    });
});
