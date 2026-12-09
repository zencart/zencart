<?php
/**
 * @copyright Copyright 2003-2022 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsNotifiers;

use notifier;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\zcUnitTestCase;
use zcObserverLogEventListener;
use zcObserverLogWriterDatabase;
use zcObserverLogWriterTextfile;

/**
 * Testing Library
 */
#[RunTestsInSeparateProcesses]
class AdminLoggingTest extends zcUnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        require_once DIR_FS_CATALOG . DIR_WS_FUNCTIONS . 'functions_general.php';
        require_once DIR_FS_CATALOG . DIR_WS_FUNCTIONS . 'functions_general_shared.php';
        require_once DIR_FS_ADMIN . 'includes/classes/class.admin.zcObserverLogEventListener.php';
        require_once DIR_FS_ADMIN . 'includes/classes/class.admin.zcObserverLogWriterTextfile.php';
        require_once DIR_FS_ADMIN . 'includes/classes/class.admin.zcObserverLogWriterDatabase.php';
        $_SESSION['securityToken'] = 'abc';
        $_SESSION['admin_id'] = 0;
        $_SERVER['REMOTE_ADDR'] = 'localhost';
        global $PHP_SELF;
        $PHP_SELF = 'testsuite';
        define('WARNING_REVIEW_ROGUE_ACTIVITY', 'Warning: review rogue activity');
        global $db;
        $db = $this->getMockBuilder('queryFactory')->getMock();
        $metaCol = (object)['max_length' => '255'];
        $db->method('MetaColumns')->willReturn(array('ATTENTION' => $metaCol));
    }

    /**
     * Path to the throwaway log tree built by initTestFileSystem(), or null when none exists.
     */
    private $testFileSystemRoot = null;

    /**
     * Build a throwaway log directory and return the path the log writer should be pointed at.
     * With $hasFile the file is created holding $contents; without it only the directory exists,
     * so the writer has to create the file itself. The tree is removed in tearDown().
     */
    private function initTestFileSystem($hasFile = true, $contents = '')
    {
        $this->removeTestFileSystem();
        $this->testFileSystemRoot = sys_get_temp_dir() . '/zc-admin-log-' . uniqid('', true);
        $logDir = $this->testFileSystemRoot . '/logDir';
        mkdir($logDir, 0777, true);
        $file = $logDir . '/admin_log.txt';
        if ($hasFile) {
            file_put_contents($file, $contents);
        }
        /**
         * vfsStream bypassed the stat cache; a real path does not, and these tests assert on
         * file existence either side of a write.
         */
        clearstatcache(true, $file);

        return $file;
    }

    public function tearDown(): void
    {
        $this->removeTestFileSystem();
        parent::tearDown();
    }

    private function removeTestFileSystem(): void
    {
        if ($this->testFileSystemRoot === null) {
            return;
        }
        $logDir = $this->testFileSystemRoot . '/logDir';
        foreach (glob($logDir . '/*') ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        foreach ([$logDir, $this->testFileSystemRoot] as $dir) {
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
        $this->testFileSystemRoot = null;
    }

    public function testInstantiateLogEventListener()
    {
        $observer = new zcObserverLogEventListener();
        $this->assertInstanceOf('zcObserverLogEventListener', $observer);
    }

    public function testFilterArrayElements()
    {
        $observer = new zcObserverLogEventListener();
        $data = array('x' => 'abc', 'password' => 'abc');
        $result = $observer::filterArrayElements($data);
        $this->assertStringNotContainsString('abc', print_r($result, true));
        $this->assertArrayNotHasKey('x', $result);
        $this->assertArrayNotHasKey('password', $result);
    }

    public function testParseForMaliciousContent()
    {
        define('CHARSET', 'utf-8');
        $data = 'This is malicious <script>alert(123);</script> code.';
        $observer = new zcObserverLogEventListener();
        $result = $observer::parseForMaliciousContent($data);

        $this->assertNotFalse($result, 'Should not return false');
        $this->assertStringNotContainsString('<script>', $result, 'Should be escaped');
    }

    public function testPrepareLogData()
    {
        define('CHARSET', 'utf-8');
        $message_to_log = array('field1' => 'abcdefg');
        $requested_severity = 'warning';
        $_POST = array('name' => 'x', 'desc' => 'y');
        $observer = new zcObserverLogEventListener();
        $result = $observer::prepareLogdata($message_to_log, $requested_severity);

        $this->assertEquals($result['severity'], 'warning');
        $this->assertStringContainsString('abcdefg', $result['specific_message']);
    }

    public function testPrepareMaliciousLogData()
    {
        define('CHARSET', 'utf-8');
        $_SERVER['REMOTE_ADDR'] = 'localhost';
        $message_to_log = 'bad <iframe>';
        $requested_severity = 'info';
        $_POST = array('name' => 'risky <script> content', 'desc' => 'yes');
        // set up the logWriter dependencies
        $file = $this->initTestFileSystem(true);
        $observer = new zcObserverLogWriterTextfile();
        $observer->setLogFilename($file);

        // test for expected notice
        $observer2 = new zcObserverLogEventListener();
        $stdClass = new \stdClass();
        $result = $observer2->updateNotifyAdminActivityLogEvent($stdClass, '', $message_to_log, $requested_severity);

        // and test that the malicious code doesn't appear in the log
        $var = file($file);
        $line = sizeof($var) - 1;
        $this->assertEquals('notice', substr($var[$line], 0, 6), 'should see notify instead of info');
        $this->assertStringContainsString('[&lt;iframe]', $var[$line], 'should find converted iframe tag');
        $this->assertStringContainsString('[&lt;script]', $var[$line], 'should find the script tag converted');
        $this->assertStringContainsString(WARNING_REVIEW_ROGUE_ACTIVITY, $var[$line], 'warning should be present');
    }

    public function testUpdateNotifyAdminActivityLogEvent()
    {
        define('CHARSET', 'utf-8');
        $message_to_log = '';
        $requested_severity = 'warning';
        $_POST = array('name' => 'x', 'desc' => 'y');

        // set up the logWriter dependencies
        $file = $this->initTestFileSystem();
        $observer = new zcObserverLogWriterTextfile();
        $observer->setLogFilename($file);
        $this->assertFileExists($file);

        // now trigger the notifier
        $observer = new zcObserverLogEventListener();
        $stdClass = new \stdClass();
        $result = $observer->updateNotifyAdminActivityLogEvent($stdClass, '', $message_to_log, $requested_severity);

        // and test that the message appears in the log
        $var = file($file);
        $line = sizeof($var) - 1;
        $this->assertStringContainsString('Accessed page [testsuite]', $var[$line]); // should find the message
    }

    /* filewriter */

    public function testFileLogWriterInstantiation()
    {
        $observer = new zcObserverLogWriterTextfile();
        $this->assertInstanceOf('zcObserverLogWriterTextfile', $observer);
    }


    public function testFileLogWriterUpdateToEmptyLogFile()
    {
        $file = $this->initTestFileSystem(true, '');
        $data = array('severity' => 'warning', 'ip_address' => 'localhost', 'page_accessed' => 'testEmptyLogfile');

        $observer = new zcObserverLogWriterTextfile();
        $observer->setLogFilename($file);
        $stdClass = new \stdClass();
        $observer->updateNotifyAdminFireLogWriters($stdClass, '', $data);
        $this->assertFileExists($file);

        $var = file($file);
        $line = sizeof($var) - 1;

        $this->assertEquals(2, sizeof($var), 'Should have more than two rows: the reset row plus a data row');
        $this->assertEquals(substr($var[0], 0, 6), 'notice', 'The init record should be notice');
        $this->assertStringContainsString('Logging started.', $var[0], 'Should find an init message on first row');
        $this->assertStringNotContainsString('Logging started.', $var[1], 'Should not find an init on the next row');
        $this->assertStringNotContainsString('Log reset', $var[1], 'Should find an init on the next row');

        $this->assertEquals(substr($var[$line], 0, strlen($data['severity'])), 'warning'); // should find the severity level
        $this->assertStringContainsString('testEmptyLogfile', $var[$line]); // should find the message
    }

    public function testFileLogWriterUpdateToMissingLogFile()
    {
        $file = $this->initTestFileSystem(false);
        $data = array('severity' => 'warning', 'ip_address' => 'localhost', 'page_accessed' => 'testMissingLogfile');

        $observer = new zcObserverLogWriterTextfile();
        $observer->setLogFilename($file);
        $stdClass = new \stdClass();
        $observer->updateNotifyAdminFireLogWriters($stdClass, '', $data);

        $this->assertFileExists($file, 'File must exist.');

        $var = file($file);
        $line = sizeof($var) - 1;

        $this->assertEquals(2, sizeof($var), 'Should have more than two rows: the reset row plus a data row');
        $this->assertEquals(substr($var[0], 0, 6), 'notice', 'The init record should be notice');
        $this->assertStringContainsString('Logging started.', $var[0], 'Should find an init message on first row');
        $this->assertStringNotContainsString('Logging started.', $var[1], 'Should not find an init on the next row');
        $this->assertStringNotContainsString('Log reset', $var[1], 'Should find an init on the next row');

        $this->assertEquals(substr($var[$line], 0, strlen($data['severity'])), 'warning'); // should find the severity level
        $this->assertStringContainsString('testMissingLogfile', $var[$line]); // should find the message
    }


    public function testFileLogWriterUpdateToRegularLogFile()
    {
        $file = $this->initTestFileSystem(true, 'placeholder');
        $data = array('severity' => 'warning', 'ip_address' => 'localhost', 'page_accessed' => 'testLogWriterUpdate');

        $observer = new zcObserverLogWriterTextfile();
        $observer->setLogFilename($file);
        $stdClass = new \stdClass();
        $observer->updateNotifyAdminFireLogWriters($stdClass, '', $data);
        $this->assertFileExists($file);

        $var = file($file);
        $line = sizeof($var) - 1;

        $this->assertGreaterThan(1, sizeof($var));
        $this->assertStringNotContainsString('Log reset', $var[0]); // should not find a reset message

        $this->assertEquals(substr($var[$line], 0, strlen($data['severity'])), 'warning'); // should find the severity level
        $this->assertStringContainsString('testLogWriterUpdate', $var[$line]); // should find the message
    }

    public function testFileLogWriterReset()
    {
        $file = $this->initTestFileSystem(true, 'This is dummy data which should disappear during reset');
        $observer = new zcObserverLogWriterTextfile();
        $observer->setLogFilename($file);
        $observer->updateNotifyAdminFireLogWriterReset();

        $this->assertFileExists($file);

        $var = file($file);
        $this->assertEquals(1, sizeof($var));
        $this->assertStringNotContainsString('dummy data', $var[0]); // should not find the dummy data
        $this->assertStringContainsString('Log reset by', $var[0]); // should find the reset notice
    }

    public function testFileLogWriterResetViaListener()
    {
        $file = $this->initTestFileSystem(true, 'This is dummy data which should disappear during reset');
        $observer = new zcObserverLogWriterTextfile();
        $observer->setLogFilename($file);
        $observer2 = new zcObserverLogEventListener();
        $observer2->updateNotifyAdminActivityLogReset();
        $this->assertFileExists($file);
        $var = file($file);
        $this->assertEquals(1, sizeof($var));
        $this->assertStringNotContainsString('dummy data', $var[0]); // should not find the dummy data
        $this->assertStringContainsString('Log reset by', $var[0]); // should find the reset notice
    }

    public function testFileLogWriterUpdate()
    {
        $file = $this->initTestFileSystem(true, 'placeholder');
        $data = array('severity' => 'warning', 'ip_address' => 'localhost', 'page_accessed' => 'testLogWriterUpdate');

        $observer = new zcObserverLogWriterTextfile();
        $observer->setLogFilename($file);
        $stdClass = new \stdClass();
        $observer->updateNotifyAdminFireLogWriters($stdClass, '', $data);
        $this->assertFileExists($file);

        $var = file($file);
        $line = sizeof($var) - 1;

        $this->assertGreaterThan(1, sizeof($var));
        $this->assertStringNotContainsString('Log reset', $var[0]); // should not find a reset message

        $this->assertEquals(substr($var[$line], 0, strlen($data['severity'])), 'warning'); // should find the severity level
        $this->assertStringContainsString('testLogWriterUpdate', $var[$line]); // should find the message
    }

    public function testHelperFunctionZenRecordAdminActivity()
    {
        global $zco_notifier;
        $zco_notifier = new notifier;
        define('CHARSET', 'utf-8');
        $message = '1abcdefgh';
        $severity = 'critical';

        $file = $this->initTestFileSystem(true, 'placeholder');

        $observer = new zcObserverLogWriterTextfile();
        $observer->setLogFilename($file);
        $observer2 = new zcObserverLogEventListener();

        zen_record_admin_activity($message, $severity);

        $this->assertFileExists($file);

        $var = file($file);
        $line = sizeof($var) - 1;

        $this->assertGreaterThan(1, sizeof($var));
        $this->assertEquals(substr($var[$line], 0, strlen($severity)),
            $severity); // test that the specified severity passes through
        $this->assertStringContainsString($message, $var[$line]); // should find the message
    }


    /* ********************************************************* */

    /** db writer unit tests (note: other methods are tested using functional db tests **/
    public function testDbLogWriterInstantiation()
    {
        $this->markTestIncomplete(
            'This test has not been implemented yet. Must update the mock.'
        );
        $observer = new zcObserverLogWriterDatabase();
        $this->assertInstanceOf('zcObserverLogWriterDatabase', $observer);
    }

    public function testDbPrepareLogData()
    {
        $this->markTestIncomplete(
            'This test has not been implemented yet. Must update the mock.'
        );
        $specific_message = 'test1\ntest2';
        $severity = 'warning';
        $postdata = json_encode(array('name' => 'x', 'desc' => 'y'));
        $flagged = false;
        $notes = false;

        $log_data = array(
            'event_epoch_time' => time(),
            'admin_id' => 0,
            'page_accessed' => 'testpage',
            'page_parameters' => preg_replace('/(&amp;|&)$/', '', '&amp;item1=abc&amp;item2=defg'),
            'specific_message' => $specific_message,
            'ip_address' => 'localhost',
            'postdata' => $postdata,
            'flagged' => $flagged,
            'attention' => ($notes === false ? '' : $notes),
            'severity' => $severity,
        );

        $observer = new zcObserverLogWriterDatabase();
        $result = $observer->dbPrepareLogData($log_data);

        $this->assertTrue($result[5]['fieldName'] == 'gzpost' && $result[5]['value'] == gzdeflate($postdata, 7));
        $this->assertTrue($result[6]['fieldName'] == 'flagged' && $result[6]['value'] == $flagged);
        $this->assertTrue($result[8]['fieldName'] == 'severity' && $result[8]['value'] == $severity);
        $this->assertTrue($result[9]['fieldName'] == 'logmessage' && $result[9]['value'] == "test1\ntest2"); // note that this test compares using double-quotes, vs the original string which had single quotes
    }
}
