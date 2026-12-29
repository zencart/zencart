#
# * This SQL script upgrades the core Zen Cart database structure from v2.2.x to v2.3.0
# *
# * @access private
# * @copyright Copyright 2003-2026 Zen Cart Development Team
# * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
# * @version $Id:  Modified in v2.3.0 $
#

############ IMPORTANT INSTRUCTIONS ###############
#
# * Zen Cart uses the zc_install/index.php program to do database upgrades
# * This SQL script is intended to be used by running zc_install
# * It is *not* recommended to simply run these statements manually via any other means
# * ie: not via phpMyAdmin or via the Install SQL Patch tool in Zen Cart admin
# * The zc_install program catches possible problems and also handles table-prefixes automatically
# *
# * To use the zc_install program to do your database upgrade:
# * a. Upload the NEWEST zc_install folder to your server
# * b. Surf to zc_install/index.php via your browser
# * c. On the System Inspection page, scroll to the bottom and click on Database Upgrade
# *    NOTE: do NOT click on the "Install" button, because that will erase your database.
# * d. On the Database Upgrade screen, you will be presented with a list of checkboxes for
# *    various Zen Cart versions, with the recommended upgrades already pre-selected.
# * e. Verify the checkboxes, then scroll down and enter your Zen Cart Admin username
# *    and password, and then click on the Upgrade button.
# * f. If any errors occur, you will be notified. Some warnings can be ignored.
# * g. When done, you will be taken to the Finished page.
#
#####################################################

#PROGRESS_FEEDBACK:!TEXT=Purging caches ...
# Clear out active customer sessions. Truncating helps the database clean up behind itself.
TRUNCATE TABLE whos_online;
TRUNCATE TABLE db_cache;
#DELETE FROM customer_password_reset_tokens WHERE created_at > DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1440 MINUTE);


#PROGRESS_FEEDBACK:!TEXT=Updating table structures!
ALTER TABLE `products` ADD `products_cty_origin` INT(11) NULL AFTER `products_height`;
ALTER TABLE `products` ADD `products_hstariff` VARCHAR(32) NULL DEFAULT NULL AFTER `products_cty_origin`;

#PROGRESS_FEEDBACK:!TEXT=Updating configuration settings...
INSERT INTO product_type_layout (configuration_title, configuration_key, configuration_value, configuration_description, product_type_id, sort_order, set_function, date_added) VALUES ('Show Country of Manufacture', 'SHOW_PRODUCT_INFO_COUNTRY_OF_MANUFACTURE', '0', 'Display Country of Original Manufacture 0= off 1= on', '0', '15', 'zen_cfg_select_drop_down(array(array(\'id\'=>\'1\', \'text\'=>\'True\'), array(\'id\'=>\'0\', \'text\'=>\'False\')), ', now());

# Removing PA-DSS mentions and replacing them with PCI-DSS mentions
UPDATE configuration SET configuration_title = 'PCI-DSS Admin Session Timeout Enforced?', configuration_description = 'PCI-DSS Compliance requires that any Admin login sessions expire after 15 minutes of inactivity. <strong>Disabling this makes your site NON-COMPLIANT with PCI-DSS rules, thus invalidating any certification.</strong>' WHERE configuration_key = 'PADSS_ADMIN_SESSION_TIMEOUT_ENFORCED' LIMIT 1;
UPDATE configuration SET configuration_title = 'PCI-DSS Strong Password Rules Enforced?', configuration_description = 'PCI-DSS Compliance requires that admin passwords must be changed after 90 days and cannot re-use the last 4 passwords. <strong>Disabling this makes your site NON-COMPLIANT with PCI-DSS rules, thus invalidating any certification.</strong>' WHERE configuration_key = 'PADSS_PWD_EXPIRY_ENFORCED' LIMIT 1;
UPDATE configuration SET configuration_title = 'PCI-DSS Ajax Checkout?', configuration_description = 'PCI-DSS Compliance requires that for some inbuilt payment methods, that we use ajax to draw the checkout confirmation screen. While this will only happen if one of those payment methods is actually present, some people may want the traditional checkout flow <strong>Disabling this makes your site NON-COMPLIANT with PCI-DSS rules, thus invalidating any certification.</strong>' WHERE configuration_key = 'PADSS_AJAX_CHECKOUT' LIMIT 1;



#PROGRESS_FEEDBACK:!TEXT=Finalizing ... Done!

#### VERSION UPDATE STATEMENTS
## THE FOLLOWING 2 SECTIONS SHOULD BE THE "LAST" ITEMS IN THE FILE, so that if the upgrade fails prematurely, the version info is not updated.
##The following updates the version HISTORY to store the prior version info (Essentially "moves" the prior version info from the "project_version" to "project_version_history" table
#NEXT_X_ROWS_AS_ONE_COMMAND:3
INSERT INTO project_version_history (project_version_key, project_version_major, project_version_minor, project_version_patch, project_version_date_applied, project_version_comment)
SELECT project_version_key, project_version_major, project_version_minor, project_version_patch1 as project_version_patch, project_version_date_applied, project_version_comment
FROM project_version;

## Now set to new version
SET @VERSION_MAJOR = '2';
SET @VERSION_MINOR = '3.0';
SET @DB_MAJOR = '2';
SET @DB_MINOR = '3.0';

UPDATE project_version
SET
    project_version_major = @VERSION_MAJOR,
    project_version_minor = @VERSION_MINOR,
    project_version_patch1 = '',
    project_version_patch1_source = '',
    project_version_patch2 = '',
    project_version_patch2_source = '',
    project_version_comment = CONCAT('Version Update to ', @VERSION_MAJOR, '.', @VERSION_MINOR),
    project_version_date_applied = now()
WHERE project_version_key = 'Zen-Cart Main';

UPDATE project_version 
SET 
    project_version_major = @DB_MAJOR,
    project_version_minor = @DB_MINOR,
    project_version_patch1 = '',
    project_version_patch1_source = '',
    project_version_patch2 = '',
    project_version_patch2_source = '',
    project_version_comment = CONCAT('Version Update to ', @DB_MAJOR, '.', @DB_MINOR),
    project_version_date_applied = now() 
WHERE project_version_key = 'Zen-Cart Database';

##### END OF UPGRADE SCRIPT
