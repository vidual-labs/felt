<?php

declare(strict_types=1);

namespace App\Customers;

use RuntimeException;

/** A problem with an uploaded customer file that the operator can fix; the message is shown as is. */
final class CustomerImportException extends RuntimeException {}
