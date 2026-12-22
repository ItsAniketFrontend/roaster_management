<?php

declare(strict_types=1);

namespace App\Exceptions;

use LogicException;

/** A company-owned record was about to be saved without, or outside, the current company. */
class CompanyMismatch extends LogicException {}
