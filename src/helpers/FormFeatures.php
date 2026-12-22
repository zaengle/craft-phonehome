<?php

namespace zaengle\phonehome\helpers;

final class FormFeatures
{
    private const UPLOAD = ['FileUpload', 'FileUploadField', 'FileDragAndDropField'];
    private const SIGNATURE = ['Signature', 'SignatureField'];

    /** Integration namespaces that send form data to another service. */
    private const OUTBOUND = [
        'addressproviders', 'ai', 'automations', 'crm', 'emailmarketing', 'helpdesk', 'messaging',
        'miscellaneous', 'other', 'paymentgateways', 'payments', 'webhooks',
    ];

    /** Integration namespaces that keep form data on the site, or only screen it. */
    private const LOCAL = ['captchas', 'elements', 'spamblocking'];

    /** Freeform keeps unrelated integrations together under `Single`, so each is named. */
    private const SINGLE = [
        'formmonitor' => true,
        'postforwarding' => true,
        'gtm' => false,
        'honeypot' => false,
        'javascripttest' => false,
        'urlparametertracking' => false,
    ];

    private const MAX_DEPTH = 5;

    /**
     * @param string[] $classes A field's class and its parents
     */
    public static function isUpload(array $classes): bool
    {
        return self::hasBaseName($classes, self::UPLOAD);
    }

    /**
     * @param string[] $classes A field's class and its parents
     */
    public static function isSignature(array $classes): bool
    {
        return self::hasBaseName($classes, self::SIGNATURE);
    }

    /**
     * Null when the class is not one this plugin recognises.
     */
    public static function isThirdParty(string $class): ?bool
    {
        if (preg_match('#\\\\integrations\\\\([^\\\\]+)(?:\\\\([^\\\\]+))?#i', $class, $match) !== 1) {
            return null;
        }

        $group = strtolower($match[1]);

        if ($group === 'single') {
            return self::SINGLE[strtolower($match[2] ?? '')] ?? null;
        }

        // Campaign is a Craft plugin, so these subscribers stay on the site
        if ($group === 'emailmarketing' && strtolower($match[2] ?? '') === 'campaign') {
            return false;
        }

        if (in_array($group, self::OUTBOUND, true)) {
            return true;
        }

        return in_array($group, self::LOCAL, true) ? false : null;
    }

    /**
     * True if any class sends data away, otherwise null if any is unrecognised.
     *
     * @param string[] $classes The classes of a form's enabled integrations
     */
    public static function anyThirdParty(array $classes): ?bool
    {
        $results = array_map(self::isThirdParty(...), $classes);

        if (in_array(true, $results, true)) {
            return true;
        }

        return in_array(null, $results, true) ? null : false;
    }

    /**
     * True if any integration creates users, otherwise null if any is unrecognised.
     *
     * @param list<list<string>> $lineages Each integration's class, followed by its parents
     */
    public static function createsUsers(array $lineages): ?bool
    {
        $unknown = false;

        foreach ($lineages as $lineage) {
            if (preg_grep('#\\\\integrations\\\\elements\\\\user(\\\\user)?$#i', $lineage) !== []) {
                return true;
            }

            $unknown = $unknown || self::isThirdParty($lineage[0]) === null;
        }

        return $unknown ? null : false;
    }

    /**
     * Whether a field has file columns, as a Freeform Table field can.
     */
    public static function hasUploadColumns(object $field): bool
    {
        return method_exists($field, 'hasFileUploadColumns') && $field->hasFileUploadColumns();
    }

    /**
     * Returns the fields with the children of Formie's Group and Repeater fields included.
     *
     * @return list<object>
     */
    public static function flatten(iterable $fields, int $depth = 0): array
    {
        $result = [];

        foreach ($fields as $field) {
            $result[] = $field;

            if ($depth < self::MAX_DEPTH) {
                array_push($result, ...self::flatten(self::children($field), $depth + 1));
            }
        }

        return $result;
    }

    private static function children(object $field): iterable
    {
        // Never getLayout(): in Formie 3 and 4 it is the layout the field belongs to.
        if (method_exists($field, 'getCustomFields')) {
            return $field->getCustomFields();
        }

        return method_exists($field, 'getFields') ? $field->getFields() : [];
    }

    /**
     * @param list<array<string, bool|null>> $forms
     * @return array<string, int|null>
     */
    public static function summarise(array $forms): array
    {
        $result = ['total' => count($forms)];

        foreach (['multistep', 'signature', 'uploads', 'third_party', 'creates_users'] as $feature) {
            $values = array_column($forms, $feature);
            $result[$feature] = in_array(null, $values, true) ? null : count(array_filter($values));
        }

        return $result;
    }

    private static function hasBaseName(array $classes, array $names): bool
    {
        foreach ($classes as $class) {
            $parts = explode('\\', $class);

            if (in_array(end($parts), $names, true)) {
                return true;
            }
        }

        return false;
    }
}
