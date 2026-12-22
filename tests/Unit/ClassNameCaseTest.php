<?php

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * PHP class names are case-insensitive but files on Linux are not: importing
 * App\Models\room works on Windows and fails with "class not found" on a
 * Linux server. Page tests can miss it, because once anything has loaded the
 * class under its real name, any spelling works for the rest of the process.
 */
class ClassNameCaseTest extends TestCase
{
    public function test_every_reference_to_an_app_class_uses_its_exact_case(): void
    {
        $root = dirname(__DIR__, 2);
        $classes = [];
        foreach ($this->phpFiles("$root/app") as $file) {
            $class = 'App\\' . str_replace('/', '\\', substr($file, strlen("$root/app/"), -strlen('.php')));
            $classes[strtolower($class)] = $class;
        }

        $wrong = [];
        foreach (['app', 'config', 'database', 'resources/views', 'routes', 'tests'] as $directory) {
            foreach ($this->phpFiles("$root/$directory") as $file) {
                preg_match_all('/\bApp(?:\\\\[A-Za-z0-9_]+)+/', php_strip_whitespace($file), $matches); // comments don't load classes
                foreach (array_unique($matches[0]) as $reference) {
                    $class = $classes[strtolower($reference)] ?? $reference;
                    if ($class !== $reference) {
                        $wrong[] = substr($file, strlen($root) + 1) . ": $reference should be $class";
                    }
                }
            }
        }

        $this->assertSame([], $wrong);
    }

    private function phpFiles(string $directory): iterable
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                yield str_replace('\\', '/', $file->getPathname());
            }
        }
    }
}
