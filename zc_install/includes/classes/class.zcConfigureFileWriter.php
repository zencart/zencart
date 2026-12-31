<?php
/**
 * file contains zcConfigureFileWriter class
 * @copyright Copyright 2003-2024 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: DrByte 2024 Jan 11 Modified in v2.0.0-alpha1 $
 */

/**
 * zcConfigureFileWriter class
 */
class zcConfigureFileWriter
{
    public array $errors = [];
    protected array $replaceVars;

    /**
     * @param array $inputs the configure values to write
     * @param bool $keepExistingDatabase when true, refuse to write if an existing configure.php names a different database
     */
    public function __construct(protected array $inputs, protected bool $keepExistingDatabase = false)
    {
        $replaceVars = [];
        $replaceVars['INSTALLER_METHOD'] = (isset($inputs['installer_method'])) ? trim($inputs['installer_method']) : 'Zen Cart Installer';
        $replaceVars['DATE_NOW'] = date('D M d Y H:i:s');
        $replaceVars['CATALOG_HTTP_SERVER'] = trim($inputs['http_server_catalog'], '/ ');
        $replaceVars['DIR_WS_CATALOG'] = preg_replace('~//~', '/', '/' . trim($inputs['dir_ws_http_catalog'], ' /\\') . '/');
        $replaceVars['DIR_FS_CATALOG'] = rtrim($inputs['physical_path'], ' /\\') . '/';

        $replaceVars['DB_TYPE'] = trim($inputs['db_type']);
        if (empty($replaceVars['DB_TYPE'])) {
            $replaceVars['DB_TYPE'] = 'mysql';
        }

        $replaceVars['DB_PREFIX'] = trim($inputs['db_prefix']);

        $replaceVars['DB_CHARSET'] = trim($inputs['db_charset']);
        if (empty($replaceVars['DB_CHARSET'])) {
            $replaceVars['DB_CHARSET'] = 'utf8mb4';
        }

        $replaceVars['DB_SERVER'] = trim($inputs['db_host']);
        $replaceVars['DB_SERVER_USERNAME'] = trim($inputs['db_user']);
        $replaceVars['DB_SERVER_PASSWORD'] = trim($inputs['db_password']);
        $replaceVars['DB_DATABASE'] = trim($inputs['db_name']);
        $replaceVars['SQL_CACHE_METHOD'] = trim($inputs['sql_cache_method']);
        $replaceVars['SESSION_STORAGE'] = 'reserved for future use';

        $this->replaceVars = $replaceVars;

        if ($this->keepExistingDatabase && $this->changesExistingDatabase()) {
            return;
        }

        $this->processConfigureFile();
    }

    /**
     * Anyone can reach the installer's clean-install step while zc_install is present. Once a store is
     * configured, that step may rewrite its configure.php only if the database settings stay the same,
     * so a visitor cannot point the store at a database they control. Upgrades rebuild the file from its
     * existing values and do not use this check.
     */
    protected function changesExistingDatabase(): bool
    {
        // The path is posted by the visitor. A stream wrapper such as file:// would let the file be written
        // but not read back here, so only an ordinary existing folder is accepted.
        $physicalPath = (string)($this->inputs['physical_path'] ?? '');
        if (str_contains($physicalPath, '://') || str_contains($physicalPath, "\0") || realpath($physicalPath) === false || !is_dir($physicalPath)) {
            $this->errors[] = sprintf(TEXT_ERROR_COULD_NOT_WRITE_CONFIGFILE, 'includes/configure.php');
            logDetails('Error: The store path is not a folder. Configure file was not written.', 'writing configure.php contents');
            return true;
        }

        $outputFile = $this->getOutputFile();
        if (!self::fileMatchesDatabase($outputFile, $this->replaceVars)) {
            $this->errors[] = sprintf(TEXT_ERROR_CONFIGFILE_DATABASE_CHANGED, $outputFile);
            logDetails('Error: ' . $outputFile . ' names a different database, or could not be checked. Configure file was not written.', 'writing configure.php contents');
            return true;
        }

        return false;
    }

    /**
     * True if the store at $storeRoot is not configured yet, or if its configure.php names exactly the
     * database settings posted by the installer (db_host, db_user, db_password, db_name, db_prefix).
     * The installer's database steps use this to refuse a database that holds a store while the
     * settings differ from the store's own, whatever the reason they differ.
     */
    public static function postedDatabaseMatchesStore(array $posted, string $storeRoot): bool
    {
        $base = rtrim($storeRoot, '/') . '/';
        $configureFile = file_exists($base . 'includes/local/configure.php') ? $base . 'includes/local/configure.php' : $base . 'includes/configure.php';

        return self::fileMatchesDatabase($configureFile, [
            'DB_SERVER' => trim((string)($posted['db_host'] ?? '')),
            'DB_SERVER_USERNAME' => trim((string)($posted['db_user'] ?? '')),
            'DB_SERVER_PASSWORD' => trim((string)($posted['db_password'] ?? '')),
            'DB_DATABASE' => trim((string)($posted['db_name'] ?? '')),
            'DB_PREFIX' => trim((string)($posted['db_prefix'] ?? '')),
        ]);
    }

