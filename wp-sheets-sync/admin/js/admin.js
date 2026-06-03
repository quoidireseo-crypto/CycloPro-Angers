/* global wpssData, jQuery */
(function ($) {
    'use strict';

    // -------------------------------------------------------------------------
    // Export
    // -------------------------------------------------------------------------
    $(document).on('click', '.wpss-btn-export', function () {
        var $btn   = $(this).prop('disabled', true);
        var id     = $btn.data('id');
        var $status = $btn.closest('.wpss-card, .wpss-box').find('.wpss-card-status');

        setStatus($status, 'loading', wpssData.i18n.exporting);

        $.post(wpssData.ajaxUrl, {
            action: 'wpss_export',
            sheet_id: id,
            nonce: wpssData.nonce,
        }, function (r) {
            setStatus($status, r.success ? 'success' : 'error', r.data);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // -------------------------------------------------------------------------
    // Import
    // -------------------------------------------------------------------------
    $(document).on('click', '.wpss-btn-import', function () {
        var $btn    = $(this).prop('disabled', true);
        var id      = $btn.data('id');
        var $status = $btn.closest('.wpss-card, .wpss-box').find('.wpss-card-status');

        setStatus($status, 'loading', wpssData.i18n.importing);

        $.post(wpssData.ajaxUrl, {
            action: 'wpss_import',
            sheet_id: id,
            nonce: wpssData.nonce,
        }, function (r) {
            setStatus($status, r.success ? 'success' : 'error', r.data);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // -------------------------------------------------------------------------
    // Clear sheet
    // -------------------------------------------------------------------------
    $(document).on('click', '.wpss-btn-clear', function () {
        if (!confirm(wpssData.i18n.confirmClear)) return;

        var $btn    = $(this).prop('disabled', true);
        var id      = $btn.data('id');
        var $status = $btn.closest('.wpss-card, .wpss-box').find('.wpss-card-status');

        setStatus($status, 'loading', '…');

        $.post(wpssData.ajaxUrl, {
            action: 'wpss_clear_sheet',
            sheet_id: id,
            nonce: wpssData.nonce,
        }, function (r) {
            setStatus($status, r.success ? 'success' : 'error', r.data);
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // -------------------------------------------------------------------------
    // Sortable columns
    // -------------------------------------------------------------------------
    if ($('#wpss-sortable-columns').length) {
        $('#wpss-sortable-columns').sortable({
            handle: '.wpss-drag-handle',
            axis: 'y',
            placeholder: 'wpss-col-placeholder',
        });
    }

    // Add custom meta column
    $('#wpss-add-custom-col').on('click', function () {
        var key   = 'custom_' + Date.now();
        var $item = $(
            '<li class="wpss-column-item" data-key="' + key + '">' +
            '<span class="dashicons dashicons-move wpss-drag-handle"></span>' +
            '<input type="checkbox" class="wpss-col-enabled" checked>' +
            '<input type="text" class="wpss-col-label regular-text" placeholder="Nom de colonne">' +
            '<input type="text" class="wpss-col-key-input regular-text" placeholder="Clé méta (_my_meta)">' +
            '<button type="button" class="button-link wpss-remove-col" aria-label="Supprimer">' +
            '<span class="dashicons dashicons-trash"></span></button>' +
            '</li>'
        );
        $('#wpss-sortable-columns').append($item);
    });

    // Remove column
    $(document).on('click', '.wpss-remove-col', function () {
        $(this).closest('.wpss-column-item').remove();
    });

    // Save columns
    $('#wpss-save-columns').on('click', function () {
        var $btn     = $(this).prop('disabled', true);
        var sheetId  = $btn.data('sheet-id');
        var $feedback = $('#wpss-columns-feedback');
        var columns  = [];

        $('#wpss-sortable-columns .wpss-column-item').each(function () {
            var $item   = $(this);
            var keyInput = $item.find('.wpss-col-key-input');
            var key     = keyInput.length ? keyInput.val().trim() : $item.data('key');
            if (!key) return;
            columns.push({
                key:     key,
                label:   $item.find('.wpss-col-label').val() || key,
                enabled: $item.find('.wpss-col-enabled').is(':checked'),
            });
        });

        $.post(wpssData.ajaxUrl, {
            action:   'wpss_save_columns',
            sheet_id: sheetId,
            columns:  JSON.stringify(columns),
            nonce:    wpssData.nonce,
        }, function (r) {
            $feedback
                .removeClass('wpss-success wpss-error')
                .addClass(r.success ? 'wpss-success' : 'wpss-error')
                .html(r.data)
                .show();
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });

    // -------------------------------------------------------------------------
    // Helper
    // -------------------------------------------------------------------------
    function setStatus($el, type, msg) {
        var icon = type === 'loading' ? '<span class="wpss-spinner"></span>' :
                   type === 'success' ? '<span class="dashicons dashicons-yes-alt"></span>' :
                   '<span class="dashicons dashicons-dismiss"></span>';
        $el.removeClass('wpss-loading wpss-success wpss-error')
           .addClass('wpss-' + type)
           .html(icon + ' ' + msg)
           .show();
    }

})(jQuery);
