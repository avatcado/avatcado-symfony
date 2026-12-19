<?php

declare(strict_types=1);

namespace Avatcado\Example;

use Avatcado\Exception\NetworkException;
use Avatcado\Exception\RateLimitException;
use Avatcado\Exception\UpstreamException;
use Avatcado\Symfony\Constraints\RegisteredVat;
use Avatcado\Symfony\Constraints\TaxNumber;
use Avatcado\Symfony\UnconfirmedRegistration;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class CheckoutController
{
    public function __construct(private ValidatorInterface $validator)
    {
    }

    public function __invoke(#[\SensitiveParameter] Request $request): JsonResponse
    {
        try {
            $errors = $this->validator->validate($request->request->all()['vat'] ?? null, [
                new NotBlank(),
                new RegisteredVat(cache: false, fallback: false),
            ]);
        } catch (UnconfirmedRegistration $error) {
            return new JsonResponse(['status' => $error->status->value], 409);
        } catch (UpstreamException | NetworkException | RateLimitException) {
            return new JsonResponse(['status' => 'pending'], 503);
        }

        if (count($errors) > 0) {
            $status = $errors[0]->getCode() === TaxNumber::UNREGISTERED_ERROR ? 'unregistered' : 'format';
            return new JsonResponse(['status' => $status], 422);
        }
        return new JsonResponse(['status' => 'registered']);
    }
}
