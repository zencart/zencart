<?php
declare(strict_types=1);

use Zencart\PluginSupport\ScriptedInstaller as ScriptedInstallBase;

class ScriptedInstaller extends ScriptedInstallBase
{
    protected function executeInstall()
    {
        zen_deregister_admin_pages(['toolsPluginTestSample']);
        zen_register_admin_page('toolsPluginTestSample', 'BOX_TOOLS_PLUGIN_TEST_SAMPLE', 'FILENAME_PLUGIN_TEST_SAMPLE', '', 'tools', 'Y', 200);

        return true;
    }

    protected function executeUninstall()
    {
        zen_deregister_admin_pages(['toolsPluginTestSample']);

        return true;
    }
}
