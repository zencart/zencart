<?php
/**
 * File functions
 *
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id:  Modified in v3.0 $
 */
use Zencart\FileSystem\FileSystem;
use Zencart\ResourceLoaders\HtmlIncludesFinder;

/**
 * build a list of directories in a specified parent folder
 * (formatted in id/text pairs for SELECT boxes)
 *
 * @param string $parent_folder
 * @param string $default_text
 * @return array (id/text pairs)
 *
 * @since ZC v1.5.5
 */
function zen_build_subdirectories_array($parent_folder = '', $default_text = 'Main Directory')
{
    if (empty($parent_folder)) {
        $parent_folder = DIR_FS_CATALOG_IMAGES;
    }

    $dir = glob($parent_folder . '*', GLOB_ONLYDIR);

    if (empty($dir)) {
        return [];
    }

    $dir_info = [];
    $dir_info[] = ['id' => '', 'text' => $default_text];
    foreach ($dir as $file) {
        $file = basename($file);
        $dir_info[] = ['id' => $file . '/', 'text' => $file];
    }

    return $dir_info;
}

/**
 * Get an array of filenames found in the specified directory, having the specified extension.
 * Includes full path of folders and filename. To get just filename, call basename() on each entry in returned result
 * Sorted alphabetically. Ignores subdirectories.
 *
 * @param string $directory_path
 * @param string $extension
 * @return array
 * @since ZC v2.0.0
 */
function zen_get_files_in_directory(string $directory_path, string $extension = 'php'): array
{
    if (false === zen_directory_is_in_application_dir($directory_path)) {
        return [];
    }

    if (!is_dir($directory_path)) {
        return [];
    }

    $pattern = $directory_path;
    if (!empty($extension)) {
        $pattern = rtrim($pattern, '/') . '/*.' . trim($extension, './');
    }

    return glob($pattern) ?? [];
}

/**
 * security check: ensure requested directory relates to this application
 * @since ZC v2.0.0
 */
function zen_directory_is_in_application_dir(string $dir_to_check): bool
{
    if (IS_ADMIN_FLAG === true) {
        if (is_dir(DIR_FS_ADMIN . $dir_to_check)) {
            return true;
        }
        // make sure it's within the application subtree
        if (str_starts_with($dir_to_check, DIR_FS_ADMIN)) {
            return true;
        }
    }

    if (is_dir(DIR_FS_CATALOG . $dir_to_check)) {
        return true;
    }
    // make sure it's within the application subtree
    if (str_starts_with($dir_to_check, DIR_FS_CATALOG)) {
        return true;
    }

    return false;
}

/**
 * Full path of an image file, given its name relative to the catalog images directory as stored for
 * products, categories, banners and so on. Returns false unless the name refers to an existing file
 * inside the images directory, so a stored name such as "../includes/configure.php" can't be used to
 * delete another file.
 *
 * The name is checked as written, not resolved, so folders under the images directory may be symbolic
 * links to other storage. Deleting a returned path that is itself a symbolic link removes only the link.
 * @since ZC v2.2.3
 */
function zen_get_catalog_image_file(?string $image_name): string|false
{
    if ($image_name === null || $image_name === '' || str_contains($image_name, "\0")) {
        return false;
    }

    // a relative name with no '..' segment, whichever separator it uses
    $name = str_replace('\\', '/', $image_name);
    if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) || in_array('..', explode('/', $name), true)) {
        return false;
    }

    $images_dir = defined('DIR_FS_CATALOG_IMAGES') ? DIR_FS_CATALOG_IMAGES : DIR_FS_CATALOG . DIR_WS_IMAGES;
    $images_dir_real = realpath($images_dir);
    if ($images_dir_real === false) {
        return false;
    }
    $file = rtrim($images_dir_real, '/\\') . DIRECTORY_SEPARATOR . $name;

    return is_file($file) ? $file : false;
}

/**
 * find template or default file
 * @param string $check_directory
 * @param string $check_file
 * @param bool $dir_only
 * @return string
 * @since ZC v1.2.0d
 */
