<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

declare(strict_types=1);

namespace Tests\Unit\testsSundry;

use ReflectionClass;
use ReflectionMethod;
use Tests\Support\zcUnitTestCase;

/**
 * ajax.php calls any public method of an AJAX class named in the request. Each class therefore lists the
 * methods that may be requested in ALLOWED_METHODS, and that list must cover exactly the methods meant to be
 * called: nothing it inherits, and nothing missing, which would break the page that uses it.
 */
class AjaxAllowedMethodsTest extends zcUnitTestCase
{
    /**
     * @dataProvider ajaxClasses
     */
    public function testAllowedMethodsAreTheClassOwnPublicMethods(string $class): void
    {
        require_once DIR_FS_CATALOG . 'includes/classes/ajax/' . $class . '.php';
        $reflection = new ReflectionClass($class);

        $this->assertTrue($reflection->hasConstant('ALLOWED_METHODS'), $class . ' has no ALLOWED_METHODS list.');

        $own = [];
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() === $class && !$method->isConstructor() && !$method->isStatic()) {
                $own[] = $method->getName();
            }
        }
        $allowed = $reflection->getConstant('ALLOWED_METHODS');
        sort($own);
        sort($allowed);

        $this->assertSame($own, $allowed, $class . ' lists methods that differ from its own public methods.');
    }

    public static function ajaxClasses(): array
    {
        return [
            'payment' => ['zcAjaxPayment'],
            'admin notifications' => ['zcAjaxAdminNotifications'],
            'admin session change' => ['zcAjaxAdminSessionChange'],
            'admin date picker date check' => ['zcAjaxAdminDatePickerDateCheck'],
        ];
    }
}
