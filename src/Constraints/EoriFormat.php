<?php

declare(strict_types=1);

namespace Avatcado\Symfony\Constraints;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
class EoriFormat extends TaxNumber
{
}