function zen_get_file_directory(string $check_directory, string $check_file, bool|string $dir_only = false): string
{
    global $template_dir;

    $zv_filename = $check_file;
    if (!str_ends_with($zv_filename, '.php')) {
        $zv_filename .= '.php';
    }

    $zv_directory = $check_directory;
    foreach (zen_get_template_inheritance_chain($template_dir) as $chainTemplateKey) {
        $candidateDirectory = rtrim($check_directory, '/') . '/' . $chainTemplateKey . '/';
        if (file_exists($candidateDirectory . $zv_filename)) {
            $zv_directory = $candidateDirectory;
            break;
        }
    }

    $check_directory = rtrim($check_directory, '/') . '/';
    $dir_only = ($dir_only === true || $dir_only === 'true');

    if (!str_contains($check_directory, '/html_includes/')) {
        if (is_file($check_directory . $template_dir . '/' . $zv_filename)) {
            $zv_directory = $check_directory . $template_dir . '/';
        } else {
            $zv_directory = $check_directory;
        }

        if ($dir_only === true) {
            return $zv_directory;
        }

        return $zv_directory . $zv_filename;
    }

    global $installedPlugins;
    $language = str_replace([DIR_FS_CATALOG, DIR_WS_LANGUAGES, 'html_includes', '//'], '', $check_directory);
    $htmlIncludesFinder = new HtmlIncludesFinder(new FileSystem(), $installedPlugins, $language, $template_dir);

    // -----
    // The returned value includes both the file's directory and filename.
    //
    $dir_filename = $htmlIncludesFinder->find($zv_filename, false);
    if ($dir_filename === false) {
        $dir_filename = $check_directory . $zv_filename;
    } 

    return ($dir_only === false) ? $dir_filename : pathinfo($dir_filename, PATHINFO_DIRNAME);
}

/**
 * @since ZC v1.5.8
 */
function zen_include_language_file($file, $folder, $page)
{
    global $messageStack, $languageLoader;
    if (IS_ADMIN_FLAG === true) {
        $lang_file = zen_get_file_directory(DIR_FS_CATALOG . DIR_WS_LANGUAGES . $_SESSION['language'] . $folder, $file, 'false');
    } else {
        $lang_file = zen_get_file_directory(DIR_WS_LANGUAGES . $_SESSION['language'] . $folder, $file, 'false');
    }
    if ($languageLoader->hasLanguageFile(DIR_FS_CATALOG . DIR_WS_LANGUAGES,  $_SESSION['language'], $file, $folder)) {
        $languageLoader->loadExtraLanguageFiles(DIR_FS_CATALOG . DIR_WS_LANGUAGES,  $_SESSION['language'], $file, $folder);
    } else {
        if ($page === 'inline') {
?>
          <div class="messageStackCaution">
             <?php echo WARNING_COULD_NOT_LOCATE_LANG_FILE . $lang_file; ?>
          </div>
<?php
        } else {
            if (is_object($messageStack)) {
                if (IS_ADMIN_FLAG === false) {
                    $messageStack->add($page, WARNING_COULD_NOT_LOCATE_LANG_FILE . $lang_file, 'caution');
                } else {
                    $messageStack->add_session(WARNING_COULD_NOT_LOCATE_LANG_FILE . $lang_file, 'caution');
                }
            }
        }
        return false;
    }
    return true;
}

/**
 * find module directory
 * include template specific immediate /modules files
 * new_products, products_new_listing, featured_products, featured_products_listing, product_listing, specials_index, upcoming,
 * products_all_listing, products_discount_prices, also_purchased_products
 * @param string $check_file
 * @param bool $dir_only
 * @return string
 * @since ZC v1.2.0d
 */
