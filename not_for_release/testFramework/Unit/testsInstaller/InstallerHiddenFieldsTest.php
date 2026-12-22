<?php

declare(strict_types=1);

/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsInstaller;

use Tests\Support\zcUnitTestCase;

/**
 * The installer's pages hand the earlier pages' settings on as hidden inputs. Only the known fields are
 * handed on, and every name and value is escaped, so a posted value cannot add markup to the page.
 */
class InstallerHiddenFieldsTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . 'zc_install/includes/functions/general.php';
    }

    public function testValuesAreEscapedForAQuotedAttribute(): void
    {
        $html = zc_install_render_hidden_post_fields(['db_password' => '"><script>alert(1)</script>\'']);

        $this->assertSame('<input type="hidden" name="db_password" value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;&#039;">' . PHP_EOL, $html);
    }

    public function testFieldsThatAreNotAllowedAreNotEchoed(): void
    {
        $html = zc_install_render_hidden_post_fields([
            'db_host' => 'localhost',
            '"><script>alert(1)</script>' => 'x',
            'something_else' => 'y',
            'adminDir' => ['array', 'value'],
        ]);

        $this->assertStringContainsString('name="db_host"', $html);
        $this->assertStringNotContainsString('script', $html);
        $this->assertStringNotContainsString('something_else', $html);
        $this->assertStringNotContainsString('adminDir', $html);
    }

    public function testExcludedFieldsAreLeftOut(): void
    {
        $html = zc_install_render_hidden_post_fields(['lng' => 'en_us', 'db_name' => 'shop'], ['lng']);

        $this->assertStringNotContainsString('name="lng"', $html);
        $this->assertStringContainsString('name="db_name"', $html);
    }

    /**
     * The configure writer reads these from the posted form, so they must survive each page.
     */
    public function testEveryFieldTheConfigureWriterNeedsIsHandedOn(): void
    {
        $needed = [
            'adminDir', 'physical_path', 'http_server_catalog', 'https_server_catalog', 'enable_ssl_catalog',
            'dir_ws_http_catalog', 'dir_ws_https_catalog', 'http_server_admin', 'db_type', 'db_prefix',
            'db_charset', 'db_host', 'db_user', 'db_password', 'db_name', 'sql_cache_method',
        ];

        $this->assertSame([], array_values(array_diff($needed, zc_install_allowed_hidden_post_fields())));
    }

    public function testOptionListsEscapeIdsAndText(): void
    {
        $html = zen_get_select_options([['id' => 'a"b', 'text' => '<i>x</i>']], 'a"b');

        $this->assertSame('<option value="a&quot;b" selected >&lt;i&gt;x&lt;/i&gt;</option>', $html);
    }
}
