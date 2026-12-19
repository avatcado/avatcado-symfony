<?php

declare(strict_types=1);

namespace Avatcado\Symfony\Constraints;

use Avatcado\Client;
use Avatcado\EoriFormat as EoriSyntax;
use Avatcado\Exception\ValidationException;
use Avatcado\FormatStatus;
use Avatcado\RegistrationStatus;
use Avatcado\Symfony\UnconfirmedRegistration;
use Avatcado\VatFormat as VatSyntax;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class TaxNumberValidator extends ConstraintValidator
{
    /** @param (\Closure(): Client)|null $client */
    public function __construct(private readonly ?\Closure $client = null)
    {
    }

    public function validate(#[\SensitiveParameter] mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof TaxNumber) {
            throw new UnexpectedTypeException($constraint, TaxNumber::class);
        }
        if ($value === null || $value === '') {
            return;
        }
        if (!is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        $format = $constraint instanceof EoriFormat ? EoriSyntax::check($value) : VatSyntax::check($value);
        if ($format === FormatStatus::Unsupported) {
            $this->reject($constraint->unsupportedMessage, TaxNumber::UNSUPPORTED_ERROR);
            return;
        }
        if ($format === FormatStatus::Malformed) {
            $this->reject($constraint->message, TaxNumber::FORMAT_ERROR);
            return;
        }
        if (!$constraint instanceof RegisteredVat && !$constraint instanceof RegisteredEori) {
            return;
        }
        if ($this->client === null) {
            throw new \LogicException('Register AvatcadoBundle to enable remote registration checks.');
        }
        $client = ($this->client)();
        try {
            $answer = $constraint instanceof RegisteredEori
                ? $client->eori->validate($value, $constraint->cache)
                : $client->vat->validate(
                    $value,
                    $constraint->requesterVatNumber,
                    $constraint->cache,
                    $constraint->fallback,
                );
        } catch (ValidationException $error) {
            // A VAT format error may also refer to the merchant's requester number.
            $code = $constraint instanceof RegisteredEori ? 'invalid_eori_format' : 'invalid_vat_format';
            if (
                $error->statusCode !== 422 || $error->errorCode !== $code
                || ($constraint instanceof RegisteredVat && $constraint->requesterVatNumber !== null)
            ) {
                throw $error;
            }
            $this->reject($constraint->message, TaxNumber::FORMAT_ERROR);
            return;
        }

        $allowCache = $constraint->cache
            ?? ($constraint instanceof RegisteredEori || $constraint->requesterVatNumber === null);
        $status = $client->registrationStatus($value, $answer, $allowCache);
        if ($status === RegistrationStatus::Registered) {
            return;
        }
        if ($status !== RegistrationStatus::Unregistered) {
            throw new UnconfirmedRegistration($status);
        }
        $this->reject($constraint->unregisteredMessage, TaxNumber::UNREGISTERED_ERROR);
    }

    private function reject(string $message, string $code): void
    {
        $this->context->buildViolation($message)->setCode($code)->addViolation();
    }
}
