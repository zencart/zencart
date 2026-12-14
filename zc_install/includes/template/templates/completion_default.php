<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: ZenExpert 2026-12-14 Modified in v2.3.0 $
 */

require DIR_FS_INSTALL . DIR_WS_INSTALL_TEMPLATE . 'partials/partial_modal_help.php'; ?>

<div class="alert alert-success text-center">
    <div class="showModal btn btn-warning rounded text-center py-3 pt-4 mb-3" id="NGINXCONF">
        <h6><?= TEXT_COMPLETION_NGINX_TEXT ?> <i class="bi-question-circle"></i></h6>
    </div>

    <?php
    if ($adminDir === 'admin' && !defined('DEVELOPER_MODE')) { ?>
        <div class="alert alert-secondary py-3">
            <h6><?= TEXT_COMPLETION_ADMIN_DIRECTORY_WARNING ?></h6>
        </div>
        <?php
    }
    ?>

    <?php
    if (zc_install_directory_present() && !defined('DEVELOPER_MODE')) { ?>
        <div class="alert alert-secondary py-3" id="install-directory-warning">
            <h6><?= TEXT_COMPLETION_INSTALLATION_DIRECTORY_WARNING ?></h6>
            <p class="<?= !empty($deleteInstallDirNonce) ? 'mb-3' : 'mb-0' ?>"><?= TEXT_COMPLETION_INSTALLATION_DIRECTORY_EXPLANATION ?></p>
            <?php
            if (!empty($deleteInstallDirNonce)) { ?>
                <button type="button" class="btn btn-danger" id="btn-delete-install-dir" tabindex="1">
                    <?= TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETE_BUTTON ?>
                </button>
                <div class="alert alert-danger mt-3 mb-0 d-none" id="install-directory-delete-error" role="alert"></div>
                <?php
            } ?>
        </div>
        <div class="alert alert-success py-3 d-none" id="install-directory-deleted" role="status">
            <h6 class="mb-0"><?= TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETED ?></h6>
        </div>
        <?php
    } ?>

    <div class="alert alert-primary py-3">
        <h5>
            <?php
            if ($isUpgrade) { ?>
                <?= TEXT_COMPLETION_UPGRADE_COMPLETE ?>
                <?php
            } else { ?>
                <?= TEXT_COMPLETION_INSTALL_COMPLETE ?>

                <?php
                if ($catalogLink !== '#') {
                    echo TEXT_COMPLETION_INSTALL_LINKS_BELOW;
                } ?>
                <?php
            } ?>
        </h5>

        <?php
        if (!$isUpgrade && $catalogLink !== '#') { ?>

            <div class="text-center">
                <a class="btn btn-primary rounded p-4" href="<?= $adminLink ?>" rel="noopener" target="_blank" tabindex="2">
                    <?= TEXT_COMPLETION_ADMIN_LINK_TEXT ?>:
                    <br>
                    <u><?= $adminLink ?></u>
                </a>
                <a class="btn btn-primary rounded p-4" href="<?= $catalogLink ?>" rel="noopener" target="_blank" tabindex="3">
                    <?= TEXT_COMPLETION_CATALOG_LINK_TEXT ?>:
                    <br>
                    <u><?= $catalogLink ?></u>
                </a>
            </div>
            <?php
        } ?>
    </div>

</div>
<script>
    $(function () {
        function showInstallDirectoryDeleted() {
            $('#install-directory-warning').addClass('d-none');
            $('#NGINXCONF').addClass('d-none');
            $('#install-directory-deleted').removeClass('d-none');
        }

        function showInstallDirectoryDeleteError(message) {
            const $button = $('#btn-delete-install-dir');
            $('#install-directory-delete-error')
                .text(message || <?= json_encode(TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETE_FAILED) ?>)
                .removeClass('d-none');
            $button.prop('disabled', false).text(<?= json_encode(TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETE_BUTTON) ?>);
        }

        function runInstallDirectoryCleanup(cleanupUrl, token) {
            $.ajax({
                type: 'POST',
                timeout: 30000,
                dataType: 'json',
                data: {
                    token: token
                },
                url: cleanupUrl,
                success: function (data) {
                    if (data && data.error === false) {
                        showInstallDirectoryDeleted();
                        return;
                    }
                    showInstallDirectoryDeleteError((data && data.errorMessage) ? data.errorMessage : null);
                },
                error: function () {
                    showInstallDirectoryDeleteError(null);
                }
            });
        }

        $('.showModal').click(function (e) {
            let textId = $(this).attr('id');
            $.ajax({
                type: "POST",
                timeout: 10000,
                dataType: "json",
                data: {
                    id: textId,
                    lng: <?= json_encode((string)$installer_lng) ?>
                },
                url: 'ajaxGetHelpText.php',
                success: function (data) {
                    $('#modal-help-title').html(data.title);
                    $('#modal-help-content').html(data.text);
                    (new bootstrap.Modal('#modal-help')).show();
                }
            });
            e.preventDefault();
        });

        $('#btn-delete-install-dir').on('click', function () {
            const $button = $(this);
            const $error = $('#install-directory-delete-error');
            $button.prop('disabled', true).text(<?= json_encode(TEXT_COMPLETION_INSTALLATION_DIRECTORY_DELETING) ?>);
            $error.addClass('d-none').empty();

            $.ajax({
                type: 'POST',
                timeout: 30000,
                dataType: 'json',
                data: {
                    lng: <?= json_encode((string)$installer_lng) ?>,
                    nonce: <?= json_encode((string)($deleteInstallDirNonce ?? '')) ?>
                },
                url: 'ajaxDeleteInstallDirectory.php',
                success: function (data) {
                    if (data && data.error === false && data.deleted) {
                        showInstallDirectoryDeleted();
                        return;
                    }

                    if (data && data.error === false && data.cleanupUrl && data.token) {
                        runInstallDirectoryCleanup(data.cleanupUrl, data.token);
                        return;
                    }

                    showInstallDirectoryDeleteError((data && data.errorMessage) ? data.errorMessage : null);
                },
                error: function () {
                    showInstallDirectoryDeleteError(null);
                }
            });
        });
    });
</script>
