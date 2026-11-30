<?php

namespace zaengle\phonehome\enums;

/**
 * The outcome of checking a request's `X-Auth-Token` header against the configured token.
 */
enum TokenDecision: string
{
    /** The header matches the configured token. */
    case Accept = 'accept';

    /** The request is rejected with a response that does not reveal the plugin is installed. */
    case RejectQuietly = 'reject_quietly';

    /** The request is rejected with a descriptive response, which is only appropriate in dev mode. */
    case RejectLoudly = 'reject_loudly';
}
