<?php

namespace zaengle\phonehome\tests\unit;

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use PHPUnit\Framework\TestCase;
use zaengle\phonehome\services\Verification;

/**
 * Runs the verification queries against a real database, with a table prefix, as a site may have.
 */
class VerificationQueryTest extends TestCase
{
    private const PAST = '2000-01-01 00:00:00';

    private const FUTURE = '2999-01-01 00:00:00';

    private Manager $database;

    private Verification $verification;

    private int $nextId = 1;

    protected function setUp(): void
    {
        $this->database = new Manager();
        $this->database->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'craft_']);
        $this->createTables();

        $this->verification = new class($this->database->getConnection()) extends Verification {
            public function __construct(private Connection $db)
            {
            }

            protected function connection(): Connection
            {
                return $this->db;
            }

            protected function currentSiteId(): int
            {
                return 1;
            }

            /** @return array<string, mixed> */
            public function results(): array
            {
                $categories = ['categorygroups_sites', 'categories', 'groupId'];
                $uris = ['blog/a', 'news/x', 'nowhere'];

                return [
                    'representatives' => $this->representativeUris(),
                    'categoryRepresentatives' => $this->representativeCategoryUris(),
                    'categoryTemplates' => $this->routableTemplates(...$categories),
                    'dormant' => $this->dormantTargets(),
                    'entryTargets' => $this->entryTargetsForUris($uris),
                    'categoryTargets' => $this->templatesForUris(...[...$categories, $uris]),
                    'routableUris' => $this->countRoutableUris(),
                ];
            }
        };
    }

    public function testOnlyWhatAVisitorCanLoadOnThisSiteIsFound(): void
    {
        $this->database->getConnection()->table('sections_sites')->insert([
            ['sectionId' => 1, 'siteId' => 1, 'hasUrls' => true, 'template' => 'blog/_entry'],
            ['sectionId' => 1, 'siteId' => 2, 'hasUrls' => true, 'template' => 'other/_entry'],
        ]);
        $this->database->getConnection()->table('entrytypes')->insert([['id' => 1, 'handle' => 'post'], ['id' => 2, 'handle' => 'job']]);
        $this->database->getConnection()->table('categorygroups_sites')->insert(['groupId' => 1, 'siteId' => 1, 'hasUrls' => true, 'template' => 'news/_category']);

        $this->entry('blog/b');
        $this->entry('blog/a');
        $this->entry('blog/expired', typeId: 2, expiryDate: self::PAST);
        $this->entry('blog/future', postDate: self::FUTURE);
        $this->entry('blog/elsewhere', siteId: 2);
        $this->entry('blog/deleted', element: ['dateDeleted' => self::PAST]);
        $this->entry('blog/draft', element: ['draftId' => 5]);
        $this->category('news/x');

        self::assertSame([
            'representatives' => ['blog/_entry#post' => 'blog/a'],
            'categoryRepresentatives' => ['news/_category' => 'news/x'],
            'categoryTemplates' => ['news/_category'],
            'dormant' => ['blog/_entry#job'],
            'entryTargets' => ['blog/a' => 'blog/_entry#post'],
            'categoryTargets' => ['news/x' => 'news/_category'],
            'routableUris' => 3,
        ], $this->verification->results());
    }

    /** @param array<string, mixed> $element */
    private function entry(string $uri, int $typeId = 1, int $siteId = 1, ?string $postDate = self::PAST, ?string $expiryDate = null, array $element = []): void
    {
        $id = $this->element($uri, $siteId, $element);
        $this->database->getConnection()->table('entries')->insert(compact('id', 'typeId', 'postDate', 'expiryDate') + ['sectionId' => 1]);
    }

    private function category(string $uri): void
    {
        $this->database->getConnection()->table('categories')->insert(['id' => $this->element($uri, 1), 'groupId' => 1]);
    }

    /** @param array<string, mixed> $element */
    private function element(string $uri, int $siteId, array $element = []): int
    {
        $id = $this->nextId++;
        $this->database->getConnection()->table('elements')->insert($element + ['id' => $id, 'enabled' => true]);
        $this->database->getConnection()->table('elements_sites')->insert(['elementId' => $id, 'siteId' => $siteId, 'uri' => $uri, 'enabled' => true]);

        return $id;
    }

    private function createTables(): void
    {
        $tables = [
            'sections_sites' => ['sectionId', 'siteId', 'hasUrls', 'template'],
            'categorygroups_sites' => ['groupId', 'siteId', 'hasUrls', 'template'],
            'entries' => ['id', 'sectionId', 'typeId', 'postDate', 'expiryDate'],
            'categories' => ['id', 'groupId'],
            'entrytypes' => ['id', 'handle'],
            'elements' => ['id', 'enabled', 'dateDeleted', 'revisionId', 'draftId'],
            'elements_sites' => ['id', 'elementId', 'siteId', 'uri', 'enabled'],
        ];
        $strings = ['template', 'handle', 'uri', 'postDate', 'expiryDate', 'dateDeleted'];

        foreach ($tables as $table => $columns) {
            $this->database->getConnection()->getSchemaBuilder()->create($table, function(Blueprint $blueprint) use ($table, $columns, $strings) {
                foreach ($columns as $column) {
                    if ($table === 'elements_sites' && $column === 'id') {
                        $blueprint->increments('id');
                        continue;
                    }

                    in_array($column, $strings, true)
                        ? $blueprint->string($column)->nullable()
                        : $blueprint->integer($column)->nullable();
                }
            });
        }
    }
}
