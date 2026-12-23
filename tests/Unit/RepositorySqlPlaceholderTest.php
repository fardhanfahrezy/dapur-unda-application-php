<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class RepositorySqlPlaceholderTest extends TestCase
{
    public function testSearchQueriesDoNotReuseNamedPlaceholders(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/src/Modules/*/*Repository.php') ?: [];
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            // With ATTR_EMULATE_PREPARES => false, repeating :search in one LIKE clause fails with HY093.
            $this->assertDoesNotMatchRegularExpression(
                '/LIKE\s+:search\b[^\n;]*LIKE\s+:search\b/i',
                $source,
                basename($file) . ' reuses :search placeholder in a single SQL query'
            );
        }
    }
}
