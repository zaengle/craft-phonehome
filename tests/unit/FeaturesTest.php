<?php

namespace zaengle\phonehome\tests\unit;

use Craft;
use PHPUnit\Framework\TestCase;
use Solspace\Freeform\Fields\Implementations\Pro\RepeaterField;
use Solspace\Freeform\Integrations\AI\Fields\AiField;
use Solspace\Freeform\Integrations\AI\OpenAI\OpenAI;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields\StripeField;
use Solspace\Freeform\Integrations\PaymentGateways\Stripe\Stripe as FreeformStripe;
use zaengle\phonehome\tests\support\ArrayCache;
use Illuminate\Contracts\Cache\Repository;
use zaengle\phonehome\services\Features;
use zaengle\phonehome\tests\support\custom\MemberSignup;
use zaengle\phonehome\tests\support\FailingCache;
use zaengle\phonehome\tests\support\fields\Address;
use zaengle\phonehome\tests\support\Formie4Form;
use zaengle\phonehome\tests\support\Formie4Plugin;
use zaengle\phonehome\tests\support\integrations\addressproviders\Google;
use zaengle\phonehome\tests\support\fields\FileUpload;
use zaengle\phonehome\tests\support\fields\Group;
use zaengle\phonehome\tests\support\fields\Payment;
use zaengle\phonehome\tests\support\fields\Signature;
use zaengle\phonehome\tests\support\fields\Table;
use zaengle\phonehome\tests\support\fields\Text;
use zaengle\phonehome\tests\support\FormieForm;
use zaengle\phonehome\tests\support\FormiePlugin;
use zaengle\phonehome\tests\support\FreeformForm;
use zaengle\phonehome\tests\support\FreeformPlugin;
use zaengle\phonehome\tests\support\integrations\crm\Crm;
use zaengle\phonehome\tests\support\integrations\elements\User;
use zaengle\phonehome\tests\support\integrations\payments\Stripe;
use zaengle\phonehome\tests\support\RecordingCache;

require_once __DIR__ . '/../support/FormStubs.php';

/**
 * Runs the real collectors against stand-ins for the parts of Craft, Formie and Freeform they read.
 */
class FeaturesTest extends TestCase
{
    private mixed $app;

    protected function setUp(): void
    {
        // Craft's date helper asks the application for its time zone
        $this->app = Craft::$app;
        Craft::$app = new class() {
            public function getTimeZone(): string
            {
                return 'UTC';
            }
        };
    }

    protected function tearDown(): void
    {
        Craft::$app = $this->app;
    }

    public function testFormieFormsAreCounted(): void
    {
        $formie = new FormiePlugin([
            new FormieForm([new Group([new FileUpload(), new Signature()])], [new User()], 2),
            new FormieForm([new Group([new Payment(new Stripe())])]),
            new FormieForm([new Text()], [new Crm()]),
            new FormieForm([new Payment(null)]),
        ]);

        self::assertSame(
            ['total' => 4, 'multistep' => 1, 'signature' => 1, 'uploads' => 1, 'third_party' => 2, 'creates_users' => 1],
            $this->features(['formie' => $formie])->collect()['forms']['formie'],
        );
    }

    public function testASubclassedUserIntegrationStillCreatesUsers(): void
    {
        $formie = new FormiePlugin([new FormieForm([new Text()], [new MemberSignup()])]);
        $summary = $this->features(['formie' => $formie])->collect()['forms']['formie'];

        self::assertSame(1, $summary['creates_users']);
        // What a custom class sends elsewhere is not known.
        self::assertNull($summary['third_party']);
    }

    public function testFreeformRepeaterAndTableUploadsAreCounted(): void
    {
        $freeform = new FreeformPlugin([
            new FreeformForm([new RepeaterField([new Signature()])]),
            new FreeformForm([new Table(true)]),
            new FreeformForm([new Table(false)]),
        ], [new Crm()]);

        self::assertSame(
            ['total' => 3, 'multistep' => 0, 'signature' => 1, 'uploads' => 1, 'third_party' => 3, 'creates_users' => 0],
            $this->features(['freeform' => $freeform])->collect()['forms']['freeform'],
        );
    }

    public function testFreeformFieldsUseTheirOwnIntegration(): void
    {
        $freeform = new FreeformPlugin([
            new FreeformForm([new StripeField(new FreeformStripe())]),
            new FreeformForm([new AiField(new OpenAI())]),
            new FreeformForm([new StripeField(new FreeformStripe(false))]),
            new FreeformForm([new StripeField()]),
        ], []);
        $summary = $this->features(['freeform' => $freeform])->collect()['forms']['freeform'];

        self::assertSame(2, $summary['third_party']);
        self::assertSame(0, $summary['creates_users']);
    }

    public function testAFormieAddressLookupSendsDataElsewhere(): void
    {
        $formie = new FormiePlugin([new FormieForm([new Address(new Google())]), new FormieForm([new Address(null)])]);

        self::assertSame(1, $this->features(['formie' => $formie])->collect()['forms']['formie']['third_party']);
    }

    public function testASwitchedOffFormieProviderIsStillCounted(): void
    {
        $formie = new FormiePlugin([new FormieForm([new Address(new Google(false))])]);

        self::assertSame(1, $this->features(['formie' => $formie])->collect()['forms']['formie']['third_party']);
    }

    public function testFormie4FormsAreCounted(): void
    {
        $formie = new Formie4Plugin([new Formie4Form([new Group([new FileUpload()]), new Signature()])]);

        self::assertSame(
            ['total' => 1, 'multistep' => 0, 'signature' => 1, 'uploads' => 1, 'third_party' => 0, 'creates_users' => 0],
            $this->features(['formie' => $formie])->collect()['forms']['formie'],
        );
    }

