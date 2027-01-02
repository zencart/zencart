<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: lat9 2026 Mar 17 Modified in v2.2.1 $
 */

namespace Zencart\ViewBuilders;

use Zencart\FileSystem\FileSystem;
use Zencart\PluginManager\PluginManager;
use Zencart\PluginSupport\InstallerFactory;
use Zencart\PluginSupport\PluginManifest;
use Zencart\PluginSupport\PluginStatus;
use Zencart\ResourceLoaders;
use Zencart\Templates\TemplateSelect;

/**
 * @since ZC v1.5.8
 */
class PluginManagerController extends BaseController
{
    protected PluginManager $pluginManager;
    protected InstallerFactory $installerFactory;
    protected PluginManifest $pluginManifest;
    protected TemplateSelect $templateSelect;

    /**
     * @since ZC v1.5.8
     */
    public function init(PluginManager $pluginManager, InstallerFactory $installerFactory): void
    {
        $this->pluginManager = $pluginManager;
        $this->installerFactory = $installerFactory;

        $this->pluginManifest = new PluginManifest();
    }

    /**
     * @since ZC v2.2.0
     */
    protected function getManifest(string $unique_key, string $version): ?array
    {
        return $this->pluginManifest->get($unique_key, $version);
    }

    /**
     * @since ZC v2.2.0
     */
    protected function removesUnencapsulatedVersion(string $unique_key, string $version): bool
    {
        return $this->pluginManifest->removesUnencapsulatedVersion($unique_key, $version);
    }

    /**
     * @since ZC v3.0.0
     */
    protected function isSelectableTemplate(string $unique_key, string $version): bool
    {
        return $this->pluginManifest->isSelectableTemplate($unique_key, $version);
    }

    /**
     * @since ZC v3.0.0
     */
    protected function getSelectableTemplateKey(string $unique_key, string $version): ?string
    {
        return $this->pluginManifest->getSelectableTemplateKey($unique_key, $version);
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processDefaultAction(): void
    {
        if ($this->currentFieldValue('unique_key') === null) {
            zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER));
        }

