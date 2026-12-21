<?php

declare(strict_types=1);

namespace genescu\components\exceptions;

/**
 * A database setting (driver, name, path, port) has a value the application cannot use.
 */
final class InvalidConfigurationException extends \InvalidArgumentException
{
}