function zen_get_module_directory($check_file, $dir_only = false)
{
    global $template_dir;

    $zv_filename = $check_file;
    if (strpos($zv_filename, '.php') === false) $zv_filename .= '.php';

    $template_dir_select = '';
    foreach (zen_get_template_catalog_override_directories($template_dir, 'includes/modules') as $directory) {
        if (file_exists(DIR_FS_CATALOG . $directory . $zv_filename)) {
            if (str_starts_with($directory, 'includes/modules/')) {
                $template_dir_select = substr($directory, strlen('includes/modules/'));
            } else {
                $template_dir_select = '../../' . $directory;
            }
            break;
        }
    }

    if ($dir_only === true || $dir_only == 'true') {
        return $template_dir_select;
    }

    return $template_dir_select . $zv_filename;
}

/**
 * @param string $check_file
 * @return string
 * @since ZC v1.5.7
 */
function zen_get_module_sidebox_directory($check_file)
{
    global $template_dir;

    $zv_filename = $check_file;
    if (strpos($zv_filename, '.php') === false) $zv_filename .= '.php';

    $template_dir_select = 'sideboxes/';
    foreach (zen_get_template_catalog_override_directories($template_dir, 'includes/modules/sideboxes') as $directory) {
        if (file_exists(DIR_FS_CATALOG . $directory . $zv_filename)) {
            if (str_starts_with($directory, 'includes/modules/')) {
                $template_dir_select = substr($directory, strlen('includes/modules/'));
            } else {
                $template_dir_select = '../../' . $directory;
            }
            break;
        }
    }

    return $template_dir_select . $zv_filename;
}

/**
 * Find module directory for admin product-type modules
 * @since ZC v2.0.0
 */
function zen_get_admin_module_from_directory(int $product_type, string $filename_to_check, bool $dir_only = false): string
{
    $dir = DIR_WS_MODULES;
    $product_type_foldername = zen_get_handler_from_type($product_type);
    $coreTypeDir = DIR_WS_MODULES . $product_type_foldername . '/';

    if (is_dir($coreTypeDir)) {
        // Core ships this directory for every product type it recognizes, even ones with
        // no per-type overrides yet -- e.g. admin/includes/modules/product/ ships empty on
        // purpose, see HOW_OVERRIDES_WORK_HERE.txt in that directory. Its mere existence
        // means core already owns this type, so a plugin isn't offered a fallback here even
        // when this specific file is missing from it.
        if (file_exists($coreTypeDir . $filename_to_check)) {
            $dir = $coreTypeDir;
        }
    } else {
        // No admin/includes/modules/ directory at all for this type -- core has never
        // shipped anything for it, so it must be a new product type a plugin registered.
        // Check installed plugins for an admin/includes/modules/<type_handler>/ directory
        // of their own, so that plugin doesn't need its admin module files physically
        // copied into DIR_WS_MODULES. Mirrors Zencart\FileSystem\FileSystem::findPluginAdminPage().
        global $installedPlugins;
        foreach ($installedPlugins ?? [] as $plugin) {
            $pluginDir = DIR_FS_CATALOG . 'zc_plugins/' . $plugin['unique_key'] . '/' . $plugin['version'];
            $resolvedPluginDir = realpath($pluginDir);
            if ($resolvedPluginDir === false) {
                continue;
            }

            $moduleDir = $pluginDir . '/admin/includes/modules/' . $product_type_foldername . '/';
            $realModuleFile = realpath($moduleDir . $filename_to_check);
            if ($realModuleFile === false || strpos($realModuleFile, $resolvedPluginDir) !== 0) {
                continue;
            }

            $dir = $moduleDir;
            break;
        }
    }

    // As of v2.0.0 $dir_only is not currently used by core code, but is here for the convenience of plugins.
    if ($dir_only === true) {
        return $dir;
    }

    return $dir . $filename_to_check;
}

/**
 * Find index_filters directory
 * suitable for including template-specific immediate /modules files, such as:
 * new_products, products_new_listing, featured_products, featured_products_listing, product_listing, specials_index, upcoming,
 * products_all_listing, products_discount_prices, also_purchased_products
 * @param $check_file
 * @param bool $dir_only
 * @return false|mixed|string
 * @since ZC v1.3.0
 */
