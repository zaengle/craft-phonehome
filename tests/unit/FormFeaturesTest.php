<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\helpers\FormFeatures;

class FormFeaturesTest extends TestCase
{
    public function testFieldClassesAreRecognised(): void
    {
        self::assertTrue(FormFeatures::isUpload(['verbb\formie\fields\FileUpload']));
        self::assertTrue(FormFeatures::isUpload(['Solspace\Freeform\Fields\Implementations\FileUploadField']));
        self::assertTrue(FormFeatures::isSignature(['Solspace\Freeform\Fields\Pro\SignatureField']));
        self::assertFalse(FormFeatures::isUpload(['verbb\formie\fields\Email']));
    }

    public function testOutboundIntegrationsAreThirdParty(): void
    {
        self::assertTrue(FormFeatures::isThirdParty('verbb\formie\integrations\crm\HubSpot'));
        self::assertTrue(FormFeatures::isThirdParty('Solspace\Freeform\Integrations\EmailMarketing\Mailchimp\Mailchimp'));
        self::assertTrue(FormFeatures::isThirdParty('Solspace\Freeform\Integrations\Single\PostForwarding\PostForwarding'));
        self::assertFalse(FormFeatures::isThirdParty('verbb\formie\integrations\captchas\Recaptcha'));
        self::assertFalse(FormFeatures::isThirdParty('verbb\formie\integrations\elements\Entry'));
        self::assertFalse(FormFeatures::isThirdParty('Solspace\Freeform\Integrations\Single\Honeypot\Honeypot'));
    }

    public function testCampaignStaysOnTheSite(): void
    {
        self::assertFalse(FormFeatures::isThirdParty('verbb\formie\integrations\emailmarketing\Campaign'));
        self::assertFalse(FormFeatures::isThirdParty('Solspace\Freeform\Integrations\EmailMarketing\Campaign\Versions\CampaignV2'));
        self::assertTrue(FormFeatures::isThirdParty('verbb\formie\integrations\emailmarketing\CampaignMonitor'));
    }

    public function testUnrecognisedIntegrationsAreUnknown(): void
    {
        self::assertNull(FormFeatures::isThirdParty('modules\forms\SendToErp'));
        self::assertNull(FormFeatures::anyThirdParty(['modules\forms\SendToErp']));
        self::assertTrue(FormFeatures::anyThirdParty(['modules\forms\SendToErp', 'verbb\formie\integrations\crm\HubSpot']));
        self::assertFalse(FormFeatures::anyThirdParty([]));
    }

    public function testUserIntegrationsAreRecognised(): void
    {
        self::assertTrue(FormFeatures::createsUsers([['verbb\formie\integrations\elements\User']]));
        self::assertTrue(FormFeatures::createsUsers([['Solspace\Freeform\Integrations\Elements\User\User']]));
        self::assertFalse(FormFeatures::createsUsers([['verbb\formie\integrations\elements\Entry']]));
        self::assertNull(FormFeatures::createsUsers([['modules\forms\CreateMember']]));
    }

    public function testNestedFormieFieldsAreFlattened(): void
    {
        $leaf = new \stdClass();
        $group = new class($leaf) {
            public function __construct(private object $child)
            {
            }

            public function getCustomFields(): array
            {
                return [$this->child];
            }
        };

        self::assertSame([$group, $leaf], FormFeatures::flatten([$group]));
    }

    public function testALayoutIsNeverFollowed(): void
    {
        // In Formie 3 and 4, getLayout() on a field is the layout the field belongs to.
        $field = new class() {
            public function getLayout(): object
            {
                throw new \LogicException('The layout of a field must not be walked.');
            }
        };

        self::assertSame([$field], FormFeatures::flatten([$field]));
    }

    public function testFormsAreCounted(): void
    {
        $forms = [
            ['multistep' => true, 'signature' => false, 'uploads' => true, 'third_party' => false, 'creates_users' => true],
            ['multistep' => false, 'signature' => false, 'uploads' => true, 'third_party' => true, 'creates_users' => false],
        ];

        self::assertSame(
            ['total' => 2, 'multistep' => 1, 'signature' => 0, 'uploads' => 2, 'third_party' => 1, 'creates_users' => 1],
            FormFeatures::summarise($forms),
        );
    }

    public function testAnUnknownFeatureMakesItsCountNull(): void
    {
        $forms = [['multistep' => true, 'signature' => false, 'uploads' => false, 'third_party' => null, 'creates_users' => null]];

        self::assertNull(FormFeatures::summarise($forms)['third_party']);
        self::assertSame(1, FormFeatures::summarise($forms)['multistep']);
    }
}
