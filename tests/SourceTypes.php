<?php

declare(strict_types=1);

namespace Raoh\Tests;

/**
 * Every class, interface, trait and enum declared under `src/`, found by loading each file there
 * and keeping what is declared in one of them, so that a dependency's types and the tests'
 * fixtures are not among them whatever their namespace. A test that holds every type of the
 * library to a rule takes them from here, and a new type is held to it without being listed.
 */
final class SourceTypes
{
    private function __construct()
    {
    }

    /**
     * @return list<\ReflectionClass<object>>
     */
    public static function all(): array
    {
        $src = (string) realpath(dirname(__DIR__) . '/src');
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                require_once $file->getPathname();
            }
        }
        $types = [];
        foreach ([...get_declared_classes(), ...get_declared_interfaces(), ...get_declared_traits()] as $name) {
            $type = new \ReflectionClass($name);
            $file = $type->getFileName();
            if ($file !== false && str_starts_with($file, $src . DIRECTORY_SEPARATOR)) {
                $types[$name] = $type;
            }
        }
        ksort($types);
        return array_values($types);
    }
}