function zen_get_index_filters_directory($check_file, $dir_only = false)
{
    global $template_dir;
    $zv_filename = $check_file;
    if (strpos($zv_filename, '.php') === false) $zv_filename .= '.php';
    $checkArray = [];
    foreach (zen_get_template_catalog_override_directories($template_dir, 'includes/index_filters') as $directory) {
        $checkArray[] = $directory . $zv_filename;
    }
    $checkArray[] = DIR_WS_INCLUDES . 'index_filters/' . $zv_filename;
    foreach (zen_get_template_catalog_override_directories($template_dir, 'includes/index_filters') as $directory) {
        $checkArray[] = $directory . 'default_filter.php';
    }
    foreach ($checkArray as $key => $val) {
        if (file_exists($val)) {
            return ($dir_only === true || $dir_only == 'true') ? $val = substr($val, 0, strpos($val, '/')) : $val;
        }
    }
    return DIR_WS_INCLUDES . 'index_filters/' . 'default_filter.php';
}


/** @deprecated not used anywhere in core code  (was in v1.0.0 but never used) */
function zen_get_file_permissions($mode)
{
// determine type
    if (($mode & 0xC000) == 0xC000) { // unix domain socket
        $type = 's';
    } elseif (($mode & 0x4000) == 0x4000) { // directory
        $type = 'd';
    } elseif (($mode & 0xA000) == 0xA000) { // symbolic link
        $type = 'l';
    } elseif (($mode & 0x8000) == 0x8000) { // regular file
        $type = '-';
    } elseif (($mode & 0x6000) == 0x6000) { //bBlock special file
        $type = 'b';
    } elseif (($mode & 0x2000) == 0x2000) { // character special file
        $type = 'c';
    } elseif (($mode & 0x1000) == 0x1000) { // named pipe
        $type = 'p';
    } else { // unknown
        $type = '?';
    }

// determine permissions
    $owner['read'] = ($mode & 00400) ? 'r' : '-';
    $owner['write'] = ($mode & 00200) ? 'w' : '-';
    $owner['execute'] = ($mode & 00100) ? 'x' : '-';
    $group['read'] = ($mode & 00040) ? 'r' : '-';
    $group['write'] = ($mode & 00020) ? 'w' : '-';
    $group['execute'] = ($mode & 00010) ? 'x' : '-';
    $world['read'] = ($mode & 00004) ? 'r' : '-';
    $world['write'] = ($mode & 00002) ? 'w' : '-';
    $world['execute'] = ($mode & 00001) ? 'x' : '-';

// adjust for SUID, SGID and sticky bit
    if ($mode & 0x800) $owner['execute'] = ($owner['execute'] == 'x') ? 's' : 'S';
    if ($mode & 0x400) $group['execute'] = ($group['execute'] == 'x') ? 's' : 'S';
    if ($mode & 0x200) $world['execute'] = ($world['execute'] == 'x') ? 't' : 'T';

    return $type .
        $owner['read'] . $owner['write'] . $owner['execute'] .
        $group['read'] . $group['write'] . $group['execute'] .
        $world['read'] . $world['write'] . $world['execute'];
}

/**
 * delete a file
 *
 * @TODO - refactor to bypass the use of the global $zen_remove_error and use a return value instead
 * @TODO - and give it a more meaningful name at the same time
 *
 * @param string $source
 * @since ZC v1.0.3
 */
function zen_remove($source)
{
    global $messageStack, $zen_remove_error;

    $zen_remove_error = false;

    if (is_dir($source)) {
        $dir = dir($source);
        while ($file = $dir->read()) {
            if (($file != '.') && ($file != '..')) {
                if (is_writeable($source . '/' . $file)) {
                    zen_remove($source . '/' . $file);
                } else {
                    $messageStack->add(sprintf(ERROR_FILE_NOT_REMOVEABLE, $source . '/' . $file), 'error');
                    $zen_remove_error = true;
                }
            }
        }
        $dir->close();

        if (is_writeable($source)) {
            rmdir($source);
            zen_record_admin_activity('Removed directory from server: [' . $source . ']', 'notice');
        } else {
            $messageStack->add(sprintf(ERROR_DIRECTORY_NOT_REMOVEABLE, $source), 'error');
            $zen_remove_error = true;
        }
    } else {
        if (is_writeable($source)) {
            unlink($source);
            zen_record_admin_activity('Deleted file from server: [' . $source . ']', 'notice');
        } else {
            $messageStack->add(sprintf(ERROR_FILE_NOT_REMOVEABLE, $source), 'error');
            $zen_remove_error = true;
        }
    }
}

