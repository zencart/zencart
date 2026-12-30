<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/PluginTestSampleGreeting.php';

class zcObserverPluginTestSample extends base
{
    public function __construct()
    {
        $this->attach($this, ['NOTIFY_HTML_HEAD_END']);
    }

    public function notify_html_head_end(&$class, $eventID)
    {
        echo '<meta name="plugin-test-sample" content="' . PluginTestSampleGreeting::greeting('storefront') . '">';
    }
}
