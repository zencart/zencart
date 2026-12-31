<?php

declare(strict_types=1);

namespace Tests\Support;

use InvalidArgumentException;
use RuntimeException;

/**
 * Runs a command as a child process without going through a shell.
 *
 * exec() hands its command line to /bin/sh on Linux and macOS but to cmd.exe on Windows, which
 * rejects the POSIX "NAME=value command" prefix, ends the command at its first newline, and
 * quotes arguments differently. proc_open() with an argument array starts the program directly
 * on every OS, and environment overrides go through its env parameter instead.
 */
final class Subprocess
{
    /**
     * Returns the exit code and output the way exec($commandLine . ' 2>&1', $output, $exitCode)
     * does: stdout and stderr interleaved, one entry per line, trailing whitespace trimmed.
     *
     * $environment is merged over the current environment; null unsets a variable. proc_open()
     * drops empty values (inherited ones too), so an empty string is rejected rather than quietly
     * treated as unset: to pass a set-but-empty variable, start the command with ['env', 'NAME=', ...].
     *
     * @param list<string> $command program followed by its arguments
     * @param array<string, string|null> $environment
     * @param string|null $workingDirectory where the command starts; null keeps the current one
     * @return array{0: int, 1: list<string>} exit code and output lines
     */
    public static function run(array $command, array $environment = [], ?string $workingDirectory = null): array
    {
        $command[0] = self::resolveProgram($command[0]);

        $process = proc_open(
            $command,
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            $workingDirectory,
            $environment === [] ? null : self::mergeEnvironment($environment)
        );
        if ($process === false) {
            throw new RuntimeException(sprintf('Unable to start %s.', $command[0]));
        }

        $rawOutput = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $exitCode = proc_close($process);

        $lines = explode("\n", $rawOutput);
        if (end($lines) === '') {
            array_pop($lines);
        }

        return [$exitCode, array_map(static fn (string $line): string => rtrim($line, " \t\n\r\v\f"), $lines)];
    }

    /**
     * On Windows, proc_open() passes a bare program name to CreateProcess(), which searches the
     * system directories before PATH, so "bash" would start the WSL launcher in System32 instead
     * of Git Bash. Look the name up on PATH, as cmd.exe (and so exec()) does. Elsewhere proc_open()
     * already searches PATH the way a shell does.
     */
    private static function resolveProgram(string $program): string
    {
        if (PHP_OS_FAMILY !== 'Windows' || strpbrk($program, '/\\') !== false) {
            return $program;
        }

        $extensions = pathinfo($program, PATHINFO_EXTENSION) === ''
            ? explode(';', getenv('PATHEXT') ?: '.COM;.EXE;.BAT;.CMD')
            : [''];
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            if ($directory === '') {
                continue;
            }
            foreach ($extensions as $extension) {
                $candidate = rtrim($directory, '/\\') . '\\' . $program . $extension;
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        throw new RuntimeException(sprintf('Unable to find %s on PATH.', $program));
    }

    /**
     * @param array<string, string|null> $overrides
     * @return array<string, string>
     */
    private static function mergeEnvironment(array $overrides): array
    {
        $environment = getenv();
        foreach ($overrides as $name => $value) {
            if ($value === '') {
                throw new InvalidArgumentException(sprintf(
                    'proc_open() drops empty environment values, so %1$s cannot be set to an empty string here: '
                    . 'pass null to unset it, or start the command with [\'env\', \'%1$s=\', ...].',
                    $name
                ));
            }

            // Windows variable names are case-insensitive: overriding PATH must replace "Path".
            foreach (array_keys($environment) as $existing) {
                $existing = (string) $existing;
                if ($existing === $name || (PHP_OS_FAMILY === 'Windows' && strcasecmp($existing, $name) === 0)) {
                    unset($environment[$existing]);
                }
            }

            if ($value !== null) {
                $environment[$name] = $value;
            }
        }

        return $environment;
    }
}
