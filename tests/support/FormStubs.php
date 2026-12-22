<?php

/**
 * Stand-ins for Formie and Freeform classes, which are not dependencies of this plugin. They are
 * matched by namespace and class name, so the namespaces here matter.
 */

namespace zaengle\phonehome\tests\support\integrations\crm {
    class Crm
    {
        public function getEnabled(): bool
        {
            return true;
        }
    }
}

namespace zaengle\phonehome\tests\support\integrations\addressproviders {
    class Google
    {
        public function __construct(private bool $enabled = true)
        {
        }

        public function getEnabled(): bool
        {
            return $this->enabled;
        }
    }
}

namespace zaengle\phonehome\tests\support\integrations\payments {
    class Stripe
    {
        public function getEnabled(): bool
        {
            return true;
        }
    }
}

namespace zaengle\phonehome\tests\support\integrations\elements {
    class User
    {
    }
}

namespace zaengle\phonehome\tests\support\custom {
    class MemberSignup extends \zaengle\phonehome\tests\support\integrations\elements\User
    {
    }
}

namespace zaengle\phonehome\tests\support\fields {
    class Text
    {
    }

    class FileUpload
    {
    }

    class Signature
    {
    }

    class Group
    {
        public function __construct(private array $children)
        {
        }

        public function getCustomFields(): array
        {
            return $this->children;
        }
    }

    class Address
    {
        public function __construct(private ?object $provider)
        {
        }

        public function getAddressProviderIntegration(): ?object
        {
            return $this->provider;
        }
    }

    class Payment
    {
        public function __construct(private ?object $provider)
        {
        }

        public function getPaymentIntegration(): ?object
        {
            return $this->provider;
        }
    }

    class Table
    {
        public function __construct(private bool $files)
        {
        }

        public function hasFileUploadColumns(): bool
        {
            return $this->files;
        }
    }
}

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe\Fields {
    class StripeField
    {
        public function __construct(private ?object $integration = null)
        {
        }

        public function getIntegration(): ?object
        {
            return $this->integration;
        }
    }
}

namespace Solspace\Freeform\Integrations\PaymentGateways\Stripe {
    class Stripe
    {
        public function __construct(private bool $enabled = true)
        {
        }

        public function isEnabled(): bool
        {
            return $this->enabled;
        }
    }
}

namespace Solspace\Freeform\Integrations\AI\Fields {
    class AiField
    {
        public function __construct(private object $integration)
        {
        }

        public function getIntegration(): object
        {
            return $this->integration;
        }
    }
}

namespace Solspace\Freeform\Integrations\AI\OpenAI {
    class OpenAI
    {
        public function isEnabled(): bool
        {
            return true;
        }
    }
}

namespace Solspace\Freeform\Fields\Implementations\Pro {
    class RepeaterField
    {
        public function __construct(private array $children)
        {
        }

        public function getLayout(): object
        {
            return new class($this->children) {
                public function __construct(private array $children)
                {
                }

                public function getRows(): array
                {
                    return [new class($this->children) {
                        public function __construct(private array $children)
                        {
                        }

                        public function getFields(): array
                        {
                            return $this->children;
                        }
                    }];
                }
            };
        }
    }
}

namespace zaengle\phonehome\tests\support {
    class FormieForm
    {
        public object $settings;

        public function __construct(private array $fields, array $integrations = [], private int $pages = 1)
        {
            $this->settings = new class($integrations) {
                public function __construct(private array $integrations)
                {
                }

                public function getEnabledIntegrations(): array
                {
                    return $this->integrations;
                }
            };
        }

        public function getCustomFields(): array
        {
            return $this->fields;
        }

        public function getPages(): array
        {
            return range(1, $this->pages);
        }
    }

    class FormiePlugin
    {
        public function __construct(private array $forms, private string $version = '3.0.0')
        {
        }

        public function getForms(): object
        {
            return new class($this->forms) {
                public function __construct(private array $forms)
                {
                }

                // Without the argument, Formie 4 would list only one site's forms
                public function getAllForms(bool $forSchema = false): array
                {
                    return $forSchema ? $this->forms : [];
                }
            };
        }

        public function getVersion(): string
        {
            return $this->version;
        }
    }

    /**
     * Formie 4 renamed the methods that list forms and fields.
     */
    class Formie4Form
    {
        public object $settings;

        public function __construct(private array $fields)
        {
            $this->settings = new class() {
                public function getEnabledIntegrations(): array
                {
                    return [];
                }
            };
        }

        public function getFields(): array
        {
            return $this->fields;
        }

        public function getPages(): array
        {
            return [1];
        }
    }

    class Formie4Plugin
    {
        public function __construct(private array $forms)
        {
        }

        public function getForms(): object
        {
            return new class($this->forms) {
                public function __construct(private array $forms)
                {
                }

                public function getAllFormsWithLayouts(bool $forSchema = false): array
                {
                    return $forSchema ? $this->forms : [];
                }
            };
        }

        public function getVersion(): string
        {
            return '4.0.0';
        }
    }

    class FreeformForm
    {
        public function __construct(private array $fields)
        {
        }

        public function getPages(): array
        {
            return [1];
        }

        public function getLayout(): object
        {
            return new class($this->fields) {
                public function __construct(private array $fields)
                {
                }

                public function getFields(): array
                {
                    return $this->fields;
                }
            };
        }
    }

    class FreeformPlugin
    {
        public object $forms;
        public object $integrations;

        /**
         * @param array|null $formIntegrations Null stands for a version that cannot list them
         */
        public function __construct(array $forms, ?array $formIntegrations)
        {
            $this->forms = new class($forms) {
                public function __construct(private array $forms)
                {
                }

                public function getAllForms(): array
                {
                    return $this->forms;
                }
            };

            $this->integrations = $formIntegrations === null ? new \stdClass() : new class($formIntegrations) {
                public function __construct(private array $integrations)
                {
                }

                public function getForForm(?object $form = null, ?string $type = null, ?bool $enabled = null): array
                {
                    // Anything but "enabled only" also returns what is switched off on the form
                    return $enabled === true
                        ? $this->integrations
                        : [...$this->integrations, new \zaengle\phonehome\tests\support\integrations\crm\Crm()];
                }
            };
        }

        public function getVersion(): string
        {
            return '5.0.0';
        }
    }
}
