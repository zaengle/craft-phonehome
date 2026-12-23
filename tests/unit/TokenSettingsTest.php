<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use zaengle\phonehome\helpers\TokenCheck;
use zaengle\phonehome\tests\support\SettingsProbe;

/**
 * Covers how a token stored on the settings page is detected and displayed.
 */
class TokenSettingsTest extends TestCase
{
    private const TOKEN = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

    public function testALiteralStoredInProjectConfigIsDetected(): void
    {
        self::assertTrue((new SettingsProbe([], ['token' => self::TOKEN]))->getTokenStoredAsLiteral());
    }

    public function testAReferenceIsNotALiteral(): void
    {
        self::assertFalse((new SettingsProbe([], ['token' => '$PHONEHOME_TOKEN']))->getTokenStoredAsLiteral());
    }

    public function testNoTokenIsNotALiteral(): void
    {
        self::assertFalse((new SettingsProbe([], ['token' => null]))->getTokenStoredAsLiteral());
    }

    public function testATokenFromTheConfigFileIsNeverTreatedAsStoredInProjectConfig(): void
    {
        $settings = new SettingsProbe(['token' => self::TOKEN], ['token' => self::TOKEN]);

        self::assertTrue($settings->tokenSetInConfigFile());
        self::assertFalse($settings->getTokenStoredAsLiteral());
    }

    public function testTheSettingsPageNeverEchoesAStoredLiteral(): void
    {
        $settings = new SettingsProbe([], ['token' => self::TOKEN]);
        // The pre-validation in settingsHtml() adds this error for a stored literal.
        $settings->addError('token', TokenCheck::LITERAL_ERROR);

        $field = $this->renderTokenField($settings);

        self::assertStringNotContainsString(self::TOKEN, json_encode($field, JSON_THROW_ON_ERROR));
        self::assertSame('', $field['value']);
        self::assertStringContainsString('$VARIABLE_NAME', $field['placeholder']);
        self::assertStringContainsString('environment variable', $field['warning']);
        self::assertSame([], array_values($field['errors']));
    }

    public function testTheSettingsPageShowsAReference(): void
    {
        $field = $this->renderTokenField(new SettingsProbe([], ['token' => '$PHONEHOME_TOKEN']));

        self::assertSame('$PHONEHOME_TOKEN', $field['value']);
        self::assertNull($field['warning']);
        self::assertNull($field['placeholder']);
    }

    public function testTheSettingsPageKeepsOtherTokenErrors(): void
    {
        $settings = new SettingsProbe([], ['token' => null]);
        $settings->addError('token', 'Token cannot be blank.');

        $field = $this->renderTokenField($settings);

        self::assertSame(['Token cannot be blank.'], array_values($field['errors']));
    }

    public function testTheSettingsPageNeverEchoesATokenFromTheConfigFile(): void
    {
        $settings = new SettingsProbe(['token' => self::TOKEN], ['token' => self::TOKEN]);

        $field = $this->renderTokenField($settings, ['token']);

        self::assertStringNotContainsString(self::TOKEN, json_encode($field, JSON_THROW_ON_ERROR));
        self::assertTrue($field['disabled']);
    }

    public function testTheSettingsPageWarnsAboutAShortTokenFromTheConfigFile(): void
    {
        $settings = new SettingsProbe(['token' => 'tooShort42'], ['token' => 'tooShort42']);

        self::assertTrue($settings->getTokenTooShort());

        $field = $this->renderTokenField($settings, ['token']);

        self::assertStringContainsString(TokenCheck::SHORT_TOKEN_REASON, $field['warning']);
        self::assertStringContainsString('config setting', $field['warning']);
        self::assertStringNotContainsString('tooShort42', json_encode($field, JSON_THROW_ON_ERROR));
    }

    public function testTheSettingsPageWarnsAboutAShortTokenSavedAsAValue(): void
    {
        $field = $this->renderTokenField(new SettingsProbe([], ['token' => 'abc123']));

        self::assertStringContainsString('environment variable', $field['warning']);
        self::assertStringContainsString(TokenCheck::SHORT_TOKEN_REASON, $field['warning']);
    }

    public function testALongTokenIsNotTooShort(): void
    {
        self::assertFalse((new SettingsProbe([], ['token' => self::TOKEN]))->getTokenTooShort());
        self::assertFalse((new SettingsProbe([], ['token' => null]))->getTokenTooShort());
    }

    /**
     * Renders the real settings template against a stand-in for Craft's form macros, which records the
     * config each field is given, and returns the token field's config.
     *
     * @param string[] $overrides
     * @return array<string, mixed>
     */
    private function renderTokenField(SettingsProbe $settings, array $overrides = []): array
    {
        $template = file_get_contents(dirname(__DIR__, 2) . '/src/templates/settings.twig');
        $forms = '{% macro autosuggestField(config) %}{{ config|json_encode|raw }}' . "\n" . '{% endmacro %}';

        $twig = new Environment(new ArrayLoader([
            'settings' => $template,
            '_includes/forms' => $forms,
        ]), ['strict_variables' => true, 'autoescape' => false]);
        $twig->addFilter(new TwigFilter('t', fn(string $message) => $message));
        $twig->addFilter(new TwigFilter('without', fn(array $values, mixed $exclude) => array_diff($values, (array)$exclude)));

        $output = $twig->render('settings', ['settings' => $settings, 'overrides' => $overrides]);

        foreach (explode("\n", $output) as $line) {
            $config = json_decode(trim($line), true);

            if (is_array($config) && ($config['name'] ?? null) === 'token') {
                return $config + ['warning' => null, 'placeholder' => null];
            }
        }

        self::fail('The settings template did not render a token field.');
    }
}