/**
 * attempt to make the specified file read-only
 *
 * @return boolean
 * @var string
 * @since ZC v1.3.9a
 */
function set_unwritable($filepath)
{
    return @chmod($filepath, 0444);
}


/**
 * function to override PHP's is_writable() which can occasionally be unreliable due to O/S and F/S differences
 * attempts to open the specified file for writing. Returns true if successful, false if not.
 * if a directory is specified, uses PHP's is_writable() anyway
 *
 * @param string $filepath
 * @param bool $make_unwritable
 * @return boolean
 * @since ZC v1.3.8
 */
function is__writeable($filepath, $make_unwritable = true)
{
    if (is_dir($filepath)) return is_writable($filepath);
    $fp = @fopen($filepath, 'a');
    if ($fp) {
        @fclose($fp);
        if ($make_unwritable) set_unwritable($filepath);
        $fp = @fopen($filepath, 'a');
        if ($fp) {
            @fclose($fp);
            return true;
        }
    }
    return false;
}


/**
 * @TODO - refactor where this is used, to find a better way of displaying whatever is needed
 * @param string $filename
 * @return string
 * @since ZC v1.5.7
 */
function zen_get_uploaded_file(string $filename)
{
    $parts = explode(". ", $filename, 2);
    $filenum = $parts[0];
    $filename = $parts[1];
    $file_parts = explode(".", $filename, 2);
    $filetype = $file_parts[count($file_parts) - 1];
    return $filenum . "." . $filetype;
}


/**
 * Obtain a list of .log/.xml files from the /logs/ folder
 * (and also /cache/ folder for backward compatibility of older modules which store logs there)
 *
 * If $maxToList == 'count' then it returns the total number of files found
 * If an integer is passed, then an array of files is returned, including paths, filenames, and datetime details
 *
 * @param string|int $maxToList (integer or 'count')
 * @return array|int
 *
 * inspired by log checking suggestion from Steve Sherratt (torvista)
 * @since ZC v1.5.5
 */
function get_logs_data($maxToList = 'count')
{
    global $zcDate;

    if (!defined('DIR_FS_LOGS')) define('DIR_FS_LOGS', DIR_FS_CATALOG . 'logs');
    if (!defined('DIR_FS_SQL_CACHE')) define('DIR_FS_SQL_CACHE', DIR_FS_CATALOG . 'cache');
    $logs = array();
    $file = array();
    $i = 0;
    foreach (array(DIR_FS_LOGS, DIR_FS_SQL_CACHE) as $purgeFolder) {
        $purgeFolder = rtrim($purgeFolder, '/');
        if (!file_exists($purgeFolder) || !is_dir($purgeFolder)) continue;

        $dir = dir($purgeFolder);
        while ($logfile = $dir->read()) {
            if (substr($logfile, 0, 1) == '.') continue;
            if (!preg_match('/.*(\.log|\.xml)$/', $logfile)) continue; // xml allows for usps debug

            if ($maxToList != 'count') {
                $filename = $purgeFolder . '/' . $logfile;
                $logs[$i]['path'] = $purgeFolder . "/";
                $logs[$i]['filename'] = $logfile;
                $logs[$i]['filesize'] = @filesize($filename);
                $logs[$i]['unixtime'] = @filemtime($filename);
                $logs[$i]['datetime'] = $zcDate->output(DATE_TIME_FORMAT, $logs[$i]['unixtime']);
            }
            $i++;
            if ($maxToList != 'count' && $i >= $maxToList) break;
        }
        $dir->close();
        unset($dir);
    }

    if ($maxToList == 'count') return $i;

    $logs = zen_sort_array($logs, 'unixtime', SORT_DESC);
    return $logs;
}