    public function testAnUnrecognisedIntegrationMayCreateUsers(): void
    {
        $formie = new FormiePlugin([new FormieForm([new Text()], [new Text()])]);

        self::assertNull($this->features(['formie' => $formie])->collect()['forms']['formie']['creates_users']);
    }

    public function testChangingAFormPluginIsNotHiddenByTheCache(): void
    {
        $cache = new RecordingCache();
        $this->features([], false, [], [], $cache)->collect();
        $installed = $this->features(['formie' => new FormiePlugin([])], false, [], [], $cache)->collect();

        self::assertSame(0, $installed['forms']['formie']['total']);
    }

    public function testFreeformWithoutPerFormIntegrationsReportsThemUnknown(): void
    {
        $freeform = new FreeformPlugin([new FreeformForm([new Text()])], null);
        $summary = $this->features(['freeform' => $freeform])->collect()['forms']['freeform'];

        self::assertNull($summary['third_party']);
        self::assertNull($summary['creates_users']);
        self::assertSame(1, $summary['total']);
    }

    public function testFormsAreCachedFor12HoursAndSettingsAreNot(): void
    {
        $cache = new RecordingCache();
        $first = $this->features(['formie' => new FormiePlugin([])], false, [], [], $cache)->collect();
        $second = $this->features(['formie' => new FormiePlugin([new FormieForm([])])], true, [], [], $cache)->collect();

        self::assertSame([64800, 43200], $cache->durations);
        self::assertSame(0, $second['forms']['formie']['total']);
        self::assertSame($first['cached_at'], $second['cached_at']);
        self::assertTrue($second['graphql']['enabled']);
    }

    public function testAFailedCheckIsCachedFor10Minutes(): void
    {
        $cache = new RecordingCache();
        $broken = new class() {
            public function getVersion(): string
            {
                return '3.0.0';
            }

            public function getForms(): object
            {
                throw new \RuntimeException('Formie is unavailable.');
            }
        };

        $result = $this->features(['formie' => $broken], false, [], [], $cache)->collect();

        self::assertNull($result['forms']['formie']);
        self::assertSame([64800, 600], $cache->durations);
    }

    public function testAScanThatNeverFinishesLeavesAnUnknownResult(): void
    {
        $cache = new RecordingCache();
        $this->features(['formie' => new FormiePlugin([])], false, [], [], $cache)->collect();

        // What a later request reads if PHP stops before the scan's own result is stored
        self::assertSame(['formie' => null, 'freeform' => null], $cache->values[0]['forms']);
        self::assertSame(64800, $cache->durations[0]);
        self::assertSame($cache->keys[0], $cache->keys[1]);
    }

    public function testArchivedFreeformFormsAreCounted(): void
    {
        $freeform = new FreeformPlugin([new FreeformForm([new Text()])], []);
        $freeform->forms = new class() {
            public function getAllForms(): array
            {
                return [new FreeformForm([new Text()]), new FreeformForm([new Text()])];
            }

            public function getAllNonArchivedForms(): array
            {
                return [new FreeformForm([new Text()])];
            }
        };

        self::assertSame(2, $this->features(['freeform' => $freeform])->collect()['forms']['freeform']['total']);
    }

    public function testACacheThatIsDownStillReports(): void
    {
        $formie = new FormiePlugin([new FormieForm([])]);
        $result = $this->features(['formie' => $formie], false, [], [], new FailingCache())->collect();

        self::assertSame(1, $result['forms']['formie']['total']);
        self::assertNotEmpty($result['cached_at']);
    }

    /**
     * @dataProvider publicGraphqlCases
     */
    public function testPublicGraphql(bool $enabled, array $token, array $schemas, bool $expected): void
    {
        $features = $this->features([], $enabled, $token, $schemas);

        self::assertSame($expected, $features->collect()['graphql']['public']);
    }

    public static function publicGraphqlCases(): array
    {
        $public = (object)['isPublic' => true, 'scope' => ['sections.a:read']];

        return [
            'token not yet expired' => [true, ['enabled' => true, 'expiryDate' => '2999-01-01T00:00:00+00:00'], [$public], true],
            'token expired' => [true, ['enabled' => true, 'expiryDate' => '2000-01-01T00:00:00+00:00'], [$public], false],
            'open' => [true, ['enabled' => true], [$public], true],
            'graphql off' => [false, ['enabled' => true], [$public], false],
            'token disabled' => [true, [], [$public], false],
            'no public schema' => [true, ['enabled' => true], [], false],
            'empty scope' => [true, ['enabled' => true], [(object)['isPublic' => true, 'scope' => []]], false],
            'only a private schema' => [true, ['enabled' => true], [(object)['isPublic' => false, 'scope' => ['a']]], false],
        ];
    }

    private function features(array $plugins, bool $gql = false, array $token = [], array $schemas = [], ?Repository $cache = null): Features
    {
        return new class($plugins, $gql, $token, $schemas, $cache ?? new ArrayCache()) extends Features {
            public function __construct(private array $plugins, private bool $gql, private array $token, private array $schemaList, private Repository $store)
            {
                parent::__construct();
            }

            protected function cache(): Repository
            {
                return $this->store;
            }

            protected function getPlugin(string $handle): ?object
            {
                return $this->plugins[$handle] ?? null;
            }

            protected function graphqlEnabled(): bool
            {
                return $this->gql;
            }

            protected function publicTokenConfig(): array
            {
                return $this->token;
            }

            protected function schemas(): iterable
            {
                return $this->schemaList;
            }

            protected function publicRegistration(): bool
            {
                return false;
            }

            protected function logError(string $message): void
            {
                if (!str_contains($message, 'unavailable')) {
                    throw new \LogicException($message);
                }
            }
        };
    }
}
