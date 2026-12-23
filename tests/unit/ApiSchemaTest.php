<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\services\Report;
use zaengle\phonehome\tests\support\FeaturesProbe;
use zaengle\phonehome\tests\support\ReportShapeProbe;

/**
 * Keeps the API schema in step with both shapes of the report.
 *
 * No JSON Schema validator is a dependency of this plugin, so these tests check what the schema
 * declares about the top level and `system`, which are the parts the two shapes differ in.
 */
class ApiSchemaTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $schema;

    protected function setUp(): void
    {
        $contents = file_get_contents(__DIR__ . '/../../src/schemas/PhonehomeApi.schema.json');
        self::assertIsString($contents);

        $this->schema = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testTheSchemaIsVersionTwo(): void
    {
        self::assertSame('2.1.0', $this->schema['version']);
    }

    public function testTheRequiredFieldsAreTheDefaultReport(): void
    {
        self::assertSame(Report::SLIM_KEYS, $this->schema['required']);
        self::assertSame(Report::SLIM_SYSTEM_KEYS, $this->schema['properties']['system']['required']);
    }

    public function testEveryFullReportOnlyFieldIsDeclaredAndOptional(): void
    {
        $full = array_keys((new ReportShapeProbe(true))->getInfo());
        $fullOnly = array_values(array_diff($full, Report::SLIM_KEYS));

        self::assertSame(['meta'], $fullOnly);

        foreach ($fullOnly as $key) {
            self::assertArrayHasKey($key, $this->schema['properties']);
            self::assertNotContains($key, $this->schema['required']);
            self::assertStringContainsString('fullReport', $this->schema['properties'][$key]['description']);
        }

        foreach (['php', 'image', 'craft'] as $key) {
            $section = $this->schema['properties']['system']['properties'][$key];
            self::assertStringContainsString('fullReport', $section['description']);
        }
    }

    public function testTheDeprecatedPhpInfoFieldIsGone(): void
    {
        self::assertArrayNotHasKey('info', $this->schema['properties']['system']['properties']['php']['properties']);
    }

    /**
     * @dataProvider shapes
     */
    public function testBothShapesMatchTheSchemaAtTheTopLevelAndInSystem(bool $fullReport): void
    {
        $report = (new ReportShapeProbe($fullReport))->getInfo();

        $this->assertMatches($report, $this->schema['required'], array_keys($this->schema['properties']), 'the report');

        $system = $this->schema['properties']['system'];
        $declared = array_keys($system['properties']);
        $extra = array_diff(array_keys($report['system']), $declared);

        $this->assertMatches(array_diff_key($report['system'], array_flip($extra)), $system['required'], $declared, 'system');

        foreach ($extra as $key) {
            self::assertIsString($report['system'][$key], "system.$key must be a version string.");
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function shapes(): array
    {
        return ['default report' => [false], 'full report' => [true]];
    }

    /**
     * @param array<string, mixed> $value
     * @param string[] $required
     * @param string[] $declared
     */
    private function assertMatches(array $value, array $required, array $declared, string $label): void
    {
        self::assertSame([], array_values(array_diff($required, array_keys($value))), "$label is missing required keys.");
        self::assertSame([], array_values(array_diff(array_keys($value), $declared)), "$label has keys the schema does not declare.");
    }

    public function testTheFeaturesSectionMatchesTheSchema(): void
    {
        $report = (new ReportShapeProbe())->getInfo();

        $this->assertValueMatches($report['features'], $this->schema['properties']['features'], 'features');
    }

    public function testAFailedFeaturesCheckIsUnknown(): void
    {
        self::assertNull((new FeaturesProbe())->collect()['graphql']['public']);
    }

    private function assertValueMatches(mixed $value, array $schema, string $path): void
    {
        if (isset($schema['$ref'])) {
            $schema = $this->schema['definitions'][basename($schema['$ref'])];
        }

        $type = ['boolean' => 'boolean', 'integer' => 'integer', 'string' => 'string', 'NULL' => 'null', 'array' => 'object'][gettype($value)];
        self::assertContains($type, (array)$schema['type'], "$path has the wrong type.");

        if (!is_array($value)) {
            return;
        }

        self::assertEqualsCanonicalizing($schema['required'], array_keys($value), "$path has the wrong keys.");

        foreach ($value as $key => $item) {
            $this->assertValueMatches($item, $schema['properties'][$key], "$path.$key");
        }
    }
}
