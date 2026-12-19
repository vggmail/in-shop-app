<?php

namespace App\Services\Orders;

use RuntimeException;

/** The customer may not change this order (any more). The message says why. */
class ChangeNotAllowed extends RuntimeException
{
}
