<?php
/**
 * Query-string checks used by the very early request-inoculation block in
 * application_top.php, before the framework, database, session, or configuration
 * constants are available. Because of that, this file is deliberately
 * self-contained: no zen_* helper calls, no constants, just plain PHP.
 * Callers pass in everything the checks depend on, so they can be unit-tested
 * without bootstrapping a request.
 *
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 * @version $Id: Scott C Wilson 2026 Dec 02 New in v2.2.3 $
 */

/**
 * Determine the query string as the CLIENT actually sent it, which is not always
 * $_SERVER['QUERY_STRING'].
 *
 * An internal mod_rewrite rewrite replaces QUERY_STRING with the rewritten one,
 * and SEO-URL rulesets routinely synthesize extra parameters while doing so. The
 * stock Ultimate SEO URLs .htaccess, for example, rewrites with
 *   RewriteRule ^(.*)$ index.php?main_page=$1&%{QUERY_STRING} [L]
 * so a request for /products_all.html?main_page=products_all&disp_order=3 reaches
 * PHP with QUERY_STRING = "main_page=products_all.html&main_page=products_all&disp_order=3".
 * That repeated (and differing) main_page is authored by the web server, not the
 * client -- PHP's last-value-wins behaviour is precisely what makes the ruleset
 * work -- so judging it as parameter pollution rejects ordinary catalog requests.
 *
 * REQUEST_URI is left untouched by internal rewrites, so its query portion is the
 * client's own input: the only part an attacker controls, and the only part that
 * any upstream layer (WAF, CDN, log parser) would have parsed differently than PHP.
 * Falls back to QUERY_STRING on SAPIs that do not publish REQUEST_URI.
 *
 * $_GET-based checks are deliberately left operating on the post-rewrite values,
 * so parameters injected by the rewrite are still validated for length and content.
 *
 * @param array $server Typically $_SERVER.
 * @since ZC v2.2.3
 */
function zen_get_client_query_string(array $server): string
{
    if (isset($server['REQUEST_URI'])) {
        $requestUri = (string)$server['REQUEST_URI'];
        $queryDelimiter = strpos($requestUri, '?');
        return $queryDelimiter === false ? '' : substr($requestUri, $queryDelimiter + 1);
    }
    return (string)($server['QUERY_STRING'] ?? '');
}

/**
 * Determine whether a client query string is too long or contains raw control or
 * non-ASCII bytes. Payment and checkout returns receive a larger allowance because
 * off-site providers can legitimately return longer query strings.
 *
 * @param string $clientQueryString See zen_get_client_query_string().
 * @param string $mainPage The requested main_page, typically $_GET['main_page'] ?? ''.
 * @since ZC v2.2.3
 */
function zen_query_string_exceeds_limits(string $clientQueryString, string $mainPage): bool
{
    if ($clientQueryString === '') {
        return false;
    }

    $longQueryPages = ['checkout_process', 'checkout_payment', 'checkout', 'checkout_one', 'checkout_one_confirmation'];
    $maxQueryLength = in_array($mainPage, $longQueryPages, true) ? 2048 : 256;

    return strlen($clientQueryString) > $maxQueryLength
        || preg_match('/[\x00-\x1F\x7F-\xFF]/', $clientQueryString) === 1;
}

/**
 * Determine whether a client query string carries HTTP parameter pollution for
 * keys Zen Cart expects to be scalar.
 *
 * PHP silently replaces earlier scalar values and normalizes encoded dots and
 * spaces in parameter names, so the raw query keys are inspected and normalized
 * the same way here. A protected key that appears more than once, or in array
 * form (key[]=), is rejected, as is any key containing a decoded control byte
 * (PHP truncates parameter names at a NUL byte). Matching is intentionally
 * case-insensitive. Unknown keys are left alone so plugins can intentionally use
 * repeated GET arrays such as filter[]=value.
 *
 * @param string $clientQueryString See zen_get_client_query_string().
 * @param array $protectedKeys Keys expected to be scalar.
 * @param string $separators The arg_separator.input characters; '&' when empty.
 * @since ZC v2.2.3
 */
function zen_query_string_has_polluted_keys(string $clientQueryString, array $protectedKeys, string $separators = '&'): bool
{
    if ($clientQueryString === '') {
        return false;
    }

    $protectedScalarKeys = [];
    foreach ($protectedKeys as $protectedKey) {
        $protectedScalarKeys[strtolower((string)$protectedKey)] = true;
    }

    $queryPairs = preg_split(
        '/[' . preg_quote($separators !== '' ? $separators : '&', '/') . ']/',
        $clientQueryString
    );
    if ($queryPairs === false) {
        return true;
    }

    $seenProtectedKeys = [];
    foreach ($queryPairs as $pair) {
        $rawKey = explode('=', $pair, 2)[0];
        if ($rawKey === '') {
            continue;
        }

        $decodedKey = ltrim(urldecode($rawKey), ' ');

        // PHP truncates parameter names at decoded NUL bytes; no control byte is valid key content.
        if (preg_match('/[\x00-\x1F\x7F]/', $decodedKey)) {
            return true;
        }

        $normalizedKey = strtolower(str_replace(['.', ' '], '_', $decodedKey));
        $bracketPosition = strpos($normalizedKey, '[');
        $baseKey = $bracketPosition === false ? $normalizedKey : substr($normalizedKey, 0, $bracketPosition);

        if (!isset($protectedScalarKeys[$baseKey])) {
            continue;
        }

        if ($bracketPosition !== false || isset($seenProtectedKeys[$baseKey])) {
            return true;
        }

        $seenProtectedKeys[$baseKey] = true;
    }

    return false;
}