        $unique_key = $this->currentFieldValue('unique_key');
        $version = $this->currentFieldValue('version');
        $status = (int)$this->currentFieldValue('status');

        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $unique_key, $this->currentFieldValue('name')) . '</h4>');
        if ($status === PluginStatus::ENABLED) {
            $this->setBoxContent('<br>' . sprintf(TEXT_VERSION_INSTALLED, $version) . '<br>');
        }
        $this->setBoxContent('<br>' . TEXT_INFO_DESCRIPTION . '<br>' . zen_lookup_admin_menu_language_override('plugin_description', $unique_key, $this->currentFieldValue('description')));

        if (!empty($this->currentFieldValue('author'))) {
            $this->setBoxContent(
                sprintf(TEXT_PLUGIN_AUTHOR, $this->currentFieldValue('author'))
            );
        }

        if ($status === PluginStatus::NOT_INSTALLED) {
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=install'
                ) . '" class="btn btn-primary" role="button">' . TEXT_INSTALL . '</a>'
            );
        }

        if ($available = $this->pluginManager->isNewDownloadAvailable($this->currentFieldValue('zc_contrib_id'), $version)) {
            $this->setBoxContent(
                sprintf(TEXT_NEW_PLUGIN_DOWNLOAD_AVAILABLE, $available['latest_plugin_version'], $available['id'])
            );
        } elseif (!empty($this->currentFieldValue('zc_contrib_id'))) {
            $this->setBoxContent(
                sprintf(TEXT_PLUGIN_DOWNLOAD_PAGE, $this->currentFieldValue('zc_contrib_id'))
            );
        }

        if ($this->pluginManager->isUpgradeAvailable($unique_key, $version)) {
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=upgrade'
                ) . '" id="pluginUpgradeAvailable" class="btn btn-primary" role="button">' . TEXT_UPGRADE_AVAILABLE . '</a>'
            );
        }

        if ($status === PluginStatus::ENABLED) {
            /**
             * Template packages have a 'template' array within their manifest and
             * are enabled/disabled via the "Template Selection" tool, so the 'Disable'
             * action isn't displayed by the "Plugin Manager".
             */
            if (!$this->isSelectableTemplate($unique_key, $version)) {
                $this->setBoxContent(
                    '<a href="' . zen_href_link(
                        FILENAME_PLUGIN_MANAGER,
                        $this->pageLink() . '&' . $this->colKeyLink() . '&action=disable'
                    ) . '" class="btn btn-primary" role="button">' . TEXT_DISABLE . '</a>'
                );
            }
        } elseif ($status === PluginStatus::DISABLED) {
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=enable'
                ) . '" class="btn btn-primary" role="button">' . TEXT_ENABLE . '</a>'
            );
        }
        if ($status === PluginStatus::DISABLED || $status === PluginStatus::ENABLED) {
            $btn_type = 'primary';
            if ($this->isSelectableTemplate($unique_key, $version)) {
                $plugin_template_key = $this->getSelectableTemplateKey($unique_key, $version);
                if ($plugin_template_key !== null) {
                    if ($this->setActiveTemplateWarning($plugin_template_key) === true) {
                        $btn_type = 'warning';
                    }
                    if ($this->setParentTemplateWarning($plugin_template_key) === true) {
                        $btn_type = 'warning';
                    }
                }
            }
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=uninstall'
                ) . '" class="btn btn-' . $btn_type . '" role="button">' . TEXT_UNINSTALL . '</a>'
            );
        }

        if ($this->pluginManager->hasPluginVersionsToClean($unique_key, $version)) {
            $this->setBoxContent(TEXT_INFO_CLEANUP);
            $this->setBoxContent(
                '<a href="' . zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=cleanup'
                ) . '" class="btn btn-primary" role="button">' . TEXT_CLEANUP . '</a>'
            );
        }
    }

    /**
     * @since ZC v3.0.0
     */
    protected function setActiveTemplateWarning(string $template): bool
    {
        $this->templateSelect ??= new TemplateSelect();
        foreach ($this->templateSelect->getAllActiveTemplates() as $selectedTemplate) {
            if (($selectedTemplate['template_dir'] ?? null) === $template) {
                $this->setBoxContent(
                    \zen_black_line() .
                    sprintf(WARNING_TEMPLATE_IS_ACTIVE, zen_href_link(FILENAME_TEMPLATE_SELECT), BOX_TOOLS_TEMPLATE_SELECT)
                );
                return true;
            }
        }
        return false;
    }

    /**
     * @since ZC v3.0.0
     */
    protected function setParentTemplateWarning(string $template): bool
    {
        $this->templateSelect ??= new TemplateSelect();
        if ($this->templateSelect->isActiveParentTemplate($template) === true) {
            $this->setBoxContent(
                \zen_black_line() .
                sprintf(WARNING_TEMPLATE_IS_ACTIVE_PARENT, zen_href_link(FILENAME_TEMPLATE_SELECT), BOX_TOOLS_TEMPLATE_SELECT)
            );
            return true;
        }
        return false;
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionInstall(): void
    {
        $unique_key = $this->currentFieldValue('unique_key');

        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $unique_key, $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(
            zen_draw_form('plugininstall', FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink() . '&action=doInstall', 'post', 'class="form-horizontal"')
        );
        $this->setBoxContent('<br>' . TEXT_INFO_DESCRIPTION . '<br>' . zen_lookup_admin_menu_language_override('plugin_description', $unique_key, $this->currentFieldValue('description')));
        $versions = $this->pluginManager->getPluginVersionsForPlugin($unique_key);
        $hasMultiple = (count($versions) > 1);
        $firstKey = key($versions);
        $removes_unencapsulated = false;
        if ($hasMultiple) {
            foreach ($versions as $version) {
                $checked = ((string)$version['version'] === (string)$firstKey);
                $removes_footnote = '';
                if ($this->removesUnencapsulatedVersion($unique_key, $version['version']) === true) {
                    $removes_unencapsulated = true;
                    $removes_footnote = '<b><sup class="text-danger">1</sup></b>';
                }
                $this->setBoxContent('<br><label class="radio-inline">' . zen_draw_radio_field('version', $version['version'], $checked) . $version['version'] . $removes_footnote);
            }
        }
        if (!$hasMultiple) {
            $this->setBoxContent(zen_draw_hidden_field('version', $firstKey));
            $removes_unencapsulated = $this->removesUnencapsulatedVersion($unique_key, $firstKey);
        }

        if ($removes_unencapsulated === true) {
            $removes_footnote = ($hasMultiple === true) ? '<sup>1</sup>' : '';
            $this->setBoxContent(
                '<span class="text-danger">' .
                    $removes_footnote .
                    WARNING_NONENCAPSULATED_REMOVAL .
                '</span>'
            );
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-primary">'
            . TEXT_INSTALL . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoInstall(): void
    {
        if (!$this->request->has('version')) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }

        $unique_key = $this->currentFieldValue('unique_key');
        $version = $this->request->input('version');
        $installer = $this->installerFactory->make($unique_key, $version);
        $installed = $installer->processInstall($unique_key, $version);
        if (!$installed) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $this->messageStack->add_session(TEXT_INSTALL_SUCCESS, 'success');
        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            )
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionUninstall(): void
    {
        $unique_key = $this->currentFieldValue('unique_key');
        $version = $this->currentFieldValue('version');
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $unique_key, $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(
            zen_draw_form(
                'pluginuninstall',
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink() . '&action=doUninstall',
                'post',
                'class="form-horizontal"'
            ) . zen_draw_hidden_field('version', $version)
        );
        $this->setBoxContent('<br>' . TEXT_CONFIRM_UNINSTALL . '<br>');

        $installer = $this->installerFactory->make($unique_key, $version);
        $additional_content = $installer->processPreUninstall($unique_key, $version);
        foreach ($additional_content as $content) {
            $this->setBoxContent($content);
        }

        if ($this->isSelectableTemplate($unique_key, $version)) {
            $plugin_template_key = $this->getSelectableTemplateKey($unique_key, $version);
            if ($plugin_template_key !== null) {
                $this->setActiveTemplateWarning($plugin_template_key);
                $this->setParentTemplateWarning($plugin_template_key);
            }
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-danger">'
            . TEXT_UNINSTALL . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoUninstall(): void
    {
        if (!$this->request->has('version')) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $uninstalled = $installer->processUninstall($this->currentFieldValue('unique_key'), $this->request->input('version'));
        if (!$uninstalled) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $this->notify('NOTIFY_PLUGINMANAGER_DO_UNINSTALL', ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $this->request->input('version')]);

        $this->messageStack->add_session(TEXT_UNINSTALL_SUCCESS, 'success');
        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            )
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionUpgrade(): void
    {
        if (!$this->pluginManager->isUpgradeAvailable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'))) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $unique_key = $this->currentFieldValue('unique_key');
        $versions = $this->pluginManager->getVersionsForUpgrade($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $unique_key, $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form('pluginupgrade', FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink() . '&action=confirmUpgrade', 'post', 'class="form-horizontal"'));
        $this->setBoxContent('<br>' . TEXT_INFO_UPGRADE . '<br>');
        $firstKey = key($versions);
        foreach ($versions as $version) {
            $checked = ((string)$version === (string)$firstKey);
            $this->setBoxContent('<br><label class="radio-inline">' . zen_draw_radio_field('version', $version, $checked) . $version);
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-primary">'
            . TEXT_UPGRADE . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionConfirmUpgrade(): void
    {
        $error = false;
        $versions = $this->pluginManager->getVersionsForUpgrade($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        if (!$this->pluginManager->isUpgradeAvailable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'))) {
            $error = true;
        }
        if (!$this->request->has('version')) {
            $error = true;
        }
        // strict: loose in_array() treats '1.1' and '1.10' as equal
        if (!in_array((string)$this->request->input('version'), $versions, true)) {
            $error = true;
        }
        if ($error) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form(
            'pluginupgrade',
            FILENAME_PLUGIN_MANAGER,
            $this->pageLink() . '&' . $this->colKeyLink() . '&action=doUpgrade',
            'post',
            'class="form-horizontal"'
        ) . zen_draw_hidden_field('version', $this->request->input('version')));
        $this->setBoxContent(
            '<br>' . TEXT_CONFIRM_UPGRADE . '<br>' . sprintf(TEXT_INFO_UPGRADE_CONFIRM, $this->request->input('version')) . '<br><br>' . TEXT_INFO_UPGRADE_WARNING
        );

        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $additional_content = $installer->processPreConfirmUpgrade($this->currentFieldValue('unique_key'), $this->request->input('version'), $this->currentFieldValue('version'));
        foreach ($additional_content as $content) {
            $this->setBoxContent($content);
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-primary">'
            . TEXT_UPGRADE . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoUpgrade(): void
    {
        $error = false;
        $versions = $this->pluginManager->getVersionsForUpgrade($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        if (!$this->pluginManager->isUpgradeAvailable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'))) {
            $error = true;
        }
        if ((!$this->request->has('version'))) {
            $error = true;
        }
        // strict: loose in_array() treats '1.1' and '1.10' as equal
        if (!in_array((string)$this->request->input('version'), $versions, true)) {
            $error = true;
        }
        if ($error) {
            zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink()));
        }
        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $upgraded = $installer->processUpgrade($this->currentFieldValue('unique_key'), $this->request->input('version'), $this->currentFieldValue('version'));
        if (!$upgraded) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $this->notify('NOTIFY_PLUGINMANAGER_DO_UPGRADE', ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $this->request->input('version'), 'old_version' => $this->currentFieldValue('version')]);

        $this->messageStack->add_session(TEXT_UPGRADE_SUCCESS, 'success');
        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            )
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionCleanUp(): void
    {
        $versions = $this->pluginManager->getPluginVersionsToClean($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        $this->setBoxHeader('<h4>' . zen_output_string_protected(zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name'))) . '</h4>');
        $this->setBoxForm(
            zen_draw_form(
                'pluginupgrade',
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink() . '&action=confirmCleanUp',
                'post',
                'class="form-horizontal"'
            )
        );
        $this->setBoxContent('<br>' . TEXT_INFO_SELECT_CLEAN . '<br>');
        foreach ($versions as $version) {
            $this->setBoxContent('<br>' . zen_draw_checkbox_field('version[]', $version['version']) . ' ' . $version['version']);
        }
        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-danger">'
            . TEXT_CONFIRM . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionConfirmCleanUp(): void
    {
        $versions = $this->selectedCleanupVersions();
        if (empty($versions)) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=cleanup'
                )
            );
        }
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form(
            'pluginupgrade',
            FILENAME_PLUGIN_MANAGER,
            $this->pageLink() . '&' . $this->colKeyLink() . '&action=doCleanUp',
            'post',
            'class="form-horizontal"'
        ));
        $this->setBoxContent('<br>' . TEXT_INFO_CONFIRM_CLEAN . '<br>');
        foreach ($versions as $version) {
            $this->setBoxContent(
                '<br>' . zen_output_string_protected($version) . zen_draw_hidden_field('version[]', $version)
            );
        }
        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-danger">'
            . TEXT_CONFIRM . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoCleanup(): void
    {
        $versions = $this->selectedCleanupVersions();
        if (empty($versions)) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink() . '&action=cleanup'
                )
            );
        }
        $error = '';
        foreach ($versions as $version) {
            $path = $this->cleanupVersionPath($version);
            if ($path === null || !(new FileSystem())->deleteDirectory($path) || is_dir($path)) {
                $error .= " :" . DIR_FS_CATALOG . 'zc_plugins/'
                    . $this->currentFieldValue('unique_key') . '/' . $version;
            }
        }
        if ($error === '') {
            $this->messageStack->add_session(TEXT_CLEANUP_SUCCESS, 'success');
        } else {
            $this->messageStack->add_session(TEXT_CLEANUP_ERROR . $error, 'error');
        }
        $this->notify(
            'NOTIFY_PLUGINMANAGER_DO_CLEANUP',
            ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $versions]
        );

        zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER, $this->pageLink()));
    }

    /**
     * @since ZC v2.3.0
     *
     * @return list<string>
     */
    protected function selectedCleanupVersions(): array
    {
        if (!$this->request->has('version') || !is_array($this->request->input('version'))) {
            return [];
        }

        $allowedVersions = array_column(
            $this->pluginManager->getPluginVersionsToClean(
                $this->currentFieldValue('unique_key'),
                $this->currentFieldValue('version')
            ),
            'version'
        );
        $allowedVersions = array_flip($allowedVersions);

        $versions = [];
        foreach ($this->request->input('version') as $version) {
            if (!is_string($version) || !isset($allowedVersions[$version]) || !$this->isSafeCleanupVersion($version)) {
                continue;
            }
            $versions[] = $version;
        }

        return array_values(array_unique($versions));
    }

    /**
     * @since ZC v2.3.0
     */
    protected function isSafeCleanupVersion(string $version): bool
    {
        return $version !== ''
            && $version !== '.'
            && $version !== '..'
            && !str_contains($version, '/')
            && !str_contains($version, '\\');
    }

    /**
     * @since ZC v2.3.0
     */
    protected function cleanupVersionPath(string $version): ?string
    {
        $pluginRoot = realpath(DIR_FS_CATALOG . 'zc_plugins/' . $this->currentFieldValue('unique_key'));
        if ($pluginRoot === false) {
            return null;
        }

        $path = realpath($pluginRoot . DIRECTORY_SEPARATOR . $version);
        if ($path === false || dirname($path) !== $pluginRoot) {
            return null;
        }

        return $path;
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionEnable(): void
    {
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form(
            'pluginuninstall',
            FILENAME_PLUGIN_MANAGER,
            $this->pageLink() . '&' . $this->colKeyLink() . '&action=doEnable',
            'post',
            'class="form-horizontal"'
        ) . zen_draw_hidden_field('version', $this->currentFieldValue('version')));
        $this->setBoxContent('<br>' . TEXT_CONFIRM_ENABLE . '<br>');

        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        $additional_content = $installer->processPreEnable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        foreach ($additional_content as $content) {
            $this->setBoxContent($content);
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-primary">'
            . TEXT_ENABLE . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoEnable(): void
    {
        if (!$this->request->has('version')) {
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }
        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $enabled = $installer->processEnable($this->currentFieldValue('unique_key'), $this->request->input('version'));
        if (!$enabled) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }

        $this->notify('NOTIFY_PLUGINMANAGER_DO_ENABLE', ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $this->request->input('version')]);

        $this->messageStack->add_session(TEXT_ENABLE_SUCCESS, 'success');
        zen_redirect(
            zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            )
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDisable(): void
    {
        $this->setBoxHeader('<h4>' . zen_lookup_admin_menu_language_override('plugin_name', $this->currentFieldValue('unique_key'), $this->currentFieldValue('name')) . '</h4>');
        $this->setBoxForm(zen_draw_form(
            'pluginuninstall',
            FILENAME_PLUGIN_MANAGER,
            $this->pageLink() . '&' . $this->colKeyLink() . '&action=doDisable',
            'post',
            'class="form-horizontal"'
        ) . zen_draw_hidden_field('version', $this->currentFieldValue('version')));
        $this->setBoxContent('<br>' . TEXT_CONFIRM_DISABLE . '<br>');

        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        $additional_content = $installer->processPreDisable($this->currentFieldValue('unique_key'), $this->currentFieldValue('version'));
        foreach ($additional_content as $content) {
            $this->setBoxContent($content);
        }

        $this->setBoxContent(
            '<br><button type="submit" class="btn btn-danger">'
            . TEXT_DISABLE . '</button> <a href="' . zen_href_link(
                FILENAME_PLUGIN_MANAGER,
                $this->pageLink() . '&' . $this->colKeyLink()
            ) . '" class="btn btn-default" role="button">' . IMAGE_CANCEL . '</a>'
        );
    }

    /**
     * @since ZC v1.5.8
     */
    protected function processActionDoDisable(): void
    {
        if (!$this->request->has('version')) {
            zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink()));
        }
        $installer = $this->installerFactory->make($this->currentFieldValue('unique_key'), $this->request->input('version'));
        $disabled = $installer->processDisable($this->currentFieldValue('unique_key'), $this->request->input('version'));
        if (!$disabled) {
            $this->outputMessageList($installer->getErrorContainer()->getFriendlyErrors(), 'error');
            zen_redirect(
                zen_href_link(
                    FILENAME_PLUGIN_MANAGER,
                    $this->pageLink() . '&' . $this->colKeyLink()
                )
            );
        }

        $this->notify('NOTIFY_PLUGINMANAGER_DO_DISABLE', ['plugin_key' => $this->currentFieldValue('unique_key'), 'version' => $this->request->input('version')]);

        $this->messageStack->add_session(TEXT_DISABLE_SUCCESS, 'success');
        zen_redirect(zen_href_link(FILENAME_PLUGIN_MANAGER, $this->pageLink() . '&' . $this->colKeyLink()));
    }
}
