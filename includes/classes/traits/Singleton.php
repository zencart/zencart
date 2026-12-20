<?php
/**
 *
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: Ian Wilson 2026 Jun 03 Modified in v2.2.3 $
 */

namespace Zencart\Traits;

/**
 * @since ZC v1.5.7
 */
trait Singleton
{
    private static array $instances = [];

    final protected function __construct() { }

    /**
     * @since ZC v1.5.7
     */
    final protected function __clone() { }

    /**
     * @since ZC v2.2.0
     */
    final public function __unserialize(array $data): void
    {
        throw new \BadMethodCallException("Cannot unserialize singleton");
    }

    /**
     * @since ZC v1.5.7
     */
    final public function __wakeup()
    {
        throw new \BadMethodCallException("Cannot unserialize singleton");
    }

    /**
     * @since ZC v1.5.7
     */
    public static function getInstance()
    {
        $cls = get_called_class(); // late-static-bound class name
        if (!isset(self::$instances[$cls])) {
            self::$instances[$cls] = new static;
        }
        return self::$instances[$cls];
    }
}
