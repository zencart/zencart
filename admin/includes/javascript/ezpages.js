/**
 * EZ-Pages edit layout: toggle Settings & Placement sidebar on md+ screens.
 *
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License v2.0
 * @version $Id: ZenExpert 2026-12-12 Modified in v2.3.0 $
 */
(function ($) {
    'use strict';

    function applyState($form, visible) {
        $form.toggleClass('is-sidebar-collapsed', !visible);
        $('#ez-sidebar-toggle').prop('checked', visible);
        if (window.tinymce && Array.isArray(tinymce.editors)) {
            tinymce.editors.forEach(function (editor) {
                if (editor && typeof editor.dispatch === 'function') {
                    editor.dispatch('ResizeWindow');
                }
            });
        }
    }

    $(function () {
        var $form = $('form.ez-edit-form');
        if (!$form.length || !$('#ez-sidebar-toggle').length) {
            return;
        }

        $('#ez-sidebar-toggle').on('change', function () {
            applyState($form, $(this).is(':checked'));
        });
    });
})(jQuery);
