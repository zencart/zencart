# Local Patches to laravel/vendor

The packages in `laravel/vendor/` are pinned to the last releases that support PHP 8.0, so
upstream security fixes cannot be installed with Composer. Fixes are backported by hand instead
and recorded here.

`composer.lock` and `vendor/composer/installed.json` still show the original versions, so
`composer audit --locked` keeps reporting the advisories listed below. Advisories reported
against these versions that are not listed here have been reviewed and not applied.

When updating any of these packages, re-check each patch against the new version before
discarding or re-applying it.

| Advisory | Package (bundled version) | Patched file | Upstream fix |
|---|---|---|---|
| CVE-2024-50345 | symfony/http-foundation (v6.0.20) | `Request.php` | [symfony@5a9b08e](https://github.com/symfony/symfony/commit/5a9b08e5740af795854b1b639b7d45b9cbfe8819) |
| CVE-2025-64500 | symfony/http-foundation (v6.0.20) | `Request.php` | [symfony@9962b91](https://github.com/symfony/symfony/commit/9962b91b12bb791322fa73836b350836b6db7cac) |
| CVE-2026-135802 | symfony/http-foundation (v6.0.20) | `Request.php` | [symfony@7f1e183](https://github.com/symfony/symfony/commit/7f1e183847530b7bc1bfbdae63e3f0e20051594b), follow-up [http-foundation@dce2d55](https://github.com/symfony/http-foundation/commit/dce2d554c51ddd7c0ed7e4e58ce287f9f74c5298) |
| CVE-2026-108082 | symfony/http-foundation (v6.0.20) | `HeaderUtils.php` | [symfony@343a177](https://github.com/symfony/symfony/commit/343a1772ce6ac03e48b228d2d7168d19750e3f36), follow-up [http-foundation@ec778b2](https://github.com/symfony/http-foundation/commit/ec778b2a79fb1c571a23275a41865a17653b9138) |
| CVE-2026-149602 (partial: `HeaderUtils.php` only) | symfony/http-foundation (v6.0.20) | `HeaderUtils.php` | [symfony@a336ff6](https://github.com/symfony/symfony/commit/a336ff687c859247b19af2618a65aa8b8ee9b14b) |
| CVE-2026-149603 | symfony/http-foundation (v6.0.20) | `FileBag.php` | [symfony@b455356](https://github.com/symfony/symfony/commit/b45535668b04f68022d328ebc4ac6748eed4bdd5) |
| CVE-2025-22145 | nesbot/carbon (2.72.5) | `src/Carbon/AbstractTranslator.php` | [carbon@1e9d506](https://github.com/CarbonPHP/carbon/commit/1e9d50601e7035a4c61441a208cb5bed73e108c5) |
| CVE-2026-46644 | symfony/polyfill-intl-idn (v1.31.0) | `Idn.php` (replaced by its v1.38.1 copy) | [polyfill@1be936e](https://github.com/symfony/polyfill/commit/1be936e2491ccebe152bd736dfc91eb1422c8bec) |

Hardening without an advisory of its own:

| Package (bundled version) | Patched file | Upstream commits |
|---|---|---|
| symfony/http-foundation (v6.0.20) | `Request.php` (`getBaseUrl()`) | [http-foundation@d75c0c0](https://github.com/symfony/http-foundation/commit/d75c0c02225ce4dac0594193787409bbe40094ec), [http-foundation@0a57039](https://github.com/symfony/http-foundation/commit/0a570397ad2c037e7a074fbd95aa127effc7b0ea) |

Earlier vendor edits that are not security fixes (nullable type declarations for newer PHP
versions) are in the git history of this directory.
