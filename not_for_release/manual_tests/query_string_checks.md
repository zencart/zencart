# Manual test: query-length and parameter-pollution checks

Covers the early 406 rejections in `includes/application_top.php` that call
`includes/query_string_checks.php`. The unit tests (`QueryStringChecksTest`) call those
functions directly. This checks the real request path, including an SEO-URL rewrite.

You need a store that's actually installed, because a fresh checkout has no
`includes/configure.php`. Use whichever of these is easier:
- Run `zc_install` on the checkout, under MAMP.
- Copy the changed files into an existing local 2.2 install: `git diff --cached --name-only` lists them.

Below, `BASE` is that store's URL, for example `https://zencart-security:8890`.

## 1. Add a rewrite rule that copies Ultimate SEO URLs

Put this `.htaccess` in the store root. Zen Cart doesn't ship one there, so nothing gets overwritten.
`RewriteBase` is the store's URL path: `/` when the store is served at the root of its own
host (as in the `BASE` example), or `/subfolder/` when it lives in a subfolder.

```apache
RewriteEngine On
RewriteBase /
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^(.+)\.html$ index.php?main_page=$1&%{QUERY_STRING} [L]
```

Like the real plugin, it gives PHP two different `main_page` values, while the client's own
`REQUEST_URI` has only one. That's the case the old code wrongly rejected.

If the `.html` lines below return 404, the rewrite isn't running. Check, in order:
- The `.htaccess` file is in the store root.
- `RewriteBase` matches the store's path.
- `mod_rewrite` is loaded and the vhost has `AllowOverride All`. Under MAMP PRO the live config is
  `/Library/Application Support/appsolute/MAMP PRO/conf/httpd.conf` and `httpd-ssl.conf`, not
  `/Applications/MAMP/conf/apache/httpd.conf`.

## 2. Check the status codes

```bash
BASE=https://zencart-security:8890
code() { curl -sk -o /dev/null -w "%{http_code}  $1\n" "$BASE/$1"; }

# Should be 200
code 'index.php?main_page=index'
code 'products_all.html?main_page=products_all&disp_order=3'   # SEO rewrite duplicate: the regression case
code 'specials.html?main_page=specials&disp_order=1'
code "index.php?main_page=index&q=$(printf 'a%.0s' {1..200})"  # just under 256 bytes

# Should be 302 (passed the early check; redirected later, see notes)
code 'index.php?main_page=index&filter[]=a&filter[]=b'         # repeated unknown key (plugin arrays)
code "index.php?main_page=checkout_process&x=$(printf 'a%.0s' {1..1500})"   # long allowance

# Should be 406
code 'index.php?main_page=index&main_page=login'               # repeated protected key
code 'index.php?main_page=index&main.page=login'               # dot normalization
code 'index.php?main_page=index&%6Dain_page=login'             # encoded key
code 'index.php?main_page=index&products_id[]=1'               # array form
code 'index.php?main_page=index&foo%00=1'                      # control byte in key
code "index.php?main_page=index&q=$(printf 'a%.0s' {1..300})"  # over 256 bytes
code "index.php?main_page=checkout_shipping&x=$(printf 'a%.0s' {1..300})"   # no long allowance
```

Notes:
- `curl -k` skips certificate checks, for MAMP's self-signed certificates.
- The 302 lines must not return 406; that would be a failure.
- The `filter[]` line redirects to the home page. That redirect comes from
  `init_sanitize.php`, which already sent any array-valued GET parameter to the home page unless
  a plugin allows it via `NOTIFY_INIT_SANITIZE_GET_VAR_CHECK`. It means the early check let the
  request through, which is what the line tests.
- The `checkout_process` line redirects to `time_out` because curl has no session. It means the
  1,500-byte query got past the length cap.
- The `.html` lines pass on stock v2.2.2 too, because its check allowed one repeat of a key.
  They catch a different mistake: the stricter check reading the post-rewrite `QUERY_STRING`
  instead of the client's query string from `REQUEST_URI`. To see that failure, temporarily
  change `if (isset($server['REQUEST_URI'])) {` in `zen_get_client_query_string()` to
  `if (false) {`. Both `.html` lines should then return 406. Restore the file afterwards.
- PHP's opcode cache can keep serving the previous version of a file for a moment after you
  change it. Before trusting results from a swapped file, check that a request's behavior has
  actually changed. Under v2.2.2, `index.php?main_page=index&main_page=login` returns 302;
  with this change it returns 406.

## 3. Click through by hand

With a browser on the SEO URLs, check these:
- The sort dropdown on All Products, Specials, Featured and New Products.
- The alpha filter.
- A Buy Now button from a listing page.
- A full checkout.

These are the pages that broke under the earlier version of this check.

Delete the test `.htaccess` when you're done.
