<?php

declare(strict_types=1);

namespace genescu\components\exceptions;

/**
 * The connection was used before connect() or useDatabase() opened it.
 */
final class NotConnectedException extends \LogicException
{
}
