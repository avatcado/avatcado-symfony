<?php

declare(strict_types=1);

namespace Avatcado\Symfony\Constraints;

use Symfony\Component\Validator\Constraint;

abstract class TaxNumber extends Constraint
{
    public const FORMAT_ERROR = 'f3043b9e-692a-4a80-9a96-0c36536c715e';
    public const UNSUPPORTED_ERROR = 'c48aa6c7-55e3-45a3-b7d7-f0f0008301df';
    public const UNREGISTERED_ERROR = '6b45905c-4653-4898-86ab-bc0687361f5a';

    protected const ERROR_NAMES = [
        self::FORMAT_ERROR => 'FORMAT_ERROR',
        self::UNSUPPORTED_ERROR => 'UNSUPPORTED_ERROR',
        self::UNREGISTERED_ERROR => 'UNREGISTERED_ERROR',
    ];

    /** @param list<string>|null $groups */
    public function __construct(
        public string $message = 'Check the number format.',
        public string $unsupportedMessage = 'This country prefix is not supported.',
        public string $unregisteredMessage = 'This number is not registered.',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    final public function validatedBy(): string
    {
        return TaxNumberValidator::class;
    }
}
