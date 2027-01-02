<?php
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @copyright Portions Copyright 2003 osCommerce
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: lat9 2026 Feb 28 Modified in v2.2.1 $
*/

$define = [
    'HEADING_TITLE' => 'Admin Users',
    'IMAGE_ADD_USER' => 'Add User',
    'TEXT_ADMIN_PROFILE' => 'Profile',
    'TEXT_CHOOSE_PROFILE' => 'Choose Profile',
    'TEXT_NO_USERS_FOUND' => 'No Admin Users found',
    'TEXT_PASS_LAST_CHANGED' => 'Pwd Last Change',
    'TEXT_BUTTON_EXEMPT' => 'Make Exempt',
    'TEXT_BUTTON_UNEXEMPT' => 'Un-Exempt',
    'TEXT_CONFIRM_DELETE' => 'Delete requested. Please confirm: ',
    'TEXT_CONFIRM_EXEMPT' => 'Exempt requested. Please confirm: ',
    'TEXT_CONFIRM_UNEXEMPT' => 'Exemption Reset requested. Please confirm: ',
    'TEXT_CONFIRM_RESET' => 'Reset requested. Please confirm: ',
    'ERROR_NO_USER_DEFINED' => 'The option requested requires a username to be specified.',
    'ERROR_USER_MUST_HAVE_PROFILE' => 'User must be assigned a profile.',
    'ERROR_DUPLICATE_USER' => 'Sorry, an admin user of that name already exists. Please select another name.',
    'ERROR_ADMIN_NAME_TOO_SHORT' => 'Admin user names must have at least %s characters.',
    'ERROR_PASSWORD_TOO_SHORT' => 'Passwords must contain at least %s characters.',
    'SUCCESS_NEW_USER_ADDED' => 'New Admin User "%s" created.',
    'SUCCESS_PASSWORD_UPDATED' => 'Password updated.',
    'ERROR_ADMIN_INVALID_EMAIL_ADDRESS' => 'The email address you provided seems to be invalid.',
    'ERROR_ADMIN_INVALID_CHARS_IN_USERNAME' => 'The admin username you entered contains invalid characters.',
    'ERROR_CANNOT_DELETE_LAST_ADMIN' => 'Error: You cannot delete the last remaining admin user.',
    'ERROR_CANNOT_DELETE_SELF' => 'Error: You cannot delete your own admin account.',
];

return $define;
