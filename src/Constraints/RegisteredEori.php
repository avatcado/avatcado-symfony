<?php

declare(strict_types=1);

namespace Avatcado\Symfony\Constraints;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class RegisteredEori extends EoriFormat
{
    /** @param list<string>|null $groups */
    public function __construct(
        public ?bool $cache = null,
        string $message = 'Check the number format.',
        string $unsupportedMessage = 'This country prefix is not supported.',
        string $unregisteredMessage = 'This number is not registered.',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct($message, $unsupportedMessage, $unregisteredMessage, $groups, $payload);
    }
}
