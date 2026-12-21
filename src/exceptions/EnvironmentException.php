<?php

declare(strict_types=1);

namespace genescu\components\exceptions;

/**
 * The environment file cannot be read or parsed, or a required setting is missing.
 * Messages name keys and line numbers only, never values.
 */
final class EnvironmentException extends \RuntimeException
{
}
