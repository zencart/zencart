# Testing your plugin against several Zen Cart versions

## Layout

Put each test in the folder of the Zen Cart version it is for:

```
my-plugin/
  manifest.php
  tests/
    2.1/Unit/    2.1/Feature/
    2.2/Unit/    2.2/Feature/
    3.x/Unit/    3.x/Feature/
```

- A test runs only on that version. There are no shared folders: a test that suits two versions is in both.
- `Feature/` holds storefront and admin tests. The class a test extends says which it is.
- File names end in `Test.php`.
- `tests/plugin-test.php` returns `['plugin' => '<zc_plugins folder name>']`.

`sample-plugin/` beside this file has a unit, storefront and admin test for every version. Start by copying it.

## Which versions run

Those in your manifest's `zcVersions`. If it is empty, the version folders you have. A listed version with no
tests fails. Versions before 2.1, and ones the kit does not know, are skipped.

With `--skip-untested`, a version with no tests is warned about instead, and a plugin with nothing to
test passes.

## Running

You need Docker 28 or later, git and Composer. From a `zencart` checkout:

```
composer plugin-test -- /path/to/my-plugin
composer plugin-test -- /path/to/my-plugin --zc 2.2
composer plugin-test -- /path/to/my-plugin --suite unit
composer plugin-test -- /path/to/my-plugin --filter Storefront
```

`--filter` matches file paths. To pick tests, pass PHPUnit's own options: `-- --filter testName` or `-- --group name`.
The tests cannot reach the internet or your machine
unless you add `--allow-network`.

## GitHub Actions

Add `.github/workflows/tests.yml` to your plugin's repository:

```yaml
name: tests
on: [push, pull_request]
jobs:
  test:
    uses: zencart/zencart/.github/workflows/plugin-test-kit.yml@master
```

It runs one job for each version.

To warn about versions with no tests instead of failing, add the input:

```yaml
    with:
      skip-untested: true
```

The ref after `@` picks the workflow file only. The kit itself comes from the `kit-ref` input, `master` by
default, so to pin it, give the same commit or tag in both places.

## Building a release zip

From a `zencart` checkout:

```
composer plugin-release -- /path/to/my-plugin
```

It builds `<name>-<version>.zip` and a matching `.json` file in the plugin's `dist/` folder, from the
plugin's last commit, and publishes nothing. The zip holds `zc_plugins/<name>/<version>/`, so it can be
unzipped at the top of a store.

The plugin must be at the top of its Git repository. Its name comes from `--name`, or from
`tests/plugin-test.php`. `tests/`, `.github/`, `.gitattributes` and `.gitignore` are left out; leave out
more with `export-ignore` in `.gitattributes`.

## Writing feature tests

| | 2.1 and 2.2 | 3.x |
|---|---|---|
| Base class | `zcFeatureTestCaseStore`, `zcFeatureTestCaseAdmin` | `zcInProcessFeatureTestCaseStore`, `zcInProcessFeatureTestCaseAdmin` |
| Pages are served by | Apache, over HTTP | the test process |
| PHPUnit | 9.6 | 12 |

Use the `PluginLocalTestConcerns` trait and call `installCurrentPluginThroughInstaller(__FILE__)` to install your
plugin before visiting its pages.

2.1 does not load a plugin's `database_tables.php`; 2.2 and later do.
