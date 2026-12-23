<?php

namespace zaengle\phonehome\events;

/**
 * Dispatched when the plugin collects status checks, so that the site or another plugin can add its
 * own. Listen for it with Laravel's `Event::listen()`.
 */
class RegisterStatusChecksEvent
{
    /**
     * @param array<class-string> $checks Status check class names, each implementing StatusCheckInterface
     */
    public function __construct(public array $checks = [])
    {
    }
}
