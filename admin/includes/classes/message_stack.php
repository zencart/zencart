<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2025 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2025 Sep 18 Modified in v2.2.0 $
 */
if (!defined('IS_ADMIN_FLAG')) {
    die('Illegal Access');
}

/*
  Example usage:

  $messageStack = new messageStack();
  $messageStack->add('Error: Error 1', 'error');
  $messageStack->add('Error: Error 2', 'warning');
  if ($messageStack->size > 0) echo $messageStack->output();
*/

/**
 * @since ZC v1.0.3
 */
class messageStack extends boxTableBlock
{
    public int $size = 0;
    public array $errors = [];

    /**
     * @since ZC v1.0.3
     */
    public function add(string $message, string $type = 'error'): void
    {
        $message = trim($message);
        if ($message === '') {
            return;
        }

        /**
         * Check for duplicates, performing a quick return if the current request
         * matches an existing message.
         */
        foreach ($this->errors as $next_message) {
            if ($next_message['message'] === $message && $next_message['type'] === $type) {
                return;
            }
        }

        if ($type === 'error') {
            $the_message = ['params' => 'messageStackAlert alert alert-danger', 'text' => '<i class="fa-solid fa-2x fa-circle-exclamation"></i> ' . $message];
        } elseif ($type === 'warning') {
            $the_message = ['params' => 'messageStackAlert alert alert-warning', 'text' => '<i class="fa-solid fa-2x fa-circle-question"></i> ' . $message];
        } elseif ($type === 'info') {
            $the_message = ['params' => 'messageStackAlert alert alert-info', 'text' => '<i class="fa-solid fa-2x fa-circle-info"></i> ' . $message];
        } elseif ($type === 'success') {
            $the_message = ['params' => 'messageStackAlert alert alert-success', 'text' => '<i class="fa-solid fa-2x fa-circle-check"></i> ' . $message];
        } elseif ($type === 'caution') {
            $the_message = ['params' => 'messageStackAlert alert alert-warning', 'text' => '<i class="fa-solid fa-2x fa-circle-xmark"></i> ' . $message];
        } else {
            $the_message = ['params' => 'messageStackAlert alert alert-danger', 'text' => $message];
        }

        $the_message['message'] = $message;
        $the_message['type'] = $type;
        $this->errors[] = $the_message;

        $this->size++;
    }

    /**
     * @since ZC v1.0.3
     */
    public function add_session(string $message, string $type = 'error'): void
    {
        if (!isset($_SESSION['messageToStack']) || !is_array($_SESSION['messageToStack'])) {
            $_SESSION['messageToStack'] = [];
        }

        $_SESSION['messageToStack'][] = ['text' => $message, 'type' => $type];
    }

    /**
     * @since ZC v1.5.7
     */
    public function add_from_session(): void
    {
        if (!isset($_SESSION['messageToStack']) || !is_array($_SESSION['messageToStack'])) {
            return;
        }

        foreach ($_SESSION['messageToStack'] as $message) {
            $this->add(
                $message['text'] ?? '',
                $message['type'] ?? 'error'
            );
        }

        $_SESSION['messageToStack'] = [];
    }

    /**
     * @since ZC v1.0.3
     */
    public function reset(): void
    {
        $this->errors = [];
        $this->size = 0;
    }

    /**
     * @since ZC v1.0.3
     */
    public function output(string $class = '')
    {
        $this->table_data_parameters = 'class="messageBox"';
        return $this->tableBlock($this->errors);
    }
}