    /**
     * True if the file does not configure a database yet, or names the same one as the given settings.
     * A file whose settings cannot be read cannot be shown to match.
     */
    protected static function fileMatchesDatabase(string $configureFile, array $database): bool
    {
        if (!file_exists($configureFile)) {
            return true;
        }
        $content = @file_get_contents($configureFile);
        if ($content === false) {
            return false;
        }
        if (!self::containsPhpStatements($content)) {
            return true;
        }

        $reader = new zcConfigureFileReader($configureFile);
        // as shipped in dist-configure.php, before any installation
        if (in_array($reader->getRawDefine('DB_SERVER_USERNAME'), ["''", '""'], true)) {
            return true;
        }

        try {
            foreach (['DB_SERVER', 'DB_SERVER_USERNAME', 'DB_SERVER_PASSWORD', 'DB_DATABASE', 'DB_PREFIX'] as $define) {
                $existing = $reader->getDefine($define);
                if ($existing === null || ((string)$existing === '' && !in_array($define, ['DB_SERVER_PASSWORD', 'DB_PREFIX'], true))) {
                    return false;
                }
                if (!hash_equals((string)$existing, (string)$database[$define])) {
                    return false;
                }
            }
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    /**
     * False for a file that is empty, or holds only PHP tags and comments.
     */
    protected static function containsPhpStatements(string $content): bool
    {
        foreach (token_get_all($content) as $token) {
            if (is_array($token) && (in_array($token[0], [T_OPEN_TAG, T_CLOSE_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true) || trim($token[1]) === '')) {
                continue;
            }
            return true;
        }

        return false;
    }

    /**
     * The configure.php file to write for the store.
     */
    protected function getOutputFile(): string
    {
        $base = rtrim($this->inputs['physical_path'], '/') . '/';
        if (file_exists($base . 'includes/local/configure.php')) {
            return $base . 'includes/local/configure.php';
        }

        return $base . 'includes/configure.php';
    }

    /**
     * Prepare a value for insertion into a configure.php template.
     *
     * The header placeholders sit inside a comment. Every other placeholder sits inside a single-quoted
     * PHP string. Neutralise anything that could end either, so a value can never become PHP code.
     */
    protected function escapeTemplateValue(string $varName, string $value): string
    {
        if (in_array($varName, ['INSTALLER_METHOD', 'DATE_NOW'], true)) {
            return preg_replace('/[^A-Za-z0-9 .,:_()\/-]/', '', $value);
        }

        return addcslashes($value, "\\'");
    }

    protected function processConfigureFile(): int|false
    {
        $tplFile = DIR_FS_INSTALL . 'includes/catalog-configure-template.php';
        $outputFile = $this->getOutputFile();

        $result = $this->transformConfigureTplFile($tplFile, $outputFile);
        logDetails('catalogConfig size: ' . (int)$result . ' (will be greater than 0 if file was written correctly)', 'store configure.php');

        return $result;
    }

    protected function transformConfigureTplFile($tplFile, $outputFile): int|false
    {
        $tplOriginal = file_get_contents($tplFile);
        if ($tplOriginal === false) {
            $this->errors[] = sprintf(TEXT_ERROR_COULD_NOT_READ_CFGFILE_TEMPLATE, $tplFile);
            logDetails('Error: Could not read file: ' . $tplFile, 'reading configure.php template');
            return false;
        }
        $replacements = [];
        foreach ($this->replaceVars as $varName => $varValue) {
            $replacements['%%_' . $varName . '_%%'] = $this->escapeTemplateValue($varName, (string)$varValue);
        }
        // strtr() makes a single pass, so a value containing text that looks like a placeholder is not expanded again
        $tplOriginal = strtr($tplOriginal, $replacements);
        $retval = file_put_contents($outputFile, $tplOriginal);
        if ($retval === false) {
            $this->errors[] = sprintf(TEXT_ERROR_COULD_NOT_WRITE_CONFIGFILE, $outputFile);
            logDetails('Error: Could not write configure.php file: ' . $outputFile, 'writing configure.php contents');
        }

        return $retval;
    }
}
