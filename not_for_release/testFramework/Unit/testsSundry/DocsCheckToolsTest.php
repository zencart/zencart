<?php

declare(strict_types=1);
/**
 * @copyright Copyright 2003-2026 Zen Cart Development Team
 * @license http://www.zen-cart.com/license/2_0.txt GNU Public License V2.0
 */

namespace Tests\Unit\testsSundry;

use PHPUnit\Framework\TestCase;

/**
 * Covers the two scripts behind `composer docs-check` (not_for_release/dev_tools/) on any OS.
 *
 * doc-drift-check.php builds its code index and its ignored/deleted/stale/changed findings from
 * git. It used to reach git through a shell with POSIX redirections, which cmd.exe (PHP's shell
 * on Windows) cannot run, so every git call came back empty and every doc claim was reported
 * missing. sync-agent-docs.php --check compared bytes, so a CRLF checkout (core.autocrlf=true)
 * reported every generated copy as out of date.
 *
 * Each test copies the script into a throw-away root under the system temp directory (the
 * scripts treat the directory two levels above themselves as the repo root), so nothing here
 * reads or writes the real repository.
 */
class DocsCheckToolsTest extends TestCase
{
    private string $tempDir;
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/zc-docs-check-' . bin2hex(random_bytes(4));
        $this->root = $this->tempDir . '/repo';
        mkdir($this->root . '/not_for_release/dev_tools', 0o777, true);
        touch($this->tempDir . '/gitconfig');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);

        parent::tearDown();
    }

    public function testDocDriftCheckBuildsItsFindingsFromGit(): void
    {
        $this->createDocDriftFixtureRepo();

        [$exitCode, $output] = $this->runScript('doc-drift-check.php', ['DOC.md']);

        $this->assertSame(1, $exitCode, $output);
        // Indexed from `git ls-files`: a class in a tracked file is found.
        $this->assertStringNotContainsString('KeptClass', $output);
        // `git log --diff-filter=D` names the commit that deleted a referenced file.
        $this->assertMatchesRegularExpression('/DOC\.md:4 \[ERROR\/paths\] `src\/gone\.php` does not exist \(deleted in [0-9a-f]+ \d{4}-\d\d-\d\d Remove gone\.php\)/', $output);
        $this->assertStringContainsString("DOC.md:5 [ERROR/paths] `src/missing.php` does not exist\n", $output);
        // `git check-ignore` exit status: an ignored path is INFO, not a missing file.
        $this->assertStringContainsString('DOC.md:6 [INFO/paths] `local-settings.php` is gitignored/runtime-generated', $output);
        $this->assertStringContainsString('1 doc file(s) checked: 2 error(s), 0 warning(s), 1 info.', $output);
    }

    public function testDocDriftCheckStaleAndChangedModesReadGitHistory(): void
    {
        $this->createDocDriftFixtureRepo();
        file_put_contents($this->root . '/src/kept.php', "<?php\nclass KeptClass\n{\n}\n");
        $this->git('commit', '-q', '-am', 'Touch kept.php');

        [$exitCode, $output] = $this->runScript('doc-drift-check.php', ['--stale', '--changed=HEAD~1...HEAD', 'DOC.md']);

        $this->assertSame(1, $exitCode, $output);
        $this->assertMatchesRegularExpression('/DOC\.md:3 \[INFO\/stale\] `src\/kept\.php` has 1 commit\(s\) since this doc was last edited \(\d{4}-\d\d-\d\d\); latest: [0-9a-f]+ \d{4}-\d\d-\d\d Touch kept\.php/', $output);
        $this->assertStringContainsString('DOC.md:3 [INFO/changed] mentions `src/kept.php`; this change touches `src/kept.php` - re-read the claim', $output);
    }

    public function testSyncAgentDocsIgnoresLineEndingsButNotContentChanges(): void
    {
        copy(dirname(__DIR__, 3) . '/dev_tools/sync-agent-docs.php', $this->root . '/not_for_release/dev_tools/sync-agent-docs.php');
        $this->writeFile('.ai/rules/sample.md', "---\npaths:\n  - \"src/**\"\n---\n\n# Sample rule\n\nBody.\n");
        $this->writeFile('.ai/skills/sample-skill/SKILL.md', "---\nname: sample-skill\ndescription: Does a thing. Use when testing.\n---\n\n# Sample skill\n\nBody.\n");
        $this->writeFile('AGENTS.md', "# Agents\n\n<!-- ai-index:start -->\n<!-- ai-index:end -->\n");

        [$exitCode, $output] = $this->runScript('sync-agent-docs.php', []);
        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('Written:', $output);

        /**
         * What a core.autocrlf=true checkout of the committed files looks like. Normalise to LF
         * first: when this repo is itself a CRLF checkout, the copied script (and the .htaccess
         * files written from its heredoc) are CRLF already and must not become CR CR LF.
         */
        foreach ($this->filesUnder($this->root) as $file) {
            $lf = str_replace("\r\n", "\n", (string)file_get_contents($file));
            file_put_contents($file, str_replace("\n", "\r\n", $lf));
        }

        [$exitCode, $output] = $this->runScript('sync-agent-docs.php', ['--check']);
        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('All targets up to date.', $output);

        [$exitCode, $output] = $this->runScript('sync-agent-docs.php', []);
        $this->assertSame(0, $exitCode, $output);
        $this->assertStringContainsString('All targets up to date.', $output);
        $this->assertStringContainsString("\r\n", (string)file_get_contents($this->root . '/.claude/rules/sample.md'), 'write mode must not rewrite a file whose only difference is line endings');

        $rule = $this->root . '/.ai/rules/sample.md';
        file_put_contents($rule, str_replace('# Sample rule', '# Renamed rule', (string)file_get_contents($rule)));

        [$exitCode, $output] = $this->runScript('sync-agent-docs.php', ['--check']);
        $this->assertSame(1, $exitCode, $output);
        $this->assertStringContainsString("Out of date (run: composer docs-sync):\n  .claude/rules/sample.md\n", $output);
    }

    /**
     * A repo with one tracked class, one file committed and then deleted, and an ignore rule,
     * plus a doc that mentions each of them and a file that never existed.
     */
    private function createDocDriftFixtureRepo(): void
    {
        if ($this->runCommand(['git', '--version'])[0] !== 0) {
            $this->markTestSkipped('git is not available');
        }
        copy(dirname(__DIR__, 3) . '/dev_tools/doc-drift-check.php', $this->root . '/not_for_release/dev_tools/doc-drift-check.php');
        $this->writeFile('composer.json', "{}\n");
        $this->writeFile('.gitignore', "local-settings.php\n");
        $this->writeFile('src/kept.php', "<?php\nclass KeptClass {}\n");
        $this->writeFile('src/gone.php', "<?php\n");
        $this->writeFile('DOC.md', "# Fixture\n\n- `KeptClass` lives in `src/kept.php`.\n- `src/gone.php` was removed.\n- `src/missing.php` never existed.\n- `local-settings.php` is created per install.\n");

        $this->git('init', '-q');
        $this->git('add', '-A');
        $this->git('commit', '-q', '-m', 'Initial');
        $this->git('rm', '-q', 'src/gone.php');
        $this->git('commit', '-q', '-m', 'Remove gone.php');
    }

    private function git(string ...$args): void
    {
        [$exitCode, $output] = $this->runCommand(['git', ...$args]);
        $this->assertSame(0, $exitCode, 'git ' . implode(' ', $args) . ': ' . $output);
    }

    /**
     * @param list<string> $args
     * @return array{0: int, 1: string}
     */
    private function runScript(string $script, array $args): array
    {
        return $this->runCommand([PHP_BINARY, 'not_for_release/dev_tools/' . $script, ...$args]);
    }

    /**
     * Run a command in the fixture root, isolated from the developer's git config (identity,
     * signing, hooks, global ignore rules), and return its exit status and combined output.
     *
     * Inherited GIT_* variables are dropped: when the suite runs from a git hook or a `!` alias,
     * git exports GIT_DIR (and in a pre-commit hook GIT_INDEX_FILE), which would point every git
     * call here at the developer's real repository instead of the fixture.
     *
     * @param list<string> $command
     * @return array{0: int, 1: string}
     */
    private function runCommand(array $command): array
    {
        $inherited = array_filter(
            getenv(),
            static fn ($name): bool => stripos((string)$name, 'GIT_') !== 0,
            ARRAY_FILTER_USE_KEY
        );
        $env = array_merge($inherited, [
            // Also moves the default global ignore/attributes files ($XDG_CONFIG_HOME/git/*) away.
            'XDG_CONFIG_HOME' => $this->tempDir,
            'GIT_CONFIG_GLOBAL' => $this->tempDir . '/gitconfig',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_AUTHOR_NAME' => 'Docs Check Test',
            'GIT_AUTHOR_EMAIL' => 'docs-check-test@example.com',
            'GIT_COMMITTER_NAME' => 'Docs Check Test',
            'GIT_COMMITTER_EMAIL' => 'docs-check-test@example.com',
        ]);
        $proc = @proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $this->root, $env);
        if ($proc === false) {
            return [-1, 'could not start ' . $command[0]];
        }
        $output = (string)stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return [proc_close($proc), $output];
    }

    private function writeFile(string $relativePath, string $content): void
    {
        $path = $this->root . '/' . $relativePath;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0o777, true);
        }
        file_put_contents($path, $content);
    }

    /**
     * @return list<string>
     */
    private function filesUnder(string $dir): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = $file->getPathname();
        }

        return $files;
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
                continue;
            }
            // git marks its object files read-only, which blocks unlink() on Windows.
            @chmod($item->getPathname(), 0o666);
            unlink($item->getPathname());
        }
        rmdir($path);
    }
}
