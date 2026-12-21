<?php

declare(strict_types=1);

namespace genescu\components\exceptions;

/**
 * A query was refused before it reached the database: an invalid identifier, an operator
 * outside the allow-list or an empty insert.
 */
final class InvalidQueryException extends \InvalidArgumentException
{
}
