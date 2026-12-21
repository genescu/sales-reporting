<?php

declare(strict_types=1);

namespace genescu\components\exceptions;

/**
 * The sales import file is missing or its content is not a valid list of sales; nothing was imported.
 */
final class InvalidSalesDataException extends \InvalidArgumentException
{
}
