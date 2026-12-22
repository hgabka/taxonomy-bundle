<?php

namespace Hgabka\TaxonomyBundle\Exception;

use LogicException;

/**
 * A #[TermField] that cannot work: on a property that is not an association to Term, to a taxonomy that is not
 * configured, or with a limit on a field that holds one term.
 */
class InvalidTermFieldException extends LogicException
{
}
